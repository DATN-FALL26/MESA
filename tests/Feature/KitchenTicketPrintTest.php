<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PrintDocType;
use App\Enums\PrintJobStatus;
use App\Enums\StationCode;
use App\Enums\TicketStatus;
use App\Helpers\ConstantHelper;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\PrintJob;
use App\Models\User;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsKitchenOrders;
use Tests\TestCase;

class KitchenTicketPrintTest extends TestCase
{
    use BuildsKitchenOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceSeeder::class);
        $this->withoutVite();
    }

    public function test_slip_is_printed_only_after_the_kitchen_completes_the_ticket(): void
    {
        $branch = $this->createBranch('PRN01');
        $this->createStation($branch, StationCode::PHO, printerIsActive: true);
        $ticket = $this->createTicket($branch, 'D05', 'Phở bò tái', StationCode::PHO);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->assertDatabaseCount('print_jobs', 0);

        $this->actingAs($kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();
        $this->assertDatabaseCount('print_jobs', 0);

        $this->completeTicket($ticket, $kitchenUser, startCooking: false);

        $printJob = PrintJob::query()->where('ref_id', $ticket->id)->sole();
        $this->assertSame(PrintDocType::KITCHEN_TICKET, $printJob->doc_type);
        $this->assertSame(PrintJobStatus::PRINTED, $printJob->status);
        $this->assertNotNull($printJob->printed_at);

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.index'))
            ->assertOk()
            ->assertSeeInOrder(['Hoàn thành', 'Phở bò tái', 'Đã in tự động'])
            ->assertDontSee('Máy in nhiệt');
    }

    public function test_kds_reports_an_error_when_the_printer_is_offline(): void
    {
        $branch = $this->createBranch('PRN01');
        $this->createStation($branch, StationCode::PHO, printerIsActive: false);
        $ticket = $this->createTicket($branch, 'D05', 'Phở bò tái', StationCode::PHO);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->completeTicket($ticket, $kitchenUser);

        $this->assertSame(PrintJobStatus::FAILED, PrintJob::query()->where('ref_id', $ticket->id)->sole()->status);

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.index'))
            ->assertOk()
            ->assertSee('Máy in lỗi')
            ->assertSee('In lại phiếu');
    }

    public function test_kds_reports_an_error_when_the_branch_has_no_kitchen_printer(): void
    {
        $branch = $this->createBranch('PRN01');
        $ticket = $this->createTicket($branch, 'D05', 'Phở bò tái', StationCode::PHO);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->completeTicket($ticket, $kitchenUser);

        $this->assertDatabaseCount('print_jobs', 0);

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.board'))
            ->assertOk()
            ->assertSee('chi nhánh chưa có máy in bếp');
    }

    public function test_drinks_and_sides_are_printed_on_the_branch_kitchen_printer_after_one_tap(): void
    {
        $branch = $this->createBranch('PRN01');
        $phoStation = $this->createStation($branch, StationCode::PHO, printerIsActive: true);
        $order = $this->createSentOrder($branch, 'D05', [['Trà đá', StationCode::DRINK], ['Quẩy', StationCode::SIDE]]);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $tickets = KitchenTicket::query()->where('order_id', $order->id)->get();
        $this->assertCount(1, $tickets);
        $this->assertCount(2, $tickets->first()->items);

        $this->actingAs($kitchenUser)
            ->get(route('kitchen.board'))
            ->assertOk()
            ->assertSeeInOrder(['Đang nấu', 'Nước & Quẩy', 'Trà đá', 'Xong', 'Hoàn thành']);

        foreach ($tickets as $ticket) {
            $this->assertSame(TicketStatus::PREPARING, $ticket->status);
            $this->actingAs($kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();
            $this->assertSame(TicketStatus::READY, $ticket->fresh()->status);

            $printJob = PrintJob::query()->where('ref_id', $ticket->id)->sole();
            $this->assertSame($phoStation->printer_id, $printJob->printer_id);
            $this->assertSame(PrintJobStatus::PRINTED, $printJob->status);
        }
    }

    public function test_completion_slip_shows_table_order_staff_times_and_items(): void
    {
        $branch = $this->createBranch('PRN01');
        $this->createStation($branch, StationCode::PHO, printerIsActive: true);
        $ticket = $this->createTicket($branch, 'D05', 'Sốt vang', StationCode::PHO, 'ít hành');
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->completeTicket($ticket, $kitchenUser);
        $ticket->refresh();

        $this->actingAs($kitchenUser)
            ->post(route('kitchen.tickets.print', $ticket))
            ->assertOk()
            ->assertSee('PHỞ D05')
            ->assertSee('Mã ĐH: '.$ticket->order->created_at->format('Ymd').'-'.str_pad((string) $ticket->order_id, 4, '0', STR_PAD_LEFT))
            ->assertSee('Bắt đầu:')
            ->assertSee($ticket->fired_at->format('H:i d/m/Y'))
            ->assertSee('Trả món:')
            ->assertSee($ticket->ready_at->format('H:i d/m/Y'))
            ->assertSee('ĐÃ XONG')
            ->assertSeeInOrder(['Tên sản phẩm', 'SL', 'Sốt vang', 'Ghi chú: ít hành'])
            ->assertDontSee('PHIẾU BẾP');
    }

    public function test_each_bowl_is_printed_on_its_own_slip(): void
    {
        $branch = $this->createBranch('PRN01');
        $this->createStation($branch, StationCode::PHO, printerIsActive: true);
        $order = $this->createSentOrder($branch, 'D06', [['Phở chín', StationCode::PHO], ['Phở tái', StationCode::PHO]]);
        $order->items()->where('item_name_snapshot', 'Phở chín')->sole()->update(['quantity' => 2]);
        KitchenTicketItem::query()
            ->whereIn('order_item_id', $order->items()->where('item_name_snapshot', 'Phở chín')->pluck('id'))
            ->update(['sent_quantity' => 2, 'notified_quantity' => 2]);
        $ticket = KitchenTicket::query()->where('order_id', $order->id)->sole();
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->completeTicket($ticket, $kitchenUser);

        $this->assertSame(3, PrintJob::query()->where('ref_id', $ticket->id)->sole()->payload['slip_count']);

        $response = $this->actingAs($kitchenUser)
            ->post(route('kitchen.tickets.print', $ticket))
            ->assertOk()
            ->assertSeeInOrder(['Bát 1/3', 'Phở chín', 'Bát 2/3', 'Phở chín', 'Bát 3/3', 'Phở tái']);

        $this->assertSame(3, substr_count($response->getContent(), '<article class="slip">'));
        $this->assertSame(0, substr_count($response->getContent(), '<td class="qty">2</td>'));

        // Màn bếp: thẻ đã xong có 1 dòng in cho mỗi bát, mỗi dòng có nút "In lại phiếu" riêng.
        $board = $this->actingAs($kitchenUser)->get(route('kitchen.board'))->assertOk();
        $board->assertSeeInOrder(['Bát 1/3', 'Phở chín', 'In lại phiếu', 'Bát 2/3', 'Phở chín', 'In lại phiếu', 'Bát 3/3', 'Phở tái', 'In lại phiếu']);
        $this->assertSame(3, substr_count($board->getContent(), 'data-print-bowl='));

        // In lại bát 2: chỉ ra 1 phiếu, của bát 2.
        $single = $this->actingAs($kitchenUser)
            ->post(route('kitchen.tickets.print', $ticket), ['bowl' => 2])
            ->assertOk()
            ->assertSee('Bát 2/3')
            ->assertDontSee('Bát 1/3')
            ->assertDontSee('Bát 3/3');
        $this->assertSame(1, substr_count($single->getContent(), '<article class="slip">'));
        $this->assertSame(2, PrintJob::query()->where('ref_id', $ticket->id)->latest('id')->first()->payload['bowl']);
    }

    public function test_drinks_are_printed_on_one_slip(): void
    {
        $branch = $this->createBranch('PRN01');
        $this->createStation($branch, StationCode::DRINK, printerIsActive: true);
        $order = $this->createSentOrder($branch, 'D07', [['Trà đá', StationCode::DRINK]]);
        $order->items()->sole()->update(['quantity' => 3]);
        KitchenTicketItem::query()->where('order_item_id', $order->items()->sole()->id)->update(['sent_quantity' => 3, 'notified_quantity' => 3]);
        $ticket = KitchenTicket::query()->where('order_id', $order->id)->sole();
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->completeTicket($ticket, $kitchenUser, startCooking: false);

        $response = $this->actingAs($kitchenUser)
            ->post(route('kitchen.tickets.print', $ticket))
            ->assertOk()
            ->assertDontSee('Bát 1/');

        $this->assertSame(1, substr_count($response->getContent(), '<article class="slip">'));
        $this->assertStringContainsString('<td class="qty">3</td>', $response->getContent());
    }

    public function test_kitchen_staff_can_reprint_a_completed_slip(): void
    {
        $branch = $this->createBranch('PRN01');
        $this->createStation($branch, StationCode::PHO, printerIsActive: true);
        $ticket = $this->createTicket($branch, 'D05', 'Phở bò tái', StationCode::PHO);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->completeTicket($ticket, $kitchenUser);

        $this->actingAs($kitchenUser)
            ->post(route('kitchen.tickets.print', $ticket))
            ->assertOk()
            ->assertSee('In lại lần 1');

        $this->assertSame(2, PrintJob::query()->where('ref_id', $ticket->id)->count());
    }

    public function test_slip_cannot_be_printed_before_the_ticket_is_completed(): void
    {
        $branch = $this->createBranch('PRN01');
        $ticket = $this->createTicket($branch, 'D05', 'Phở bò tái', StationCode::PHO);
        $kitchenUser = $this->createUserWithRole(ConstantHelper::ROLE_KITCHEN, $branch);

        $this->actingAs($kitchenUser)
            ->post(route('kitchen.tickets.print', $ticket))
            ->assertStatus(422);

        $this->assertDatabaseCount('print_jobs', 0);
    }

    public function test_user_without_print_permission_cannot_print(): void
    {
        $branch = $this->createBranch('PRN01');
        $ticket = $this->createTicket($branch, 'D05', 'Phở bò tái', StationCode::PHO);
        $waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $branch);

        $this->actingAs($waiter)
            ->post(route('kitchen.tickets.print', $ticket))
            ->assertForbidden();
    }

    private function completeTicket(KitchenTicket $ticket, User $kitchenUser, bool $startCooking = true): void
    {
        if ($startCooking) {
            $this->actingAs($kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();
        }

        $this->payOrderInFull($ticket->order);
        $this->actingAs($kitchenUser)->patchJson(route('kitchen.tickets.advance', $ticket))->assertOk();
    }
}
