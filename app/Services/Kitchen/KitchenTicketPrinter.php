<?php

declare(strict_types=1);

namespace App\Services\Kitchen;

use App\Enums\PrintDocType;
use App\Enums\PrinterType;
use App\Enums\PrintJobStatus;
use App\Enums\TicketItemStatus;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Printer;
use App\Models\PrintJob;
use Illuminate\Support\Collection;

/**
 * MOD04 – INV-17: in phiếu trả món (mô phỏng máy in nhiệt).
 *
 * - Tự in khi bếp bấm "Hoàn thành" phiếu: gửi lệnh tới máy in gắn với quầy chế biến.
 * - Máy in đang hoạt động: lệnh in thành công ngay. Máy in tắt / mất kết nối: lệnh in thất bại để KDS báo lỗi.
 * - Quầy chưa gắn máy in riêng: dùng máy in bếp của chi nhánh. Chi nhánh không có máy in bếp nào thì KDS báo lỗi.
 */
class KitchenTicketPrinter
{
    /**
     * Tự in phiếu trả món khi phiếu bếp vừa hoàn thành.
     */
    public function autoPrint(KitchenTicket $ticket): ?PrintJob
    {
        return $this->send($ticket, retryCount: 0);
    }

    /**
     * In lại phiếu (bếp bấm "In lại phiếu").
     */
    public function reprint(KitchenTicket $ticket, ?int $bowl = null): ?PrintJob
    {
        $previousJobCount = PrintJob::query()
            ->where('doc_type', PrintDocType::KITCHEN_TICKET)
            ->where('ref_id', $ticket->getKey())
            ->count();

        return $this->send($ticket, retryCount: $previousJobCount, bowl: $bowl);
    }

    /**
     * Lệnh in gần nhất của từng bát trong mỗi phiếu: [ticket_id => [bowl => PrintJob]].
     * Bát chưa in lại riêng thì dùng lệnh in gần nhất của cả phiếu (bowl = 0).
     *
     * @param  Collection<int, int>  $ticketIds
     * @return Collection<int, Collection<int, PrintJob>>
     */
    public function latestJobsByBowlFor(Collection $ticketIds): Collection
    {
        if ($ticketIds->isEmpty()) {
            return collect();
        }

        return PrintJob::query()
            ->where('doc_type', PrintDocType::KITCHEN_TICKET)
            ->whereIn('ref_id', $ticketIds->all())
            ->orderBy('id')
            ->get()
            ->groupBy('ref_id')
            ->map(fn (Collection $jobs): Collection => $jobs->keyBy(fn (PrintJob $job): int => (int) data_get($job->payload, 'bowl', 0)));
    }

    /**
     * Lệnh in gần nhất của từng phiếu bếp, theo mã phiếu.
     *
     * @param  Collection<int, int>  $ticketIds
     * @return Collection<int, PrintJob>
     */
    public function latestJobsFor(Collection $ticketIds): Collection
    {
        if ($ticketIds->isEmpty()) {
            return collect();
        }

        return PrintJob::query()
            ->where('doc_type', PrintDocType::KITCHEN_TICKET)
            ->whereIn('ref_id', $ticketIds->all())
            ->orderBy('id')
            ->get()
            ->keyBy('ref_id');
    }

    /**
     * Máy in của quầy; quầy chưa gắn máy in riêng (vd. quầy Nước, quầy Món kèm) thì dùng máy in bếp của chi nhánh.
     */
    public function printerFor(KitchenTicket $ticket): ?Printer
    {
        $ticket->loadMissing('station.printer');

        return $ticket->station->printer ?? Printer::query()
            ->where('branch_id', $ticket->branch_id)
            ->where('type', PrinterType::KITCHEN)
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->first();
    }

    /**
     * Chia phiếu trả món thành từng tờ in: món phải nấu in mỗi bát 1 tờ (2 bát chín → 2 tờ),
     * nước / quẩy in gộp 1 tờ như cũ.
     *
     * @return list<array{bowl: int|null, bowls: int|null, lines: list<array{item: KitchenTicketItem, quantity: int}>}>
     */
    public static function slipsFor(KitchenTicket $ticket): array
    {
        $items = $ticket->items
            ->where('status', '!=', TicketItemStatus::CANCELLED)
            ->sortBy('id')
            ->values();

        $isReadyMade = $items->isNotEmpty()
            && $items->every(fn (KitchenTicketItem $item): bool => KitchenTicketDispatcher::isReadyMade($item->orderItem));

        if ($isReadyMade) {
            return [[
                'bowl' => null,
                'bowls' => null,
                'lines' => $items->map(fn (KitchenTicketItem $item): array => ['item' => $item, 'quantity' => $item->sentQuantity()])->all(),
            ]];
        }

        $bowls = (int) $items->sum(fn (KitchenTicketItem $item): int => max(0, $item->sentQuantity()));
        $slips = [];

        foreach ($items as $item) {
            for ($i = 0; $i < $item->sentQuantity(); $i++) {
                $slips[] = [
                    'bowl' => count($slips) + 1,
                    'bowls' => $bowls,
                    'lines' => [['item' => $item, 'quantity' => 1]],
                ];
            }
        }

        return $slips;
    }

    private function send(KitchenTicket $ticket, int $retryCount, ?int $bowl = null): ?PrintJob
    {
        $printer = $this->printerFor($ticket);

        if ($printer === null) {
            return null;
        }

        $printerIsOnline = $printer->is_active;
        $ticket->loadMissing('items.orderItem.menuItem');

        return PrintJob::query()->create([
            'printer_id' => $printer->getKey(),
            'doc_type' => PrintDocType::KITCHEN_TICKET,
            'ref_id' => $ticket->getKey(),
            'payload' => [
                'ticket_no' => $ticket->ticket_no,
                'station' => $ticket->station->name,
                'order_id' => $ticket->order_id,
                // Tự in: in tất cả các tờ (mỗi bát 1 tờ). In lại 1 bát: chỉ 1 tờ của bát đó.
                'slip_count' => $bowl !== null ? 1 : count(self::slipsFor($ticket)),
                'bowl' => $bowl,
            ],
            'status' => $printerIsOnline ? PrintJobStatus::PRINTED : PrintJobStatus::FAILED,
            'retry_count' => $retryCount,
            'printed_at' => $printerIsOnline ? now() : null,
        ]);
    }
}
