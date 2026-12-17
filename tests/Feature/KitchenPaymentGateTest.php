<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StationCode;
use App\Enums\TicketItemStatus;
use App\Enums\TicketStatus;
use App\Helpers\ConstantHelper;
use App\Models\Branch;
use App\Models\KitchenTicket;
use App\Models\User;
use App\Services\Kitchen\KitchenTicketDispatcher;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsKitchenOrders;
use Tests\TestCase;

/**
 * Bếp: món phải nấu vẫn được "Bắt đầu nấu", nhưng order phải thanh toán đủ mới được "Hoàn thành".
 * Nước / quẩy không bị chặn.
 */
class KitchenPaymentGateTest extends TestCase
{
    use BuildsKitchenOrders;
    use RefreshDatabase;

    private Branch $branch;

    private User $kitchenUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceSeeder::class);
        $this->withoutVite();
        $this->travelTo(today()->setTime(10, 0));

        $this->branch = $this->createBranch('PAYK1');
        $this->kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $this->branch);
    }

    public function test_unpaid_cooked_ticket_can_start_but_cannot_be_completed(): void
    {
        $ticket = $this->createTicket($this->branch, 'C01', 'Phở bò tái', StationCode::PHO);

        $this->actingAs($this->kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();
        $this->assertSame(TicketStatus::PREPARING, $ticket->fresh()->status);

        $this->actingAs($this->kitchenUser)
            ->patchJson(route('kitchen.tickets.advance', $ticket))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Order chưa thanh toán đủ (còn 50.000đ). Thanh toán xong mới bấm Hoàn thành được.');
        $this->assertSame(TicketStatus::PREPARING, $ticket->fresh()->status);

        $this->actingAs($this->kitchenUser)
            ->get(route('kitchen.board'))
            ->assertOk()
            ->assertSee('Chưa thanh toán đủ · còn 50.000đ')
            ->assertSee('Chờ thanh toán');
    }

    public function test_single_item_cannot_be_completed_until_paid(): void
    {
        $ticket = $this->createTicket($this->branch, 'C02', 'Phở bò tái', StationCode::PHO);
        $ticketItem = $ticket->items()->firstOrFail();

        $this->actingAs($this->kitchenUser)->patchJson(route('kitchen.ticket-items.advance', $ticketItem))->assertOk();
        $this->actingAs($this->kitchenUser)->patchJson(route('kitchen.ticket-items.advance', $ticketItem))->assertStatus(422);
        $this->assertSame(TicketItemStatus::PREPARING, $ticketItem->fresh()->status);
    }

    public function test_cooked_ticket_completes_after_full_payment(): void
    {
        $ticket = $this->createTicket($this->branch, 'C03', 'Phở bò tái', StationCode::PHO);
        $this->actingAs($this->kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();

        $this->payOrderInFull($ticket->order);

        $this->actingAs($this->kitchenUser)
            ->get(route('kitchen.board'))
            ->assertOk()
            ->assertDontSee('Chờ thanh toán');

        $this->actingAs($this->kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();
        $this->assertSame(TicketStatus::READY, $ticket->fresh()->status);
    }

    public function test_unpaid_ticket_hides_after_5_minutes_and_returns_after_payment(): void
    {
        $ticket = $this->createTicket($this->branch, 'C05', 'Phở gầu', StationCode::PHO);
        $this->actingAs($this->kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();

        $this->travel(4)->minutes();
        $this->actingAs($this->kitchenUser)->get(route('kitchen.board'))->assertOk()
            ->assertSee('Phở gầu')
            ->assertSee('Chờ thanh toán');

        $this->travel(2)->minutes();
        $this->actingAs($this->kitchenUser)->get(route('kitchen.board'))->assertOk()
            ->assertDontSee('Phở gầu')
            ->assertDontSee('Chờ thanh toán');

        $this->payOrderInFull($ticket->order);
        $this->actingAs($this->kitchenUser)->get(route('kitchen.board'))->assertOk()
            ->assertSee('Phở gầu')
            ->assertDontSee('Chờ thanh toán');
    }

    public function test_drinks_are_not_blocked_by_payment(): void
    {
        $order = $this->createSentOrder($this->branch, 'C04', [['Trà đá', StationCode::DRINK]]);
        $ticket = KitchenTicket::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertTrue(KitchenTicketDispatcher::isReadyMade($ticket->items()->firstOrFail()->orderItem));

        $this->actingAs($this->kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();
        $this->assertSame(TicketStatus::READY, $ticket->fresh()->status);
    }
}
