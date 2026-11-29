<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ScopeType;
use App\Enums\UserStatus;
use App\Helpers\ConstantHelper;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Đơn mang về: khách mua mang đi, không ngồi bàn (order không gắn phiên).
 */
class TakeawayOrderTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $waiter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceSeeder::class);
        $this->branch = $this->createBranch();
        $this->waiter = $this->createWaiter($this->branch);
    }

    public function test_waiter_creates_a_takeaway_order_without_a_table(): void
    {
        $response = $this->api()->postJson('/orders/takeaway', [
            'customer_name' => 'Anh Nam',
            'customer_phone' => '0912 345 678',
            'note' => 'Không hành',
        ])->assertCreated();

        $order = Order::query()->findOrFail($response->json('data.id'));
        $this->assertSame(OrderChannel::TAKEAWAY, $order->channel);
        $this->assertNull($order->session_id);
        $this->assertSame(OrderStatus::DRAFT, $order->status);
        $this->assertSame('MV-'.now()->format('ymd').'-001', $order->order_no);
        $this->assertSame('Anh Nam', $order->customer_name);
        $this->assertSame($this->waiter->id, (int) $order->created_by);
        $response->assertJsonPath('data.url', route('orders.takeaway.show', $order->id));
    }

    public function test_takeaway_numbers_increase_within_the_day(): void
    {
        $this->api()->postJson('/orders/takeaway')->assertCreated();
        $second = $this->api()->postJson('/orders/takeaway')->assertCreated();

        $this->assertSame('MV-'.now()->format('ymd').'-002', Order::query()->findOrFail($second->json('data.id'))->order_no);
    }

    public function test_takeaway_order_screen_shows_the_call_number_and_customer(): void
    {
        $order = $this->createTakeaway(['customer_name' => 'Chị Lan']);
        $this->createMenuItem();

        $this->api()->get(route('orders.takeaway.show', $order->id))
            ->assertOk()
            ->assertSee('Gọi món - Mang về #001')
            ->assertSee('Chị Lan')
            ->assertSee('Mang về · Số 001')
            ->assertDontSee('Dining Session');
    }

    public function test_adding_an_item_to_a_takeaway_order_returns_to_the_takeaway_screen(): void
    {
        $order = $this->createTakeaway();
        $menuItemId = $this->createMenuItem();

        $this->api()->post(route('orders.items.add', [$order->id, $menuItemId]))
            ->assertRedirect(route('orders.takeaway.show', $order->id));

        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'menu_item_id' => $menuItemId, 'status' => 'pending']);
    }

    public function test_paid_takeaway_completes_automatically_when_the_food_is_handed_over(): void
    {
        $order = $this->createTakeaway();
        $itemId = $this->addItem($order, 'ready');
        $this->pay($order, 50000);

        // Bên giao món bấm "Đã phục vụ" trên màn phục vụ: không cần nút "Khách đã lấy món".
        $this->api()->postJson(route('kitchen.serve.served', $order->id))->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::COMPLETED, $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertDatabaseHas('order_items', ['id' => $itemId, 'status' => 'served']);
        $this->assertDatabaseHas(ConstantHelper::TABLE_ORDER_STATUS_HISTORY, ['order_id' => $order->id, 'to_status' => 'completed']);
    }

    public function test_unpaid_takeaway_stays_open_after_hand_over_until_it_is_paid(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'ready');
        $this->api()->get(route('orders.takeaway.show', $order->id))
            ->assertOk()
            ->assertDontSee('Đơn tự hoàn tất khi bên giao món bấm');

        $this->api()->postJson(route('kitchen.serve.served', $order->id))->assertOk();
        $this->assertNotSame(OrderStatus::COMPLETED, $order->fresh()->status);
        $this->api()->get('/tables')->assertSee('Chờ thu tiền');

        // Thu đủ tiền mặt sau khi đã giao món: đơn tự hoàn tất.
        $this->api()->post(route('payments.cash.pay', $order->id), ['tendered_amount' => 50000])->assertRedirect();
        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);
    }

    public function test_paid_takeaway_does_not_complete_while_the_kitchen_is_still_cooking(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'preparing');
        $this->pay($order, 50000);

        $this->assertFalse(app(\App\Services\Order\TakeawayCompletion::class)->completeIfDone($order));
        $this->assertSame(OrderStatus::DRAFT, $order->fresh()->status);
        $this->api()->get(route('orders.takeaway.show', $order->id))
            ->assertOk()
            ->assertDontSee('Khách đã lấy món');
    }

    public function test_dine_in_order_is_never_auto_completed_by_the_takeaway_rule(): void
    {
        $order = $this->createTakeaway(['channel' => OrderChannel::DINE_IN]);
        $this->addItem($order, 'served');
        $this->pay($order, 50000);

        $this->assertFalse(app(\App\Services\Order\TakeawayCompletion::class)->completeIfDone($order));
        $this->assertSame(OrderStatus::DRAFT, $order->fresh()->status);
    }

    public function test_takeaway_with_only_unsent_items_can_be_cancelled(): void
    {
        $order = $this->createTakeaway();
        $itemId = $this->addItem($order, 'pending');

        $this->api()->post(route('orders.takeaway.cancel', $order->id))
            ->assertRedirect(route('tables.index'));

        $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertDatabaseHas('order_items', ['id' => $itemId, 'status' => 'cancelled']);
    }

    public function test_takeaway_already_sent_to_kitchen_cannot_be_cancelled(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'sent');

        $this->api()->post(route('orders.takeaway.cancel', $order->id))
            ->assertSessionHas('error');

        $this->assertSame(OrderStatus::DRAFT, $order->fresh()->status);
    }

    public function test_takeaway_of_another_branch_is_hidden(): void
    {
        $otherBranch = $this->createBranch();
        $order = $this->createTakeaway([], $otherBranch);

        // Như phiên bàn: đơn của chi nhánh khác coi như không tồn tại.
        $this->api()->get(route('orders.takeaway.show', $order->id))->assertNotFound();
        $this->api()->post(route('orders.takeaway.cancel', $order->id))->assertNotFound();
        $this->assertSame(OrderStatus::DRAFT, $order->fresh()->status);
    }

    public function test_dine_in_order_is_not_reachable_through_the_takeaway_screen(): void
    {
        $order = $this->createTakeaway();
        DB::table('orders')->where('id', $order->id)->update(['channel' => OrderChannel::DINE_IN->value]);

        $this->api()->get(route('orders.takeaway.show', $order->id))->assertNotFound();
    }

    public function test_table_map_lists_only_open_takeaway_orders(): void
    {
        $waiting = $this->createTakeaway(['customer_name' => 'Chị Lan']);
        $this->addItem($waiting, 'ready');
        $done = $this->createTakeaway();
        DB::table('orders')->where('id', $done->id)->update(['status' => OrderStatus::COMPLETED->value]);

        $this->api()->get('/tables')
            ->assertOk()
            ->assertSee('Đơn mang về đang chờ')
            ->assertSee('data-takeaway-order="'.$waiting->id.'"', false)
            ->assertDontSee('data-takeaway-order="'.$done->id.'"', false)
            ->assertSee('Chờ giao món')
            ->assertSee('Còn thu 50.000đ');
    }

    public function test_completed_takeaway_shows_as_done_for_15_seconds_then_disappears(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'ready');
        $this->pay($order, 50000);
        $this->api()->postJson(route('kitchen.serve.served', $order->id))->assertOk();

        $this->travel(10)->seconds();
        $this->api()->get('/tables')
            ->assertSee('data-takeaway-order="'.$order->id.'"', false)
            ->assertSee('Đã giao · Hoàn tất');

        $this->travel(6)->seconds();
        $this->api()->get('/tables')
            ->assertDontSee('data-takeaway-order="'.$order->id.'"', false)
            ->assertSee('data-takeaway-region', false);
    }

    public function test_table_map_completes_a_takeaway_stuck_after_serving_and_payment(): void
    {
        // Như đơn #015: đã giao món và đã trả đủ nhưng còn treo ở "Chờ thu tiền".
        $order = $this->createTakeaway();
        $this->addItem($order, 'served');
        $this->pay($order, 50000);

        $this->api()->get('/tables')->assertOk()->assertDontSee('Chờ thu tiền');

        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);
    }

    public function test_table_map_has_no_reserved_status_since_the_restaurant_takes_no_bookings(): void
    {
        $this->api()->get('/tables')
            ->assertOk()
            ->assertDontSee('data-status-count="reserved"', false)
            ->assertDontSee('<option value="reserved">', false)
            ->assertSee('data-status-count="available"', false)
            ->assertSee('data-status-count="occupied"', false)
            ->assertSee('data-status-count="cleaning"', false);
    }

    public function test_customer_slip_shows_big_call_number_items_and_masked_phone(): void
    {
        $order = $this->createTakeaway(['customer_name' => 'Anh Nam', 'customer_phone' => '0912 345 678', 'note' => 'Không hành']);
        $this->addItem($order, 'sent');
        $this->pay($order, 50000);

        $this->api()->get(route('orders.takeaway.slip', $order->id))
            ->assertOk()
            ->assertSee('PHIẾU MANG VỀ · SỐ GỌI')
            ->assertSee('#001')
            ->assertSee('Anh Nam · •••678')
            ->assertDontSee('0912 345 678')
            ->assertSee('Phở bò mang về')
            ->assertSee('ĐÃ THANH TOÁN')
            ->assertSee('Không hành')
            ->assertDontSee('window.print(), 300', false);
    }

    public function test_full_cash_payment_of_a_takeaway_opens_the_slip_and_prints_automatically(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'sent');

        $this->api()->post(route('payments.cash.pay', $order->id), ['tendered_amount' => 100000])
            ->assertRedirect(route('orders.takeaway.slip', ['orderId' => $order->id, 'auto' => 1]));

        $this->api()->get(route('orders.takeaway.slip', ['orderId' => $order->id, 'auto' => 1]))
            ->assertOk()
            ->assertSee('window.print(), 300', false);
    }

    public function test_full_qr_payment_of_a_takeaway_opens_the_slip(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'sent');
        $payment = \App\Models\Payment::query()->create([
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'method' => PaymentMethod::QR,
            'amount' => 50000,
            'status' => PaymentStatus::PENDING,
            'gateway_payload' => ['transfer_note' => 'MESA', 'expires_at' => now()->addMinutes(5)->toIso8601String()],
        ]);

        $this->api()->post(route('payments.qr.confirm', $payment->id))
            ->assertRedirect(route('orders.takeaway.slip', ['orderId' => $order->id, 'auto' => 1]));
    }

    public function test_partial_cash_payment_of_a_takeaway_still_goes_to_qr_for_the_rest(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'sent');

        $response = $this->api()->post(route('payments.cash.pay', $order->id), ['tendered_amount' => 20000]);

        $this->assertStringContainsString('/payments/', $response->headers->get('Location'));
        $this->assertStringContainsString('/qr', $response->headers->get('Location'));
    }

    public function test_order_screen_offers_reprinting_the_customer_slip_once_items_are_sent(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'pending');
        $this->api()->get(route('orders.takeaway.show', $order->id))->assertDontSee('data-takeaway-slip-link', false);

        DB::table('order_items')->where('order_id', $order->id)->update(['status' => 'sent']);
        $this->api()->get(route('orders.takeaway.show', $order->id))
            ->assertSee('data-takeaway-slip-link', false)
            ->assertSee('In phiếu khách (số 001)')
            ->assertSee(route('orders.takeaway.slip', $order->id), false);
    }

    public function test_serve_screen_shows_the_customer_next_to_the_call_number(): void
    {
        $order = $this->createTakeaway(['customer_name' => 'Chị Lan', 'customer_phone' => '0987654321']);
        $this->addItem($order, 'ready');

        $this->api()->get(route('kitchen.serve.board'))
            ->assertOk()
            ->assertSee('Mang về #001')
            ->assertSee('Chị Lan · •••321')
            ->assertDontSee('0987654321');
    }

    public function test_slip_of_another_branch_is_hidden(): void
    {
        $order = $this->createTakeaway([], $this->createBranch());

        $this->api()->get(route('orders.takeaway.slip', $order->id))->assertNotFound();
    }

    public function test_kitchen_hides_served_tickets_after_15_seconds(): void
    {
        $this->assertSame(15, \App\Http\Controllers\Kitchen\KitchenDisplayController::SERVED_VISIBLE_SECONDS);
    }

    public function test_payment_page_of_a_takeaway_links_back_to_the_takeaway_screen(): void
    {
        $order = $this->createTakeaway();
        $this->addItem($order, 'sent');

        $this->api()->get(route('payments.show', $order->id))
            ->assertOk()
            ->assertSee('Mang về #001')
            ->assertSee(route('orders.takeaway.show', $order->id), false);
    }

    public function test_label_without_table_shows_takeaway_number_and_never_mislabels_dine_in(): void
    {
        $takeaway = $this->createTakeaway();
        $this->assertSame('Mang về #001', $takeaway->takeawayLabel());

        // Đơn tại bàn mà phiên đã đóng: trước đây bếp ghi nhầm là "Mang về".
        $dineIn = $this->createTakeaway(['channel' => OrderChannel::DINE_IN, 'order_no' => 'ORD-20261126102617']);
        $this->assertSame('Bàn đã đóng phiên · ORD-20261126102617', $dineIn->takeawayLabel());
    }

    private function api(): self
    {
        return $this->actingAs($this->waiter)->withSession(['branch_id' => $this->branch->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTakeaway(array $attributes = [], ?Branch $branch = null): Order
    {
        $branch ??= $this->branch;
        $sequence = Order::query()->where('branch_id', $branch->id)->count() + 1;

        return Order::query()->create([
            'branch_id' => $branch->id,
            'session_id' => null,
            'order_no' => 'MV-'.now()->format('ymd').'-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
            'channel' => OrderChannel::TAKEAWAY,
            'status' => OrderStatus::DRAFT,
            'subtotal' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
            'created_by' => $this->waiter->id,
            ...$attributes,
        ]);
    }

    private function createMenuItem(): int
    {
        static $sequence = 0;
        $sequence++;

        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Danh mục '.$sequence,
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('menu_items')->insertGetId([
            'category_id' => $categoryId,
            'sku' => 'TAKEAWAY-'.$sequence,
            'name' => 'Phở bò mang về',
            'item_type' => 'dish',
            'station_code' => 'PHO',
            'base_price' => 50000,
            'tax_rate' => 8,
            'prep_time_seconds' => 300,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addItem(Order $order, string $status): int
    {
        $itemId = DB::table('order_items')->insertGetId([
            'order_id' => $order->id,
            'menu_item_id' => $this->createMenuItem(),
            'item_name_snapshot' => 'Phở bò mang về',
            'unit_price_snapshot' => 50000,
            'quantity' => 1,
            'line_total' => 50000,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $order->update(['subtotal' => 50000, 'total_amount' => 50000]);

        return $itemId;
    }

    private function pay(Order $order, int $amount): void
    {
        DB::table('payments')->insert([
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'method' => PaymentMethod::CASH->value,
            'amount' => $amount,
            'status' => PaymentStatus::SUCCESS->value,
            'confirmed_by' => $this->waiter->id,
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createBranch(): Branch
    {
        return Branch::query()->create([
            'code' => 'TW'.str_pad((string) (Branch::query()->count() + 1), 3, '0', STR_PAD_LEFT),
            'name' => 'Takeaway Branch',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'status' => BranchStatus::ACTIVE,
        ]);
    }

    private function createWaiter(Branch $branch): User
    {
        $user = User::query()->create([
            'username' => 'takeaway_waiter',
            'employee_code' => 'TW001',
            'full_name' => 'Nhân Viên Mang Về',
            'password' => 'Password123!',
            'status' => UserStatus::ACTIVE,
        ]);

        UserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => Role::query()->where('code', ConstantHelper::ROLE_WAITER)->firstOrFail()->id,
            'scope_type' => ScopeType::BRANCH,
            'scope_id' => $branch->id,
            'valid_from' => now()->subMinute(),
        ]);

        return $user;
    }
}
