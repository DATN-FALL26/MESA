<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Enums\ItemType;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\StationCode;
use App\Enums\TicketItemStatus;
use App\Enums\TicketStatus;
use App\Helpers\ConstantHelper;
use App\Models\KitchenTicket;
use App\Models\Category;
use App\Models\KitchenTicketItem;
use App\Models\MenuItem;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsKitchenOrders;
use Tests\TestCase;

/**
 * Nút "Hủy order" trên màn gọi món: khách chưa trả tiền thì hủy cả order, phiếu trong bếp biến mất.
 */
class CancelOrderTest extends TestCase
{
    use BuildsKitchenOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceSeeder::class);
        $this->withoutVite();
    }

    public function test_waiter_sees_cancel_button_on_an_unpaid_order(): void
    {
        $branch = $this->createBranch('CXL01');
        $order = $this->createSentOrder($branch, 'C01', [['Phở gầu', StationCode::PHO]]);
        $waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $branch);

        $this->actingAs($waiter)
            ->get(route('orders.session', $order->session_id))
            ->assertOk()
            ->assertSeeInOrder(['Thanh toán', 'Hủy order']);
    }

    public function test_cancelling_an_unpaid_order_removes_its_tickets_from_the_kitchen(): void
    {
        $branch = $this->createBranch('CXL02');
        $order = $this->createSentOrder($branch, 'C02', [['Phở gầu', StationCode::PHO], ['Phở chín', StationCode::PHO]]);
        $this->createSentOrder($branch, 'C03', [['Phở gà', StationCode::PHO]]);
        $waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $branch);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        // Bếp đã bắt đầu nấu một món.
        $ticket = KitchenTicket::query()->where('order_id', $order->id)->firstOrFail();
        $this->actingAs($kitchenUser)->post(route('kitchen.tickets.advance', $ticket));

        $this->actingAs($waiter)
            ->post(route('orders.cancel', $order->id))
            ->assertRedirect(route('orders.session', $order->session_id))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(OrderStatus::CANCELLED, $order->status);
        $this->assertSame($waiter->id, $order->cancelled_by);
        $this->assertFalse($order->items()->where('status', '!=', OrderItemStatus::CANCELLED)->exists());
        $this->assertFalse(KitchenTicket::query()->where('order_id', $order->id)->where('status', '!=', TicketStatus::CANCELLED)->exists());
        $this->assertFalse(KitchenTicketItem::query()->whereIn('order_item_id', $order->items()->pluck('id'))
            ->where('status', '!=', TicketItemStatus::CANCELLED)->exists());
        $this->assertFalse($order->batches()->where('status', '!=', BatchStatus::CANCELLED)->exists());

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.board'))
            ->assertOk()
            ->assertSee('C03')
            ->assertDontSee('C02');

        $this->actingAs($waiter)
            ->get(route('kitchen.serve.index'))
            ->assertOk()
            ->assertSee('Bàn C03')
            ->assertDontSee('Bàn C02');

        // Phiên bàn vẫn mở để khách gọi order mới.
        $this->actingAs($waiter)
            ->get(route('orders.session', $order->session_id))
            ->assertOk()
            ->assertDontSee('Hủy order');
    }

    public function test_fully_paid_order_cannot_be_cancelled(): void
    {
        $branch = $this->createBranch('CXL03');
        $order = $this->createSentOrder($branch, 'C04', [['Phở gầu', StationCode::PHO]]);
        $waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $branch);
        $this->payOrderInFull($order, $this->createUserWithRole(ConstantHelper::ROLE_CASHIER, $branch));

        $this->actingAs($waiter)
            ->get(route('orders.session', $order->session_id))
            ->assertOk()
            ->assertDontSee('Hủy order')
            ->assertDontSee('Hủy món chưa ra');

        $this->actingAs($waiter)
            ->post(route('orders.cancel', $order->id))
            ->assertSessionHas('error', 'Các món chưa ra đều đã được thanh toán nên không hủy được.');

        $this->assertNotSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertFalse($order->items()->where('status', OrderItemStatus::CANCELLED)->exists());
    }

    public function test_item_ordered_after_payment_can_be_cancelled_without_touching_paid_items(): void
    {
        $branch = $this->createBranch('CXL09');
        $order = $this->createSentOrder($branch, 'C09', [['Phở gầu', StationCode::PHO]]);
        $waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $branch);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);
        $this->payOrderInFull($order, $this->createUserWithRole(ConstantHelper::ROLE_CASHIER, $branch));
        $paidItem = $order->items()->firstOrFail();

        // Khách gọi thêm một món sau khi đã trả tiền, gửi bếp.
        $extraMenuItem = MenuItem::query()->create([
            'category_id' => Category::query()->create(['name' => 'Gọi thêm', 'is_active' => true])->id,
            'sku' => 'EXTRA01',
            'name' => 'Phở lõi gầu',
            'item_type' => ItemType::DISH,
            'station_code' => StationCode::PHO,
            'base_price' => 89000,
            'tax_rate' => 0,
            'is_active' => true,
        ]);
        $this->actingAs($waiter)->post(route('orders.items.add', [$order->id, $extraMenuItem->id]));
        $this->actingAs($waiter)->post(route('orders.send-kitchen', $order->id));
        $extraItem = $order->items()->where('menu_item_id', $extraMenuItem->id)->firstOrFail();
        $this->assertSame(OrderItemStatus::SENT, $extraItem->status);

        $this->actingAs($waiter)
            ->get(route('orders.session', $order->session_id))
            ->assertOk()
            ->assertSeeInOrder(['Thanh toán', 'Hủy món chưa ra']);

        $this->actingAs($waiter)
            ->post(route('orders.cancel', $order->id))
            ->assertRedirect(route('orders.session', $order->session_id))
            ->assertSessionHas('success', 'Đã hủy món chưa ra: Phở lõi gầu.');

        $this->assertSame(OrderItemStatus::CANCELLED, $extraItem->fresh()->status);
        $this->assertNotSame(OrderItemStatus::CANCELLED, $paidItem->fresh()->status);
        $this->assertNotSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertFalse(KitchenTicketItem::query()->where('order_item_id', $extraItem->id)
            ->where('status', '!=', TicketItemStatus::CANCELLED)->exists());

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.board'))
            ->assertOk()
            ->assertSee('Phở gầu')
            ->assertDontSee('Phở lõi gầu');

        // Phần còn lại đã trả đủ: không còn gì để hủy.
        $this->actingAs($waiter)
            ->get(route('orders.session', $order->session_id))
            ->assertOk()
            ->assertDontSee('Hủy món chưa ra')
            ->assertDontSee('Hủy order');
    }

    public function test_order_with_a_served_item_only_cancels_the_items_still_in_the_kitchen(): void
    {
        $branch = $this->createBranch('CXL04');
        $order = $this->createSentOrder($branch, 'C05', [['Phở lõi gầu', StationCode::PHO], ['Phở gầu', StationCode::PHO]]);
        $waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $branch);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        // Phở lõi gầu đã mang ra cho khách, phở gầu còn đang ở bếp.
        $servedItem = $order->items()->where('item_name_snapshot', 'Phở lõi gầu')->firstOrFail();
        $servedItem->update(['status' => OrderItemStatus::SERVED]);
        KitchenTicketItem::query()->where('order_item_id', $servedItem->id)->update(['status' => TicketItemStatus::READY]);
        $cookingItem = $order->items()->where('item_name_snapshot', 'Phở gầu')->firstOrFail();

        $this->actingAs($waiter)
            ->get(route('orders.session', $order->session_id))
            ->assertOk()
            ->assertSee('Hủy món chưa ra');

        $this->actingAs($waiter)
            ->post(route('orders.cancel', $order->id))
            ->assertRedirect(route('orders.session', $order->session_id))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(OrderStatus::SERVED, $order->status);
        $this->assertSame(OrderItemStatus::SERVED, $servedItem->fresh()->status);
        $this->assertSame(OrderItemStatus::CANCELLED, $cookingItem->fresh()->status);
        $this->assertEquals(50000, $order->total_amount);
        $this->assertFalse(KitchenTicketItem::query()->where('order_item_id', $cookingItem->id)
            ->where('status', '!=', TicketItemStatus::CANCELLED)->exists());

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.board'))
            ->assertOk()
            ->assertDontSee('Phở gầu');

        // Không còn món nào để hủy thì nút biến mất, order chờ thanh toán.
        $this->actingAs($waiter)
            ->get(route('orders.session', $order->session_id))
            ->assertOk()
            ->assertSee('Thanh toán')
            ->assertDontSee('Hủy món chưa ra')
            ->assertDontSee('Hủy order');

        $this->actingAs($waiter)
            ->post(route('orders.cancel', $order->id))
            ->assertSessionHas('error', 'Các món đều đã mang ra cho khách, không còn món nào để hủy.');
    }

    public function test_cashier_without_cancel_permission_cannot_cancel_an_order(): void
    {
        $branch = $this->createBranch('CXL05');
        $order = $this->createSentOrder($branch, 'C06', [['Phở gầu', StationCode::PHO]]);
        $cashier = $this->createUserWithRole(ConstantHelper::ROLE_CASHIER, $branch);

        $this->actingAs($cashier)
            ->post(route('orders.cancel', $order->id))
            ->assertForbidden();

        $this->assertNotSame(OrderStatus::CANCELLED, $order->fresh()->status);
    }

    public function test_waiter_cannot_cancel_an_order_of_another_branch(): void
    {
        $order = $this->createSentOrder($this->createBranch('CXL06'), 'C07', [['Phở gầu', StationCode::PHO]]);
        $otherWaiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $this->createBranch('CXL07'));

        // branch.access trả 404 để không lộ order của chi nhánh khác.
        $this->actingAs($otherWaiter)
            ->post(route('orders.cancel', $order->id))
            ->assertNotFound();

        $this->assertNotSame(OrderStatus::CANCELLED, $order->fresh()->status);
    }

    public function test_takeaway_order_sent_to_kitchen_can_be_cancelled_before_payment(): void
    {
        $branch = $this->createBranch('CXL08');
        $order = $this->createSentOrder($branch, 'C08', [['Phở gầu', StationCode::PHO]]);
        $order->update(['session_id' => null, 'channel' => \App\Enums\OrderChannel::TAKEAWAY]);
        $waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $branch);

        $this->actingAs($waiter)
            ->post(route('orders.cancel', $order->id))
            ->assertRedirect(route('tables.index'));

        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertFalse(KitchenTicket::query()->where('order_id', $order->id)->where('status', '!=', TicketStatus::CANCELLED)->exists());
    }
}
