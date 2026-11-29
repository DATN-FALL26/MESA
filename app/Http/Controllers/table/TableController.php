<?php

namespace App\Http\Controllers\table;

use App\Enums\OrderChannel;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Helpers\ConstantHelper;
use App\Http\Controllers\OrderController;
use App\Services\Order\TakeawayCompletion;
use App\Services\Payment\OrderPaymentService;
use App\Http\Controllers\table\Concerns\ResolvesTableBranch;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\SessionTable;
use App\Models\User;
use App\Services\Auth\BranchAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TableController extends BaseController
{
    use ResolvesTableBranch;

    public function __construct(BranchAccessService $branchAccess)
    {
        $this->branchAccess = $branchAccess;
    }

    public function index(Request $request): View
    {
        $branches = $this->accessibleBranches($request);
        abort_if($branches->isEmpty(), 403, 'Bạn chưa được cấp quyền xem chi nhánh nào.');

        $currentBranchId = $this->resolveBranchId($request, required: false);
        if ($currentBranchId === null) {
            return view('branches.select', ['branches' => $branches]);
        }

        $areas = Area::query()
            ->where('branch_id', $currentBranchId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        /** @var Collection<int, DiningTable> $tables */
        $tables = DiningTable::query()
            ->with('area')
            ->where('branch_id', $currentBranchId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $openSessionTables = SessionTable::query()
            ->with('session.openedByUser')
            ->whereIn('table_id', $tables->pluck('id'))
            ->whereNull('left_at')
            ->whereHas('session', fn (Builder $query) => $query->where('status', SessionStatus::OPEN))
            ->get();
        $openSessionsByTableId = $openSessionTables->mapWithKeys(
            fn (SessionTable $sessionTable) => [$sessionTable->table_id => $sessionTable->session],
        );
        $mergeGroupsByTableId = $this->buildMergeGroups($openSessionTables);
        $takeawayOrders = $this->activeTakeawayOrders($currentBranchId);
        $ordersBySessionId = Order::query()
            ->with(['items', 'payments'])
            ->whereIn('session_id', $openSessionsByTableId->values()->pluck('id'))
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->get()
            ->mapWithKeys(function (Order $order): array {
                $items = $order->items
                    ->whereNotNull('item_name_snapshot')
                    ->reject(function ($item): bool {
                        $status = $item->status instanceof \App\Enums\OrderItemStatus
                            ? $item->status->value
                            : (string) $item->status;

                        return $status === 'cancelled';
                    })
                    ->map(fn ($item) => [
                        'name' => $item->item_name_snapshot,
                        'variant' => $item->variant_name_snapshot,
                        'quantity' => (int) $item->quantity,
                        'line_total' => (float) $item->line_total,
                        'status' => $item->status instanceof \App\Enums\OrderItemStatus
                            ? $item->status->value
                            : (string) $item->status,
                        'note' => $item->note,
                    ])
                    ->values();

                return [$order->session_id => [
                    'id' => $order->id,
                    'number' => $order->order_no,
                    'status' => $order->status instanceof \App\Enums\OrderStatus
                        ? $order->status->value
                        : (string) $order->status,
                    'customer_name' => $order->customer_name,
                    'customer_phone' => $order->customer_phone,
                    // Cùng cách tính với trang thanh toán (chỉ món đã gửi bếp).
                    'payment_summary' => collect(app(\App\Services\Payment\OrderPaymentService::class)->summary($order))
                        ->only(['total', 'paid', 'remaining'])->all(),
                    'total' => (float) $order->total_amount,
                    'paid' => (float) $order->payments
                        ->where('status', 'success')
                        ->sum('amount'),
                    'pending_payment' => $order->payments
                        ->where('status', 'pending')
                        ->map(fn ($payment) => [
                            'id' => $payment->id,
                            'method' => $payment->method instanceof \App\Enums\PaymentMethod
                                ? $payment->method->value
                                : (string) $payment->method,
                            'amount' => (float) $payment->amount,
                        ])
                        ->values()
                        ->first(),
                    'items' => $items,
                ]];
            });
        $tableOrderSummariesByTableId = [];
        foreach ($openSessionsByTableId as $tableId => $session) {
            $tableOrderSummariesByTableId[$tableId] = $ordersBySessionId->get($session->id);
        }
        $tableOrderSummariesByTableId = collect($tableOrderSummariesByTableId);
        // Khung "Chi tiết bàn" (admin): món + tiền, ghép bàn, khách, nhân viên phục vụ của phiên đang mở.
        $tableSessionDetails = $openSessionsByTableId->map(function ($session, $tableId) use ($tableOrderSummariesByTableId, $mergeGroupsByTableId): array {
            $order = $tableOrderSummariesByTableId->get($tableId);
            $merge = $mergeGroupsByTableId->get((int) $tableId);
            $money = $order['payment_summary'] ?? ['total' => 0, 'paid' => 0, 'remaining' => 0];

            return [
                'opened_at' => $session->opened_at?->format('H:i d/m'),
                'guest_count' => (int) $session->guest_count,
                'note' => $session->note,
                'employee' => $session->openedByUser?->full_name,
                'customer_name' => $order['customer_name'] ?? null,
                'customer_phone' => $order['customer_phone'] ?? null,
                'merged_codes' => $merge['codes'] ?? [],
                'merged_seats' => $merge['seats'] ?? null,
                'items' => collect($order['items'] ?? [])->map(fn (array $item): array => [
                    'name' => $item['name'].($item['variant'] ? ' ('.$item['variant'].')' : ''),
                    'quantity' => $item['quantity'],
                    'line_total' => (int) round($item['line_total']),
                    'is_pending' => $item['status'] === 'pending',
                ])->values()->all(),
                'total' => (int) $money['total'],
                'paid' => (int) $money['paid'],
                'remaining' => (int) $money['remaining'],
            ];
        });
        $transferLogs = AuditLog::query()
            ->where('branch_id', $currentBranchId)
            ->where('entity_type', 'dining_session')
            ->where('action', 'table_transfer')
            ->orderByDesc('created_at')
            ->select(['entity_id', 'old_value', 'new_value', 'user_id', 'created_at'])
            ->limit(50)
            ->get();
        $transferActors = User::query()
            ->whereIn('id', $transferLogs->pluck('user_id')->filter()->unique())
            ->pluck('full_name', 'id');
        $tableTransferHistoryByTableId = [];
        foreach ($transferLogs as $log) {
            $history = [
                'from' => $log->old_value['table_code'] ?? '—',
                'to' => $log->new_value['table_code'] ?? '—',
                'actor' => $transferActors->get($log->user_id, '—'),
                'at' => $log->created_at?->format('d/m/Y H:i') ?? '—',
            ];
            $tableIds = array_unique(array_filter([
                (int) ($log->old_value['table_id'] ?? 0),
                (int) ($log->new_value['table_id'] ?? 0),
            ]));

            foreach ($tableIds as $tableId) {
                $tableTransferHistoryByTableId[$tableId][] = $history;
            }
        }
        $tableTransferHistoryByTableId = collect($tableTransferHistoryByTableId)
            ->map(fn (array $history) => collect($history));

        foreach ($tables as $table) {
            if ($openSessionsByTableId->has($table->getKey())) {
                $table->setAttribute('status', TableStatus::OCCUPIED);
            }
        }

        $tables = $tables->groupBy(fn ($table) => $table->area?->name ?? 'Khu vực chung');

        $view = $request->user()->hasPermission(ConstantHelper::PERM_TABLE_LAYOUT_MANAGE)
            ? 'tables.admin.index'
            : 'tables.pos.index';

        return view($view, compact(
            'tables',
            'areas',
            'branches',
            'currentBranchId',
            'openSessionsByTableId',
            'mergeGroupsByTableId',
            'tableOrderSummariesByTableId',
            'tableTransferHistoryByTableId',
            'tableSessionDetails',
            'takeawayOrders',
        ));
    }

    /**
     * Đơn mang về vừa hoàn tất còn hiện trong khung chờ thêm khoảng này (giây) rồi ẩn, giống cột "Hoàn thành" của bếp.
     */
    public const TAKEAWAY_DONE_VISIBLE_SECONDS = 15;

    /**
     * Đơn mang về chưa giao cho khách (và đơn vừa hoàn tất trong 15 giây), cũ nhất lên trước,
     * kèm tiến độ bếp và tiền còn phải thu.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function activeTakeawayOrders(int $branchId): \Illuminate\Support\Collection
    {
        $payments = app(OrderPaymentService::class);
        $completion = app(TakeawayCompletion::class);
        $baseQuery = fn () => Order::query()
            ->where('branch_id', $branchId)
            ->where('channel', OrderChannel::TAKEAWAY)
            ->whereNull('session_id');

        // Gỡ đơn bị kẹt: đã giao hết món và đã trả đủ nhưng chưa hoàn tất (vd. giao trước khi có tự hoàn tất).
        $baseQuery()
            ->whereNotIn('status', [OrderStatus::COMPLETED, OrderStatus::CANCELLED])
            ->whereDoesntHave('items', fn (Builder $query) => $query->whereNotIn('status', [OrderItemStatus::SERVED, OrderItemStatus::CANCELLED]))
            ->whereHas('items', fn (Builder $query) => $query->where('status', OrderItemStatus::SERVED))
            ->get()
            ->each(fn (Order $order) => $completion->completeIfDone($order));

        return $baseQuery()
            ->with('items:id,order_id,status,quantity')
            ->where(fn (Builder $query) => $query
                ->whereNotIn('status', [OrderStatus::COMPLETED, OrderStatus::CANCELLED])
                ->orWhere(fn (Builder $doneQuery) => $doneQuery
                    ->where('status', OrderStatus::COMPLETED)
                    ->where('completed_at', '>=', now()->subSeconds(self::TAKEAWAY_DONE_VISIBLE_SECONDS))))
            ->orderBy('id')
            ->get()
            ->map(function (Order $order) use ($payments): array {
                $statuses = $order->items
                    ->reject(fn ($item) => $item->status === OrderItemStatus::CANCELLED)
                    ->map(fn ($item) => $item->status);
                [$label, $tone] = match (true) {
                    $order->status === OrderStatus::COMPLETED => ['Đã giao · Hoàn tất', 'done'],
                    $statuses->isEmpty() => ['Chưa chọn món', 'slate'],
                    $statuses->contains(OrderItemStatus::PENDING) => ['Chưa gửi bếp', 'amber'],
                    $statuses->contains(fn ($status) => in_array($status, [OrderItemStatus::SENT, OrderItemStatus::PREPARING], true)) => ['Bếp đang làm', 'sky'],
                    $statuses->contains(OrderItemStatus::READY) => ['Chờ giao món', 'emerald'],
                    // Đã giao hết món mà đơn vẫn mở nghĩa là khách chưa trả đủ tiền.
                    default => ['Chờ thu tiền', 'amber'],
                };
                $summary = $payments->summary($order);

                return [
                    'id' => $order->id,
                    'number' => OrderController::takeawayNumber($order->order_no),
                    'customer' => collect([$order->customer_name, $order->customer_phone])->filter()->join(' · '),
                    'item_count' => (int) $order->items->reject(fn ($item) => $item->status === OrderItemStatus::CANCELLED)->sum('quantity'),
                    'status_label' => $label,
                    'status_tone' => $tone,
                    'remaining' => $summary['remaining'],
                    'is_paid' => $summary['total'] > 0 && $summary['remaining'] === 0,
                    'created_at' => $order->created_at?->format('H:i'),
                    'is_done' => $order->status === OrderStatus::COMPLETED,
                    'url' => route('orders.takeaway.show', $order->id),
                ];
            });
    }

    /**
     * Bàn gốc là bàn vào phiên sớm nhất; các bàn gộp sau đều trỏ về bàn đó.
     *
     * Luôn nạp đủ mọi bàn của phiên, kể cả khi danh sách bàn đang hiển thị bị lọc theo khu vực.
     *
     * @param  Collection<int, SessionTable>  $sessionTables
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function buildMergeGroups(Collection $sessionTables): \Illuminate\Support\Collection
    {
        $groups = collect();
        $sessionIds = $sessionTables->pluck('session_id')->unique()->values();
        if ($sessionIds->isEmpty()) {
            return $groups;
        }

        $allLinks = SessionTable::query()
            ->with('diningTable:id,code,seats')
            ->whereIn('session_id', $sessionIds)
            ->whereNull('left_at')
            ->get();
        $tablesById = $allLinks->pluck('diningTable')->filter()->keyBy('id');

        foreach ($allLinks->groupBy('session_id') as $links) {
            if ($links->count() < 2) {
                continue;
            }

            $ordered = $links
                ->sortBy(fn (SessionTable $link): array => [
                    $link->joined_at?->getTimestamp() ?? PHP_INT_MAX,
                    (int) $link->table_id,
                ])
                ->values();
            $source = $ordered->first();
            $sourceId = (int) $source->table_id;
            // Giữ cùng thứ tự và độ dài với table_ids để phía JS ghép theo vị trí.
            $codes = $ordered
                ->map(fn (SessionTable $link): string => $tablesById->get($link->table_id)?->code ?? '—')
                ->values()
                ->all();
            $group = [
                'session_id' => (int) $source->session_id,
                'source_id' => $sourceId,
                'source_code' => $tablesById->get($source->table_id)?->code ?? '—',
                'codes' => $codes,
                'table_ids' => $ordered->pluck('table_id')->map(fn ($id): int => (int) $id)->all(),
                'seats' => (int) $ordered->sum(fn (SessionTable $link): int => (int) ($tablesById->get($link->table_id)?->seats ?? 0)),
            ];

            foreach ($ordered as $link) {
                $groups->put((int) $link->table_id, array_merge($group, [
                    'is_source' => (int) $link->table_id === $sourceId,
                ]));
            }
        }

        return $groups;
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->tableRules($request));
        $table = DiningTable::query()->create($validated);

        return response()->json([
            'success' => true,
            'data' => $table,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branchId = $this->resolveBranchId($request);
        $table = DiningTable::query()
            ->where('branch_id', $branchId)
            ->findOrFail($id);
        $validated = $request->validate($this->tableRules($request, $table));

        $result = DB::transaction(function () use ($branchId, $id, $validated): DiningTable|JsonResponse {
            $lockedTable = DiningTable::query()
                ->where('branch_id', $branchId)
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasOpenSession = $lockedTable->sessionTables()
                ->whereNull('left_at')
                ->whereHas('session', fn (Builder $query) => $query->where('status', SessionStatus::OPEN))
                ->exists();

            if ($hasOpenSession && $validated['status'] !== TableStatus::OCCUPIED->value) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bàn đang có phiên dùng bữa mở. Hãy đóng phiên trước khi đổi trạng thái bàn.',
                ], 409);
            }

            $lockedTable->update($validated);

            return $lockedTable->refresh();
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $branchId = $this->resolveBranchId($request);
        $table = DiningTable::query()
            ->where('branch_id', $branchId)
            ->findOrFail($id);

        $hasOpenSession = $table->sessionTables()
            ->whereNull('left_at')
            ->whereHas('session', fn (Builder $query) => $query->where('status', SessionStatus::OPEN))
            ->exists();

        if ($hasOpenSession) {
            return response()->json([
                'success' => false,
                'message' => 'Bàn đang có phiên phục vụ mở. Hãy đóng phiên trước khi xóa bàn.',
            ], 409);
        }

        if (\in_array($table->status, [TableStatus::OCCUPIED, TableStatus::RESERVED], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể xóa bàn đang được sử dụng hoặc đã đặt trước.',
            ], 409);
        }

        $table->delete();

        return response()->json(['success' => true]);
    }

    public function status(Request $request): JsonResponse
    {
        $branchId = $this->resolveBranchId($request);
        /** @var Collection<int, DiningTable> $tables */
        $tables = DiningTable::query()
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->when($request->query('area_id') !== null, fn (Builder $query) => $query
                ->where('area_id', $request->query('area_id')))
            ->select(['id', 'code', 'area_id', 'seats', 'status', 'sort_order'])
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        $openSessionTables = SessionTable::query()
            ->with('session.openedByUser')
            ->whereIn('table_id', $tables->pluck('id'))
            ->whereNull('left_at')
            ->whereHas('session', fn (Builder $query) => $query->where('status', SessionStatus::OPEN))
            ->get();
        $openSessionsByTableId = $openSessionTables->mapWithKeys(
            fn (SessionTable $sessionTable) => [$sessionTable->table_id => $sessionTable->session],
        );
        $mergeGroupsByTableId = $this->buildMergeGroups($openSessionTables);

        foreach ($tables as $table) {
            $openSession = $openSessionsByTableId->get($table->getKey());
            $table->setAttribute('merge_group', $mergeGroupsByTableId->get($table->getKey()));
            if ($openSession !== null) {
                $table->setAttribute('status', TableStatus::OCCUPIED);
                $table->setAttribute('open_session', [
                    'id' => $openSession->getKey(),
                    'guest_count' => $openSession->guest_count,
                    'employee_name' => $openSession->openedByUser->full_name,
                    'opened_by' => $openSession->opened_by,
                    'note' => $openSession->note,
                ]);
            } else {
                $table->setAttribute('open_session', null);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $tables,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function tableRules(Request $request, ?DiningTable $table = null): array
    {
        $branchId = $this->resolveBranchId($request);
        $uniqueCode = Rule::unique((new DiningTable)->getTable(), 'code')
            ->where('branch_id', $branchId)
            ->whereNull('deleted_at');

        if ($table !== null) {
            $uniqueCode->ignore($table->getKey());
        }

        return [
            'branch_id' => ['required', 'integer', Rule::in([$branchId]), Rule::exists('branches', 'id')],
            'area_id' => [
                'required',
                'integer',
                Rule::exists((new Area)->getTable(), 'id')->where('branch_id', $branchId),
            ],
            'code' => ['required', 'string', 'max:20', $uniqueCode],
            'seats' => ['required', 'integer', 'min:1', 'max:32767'],
            // Quán không nhận đặt bàn nên không cho chọn trạng thái "Đã đặt".
            'status' => ['required', Rule::in(array_values(array_diff(TableStatus::values(), [TableStatus::RESERVED->value])))],
        ];
    }
}
