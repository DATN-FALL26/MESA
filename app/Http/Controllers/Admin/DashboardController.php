<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BranchStatus;
use App\Helpers\ConstantHelper;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Services\Auth\BranchAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function __construct(private BranchAccessService $branchAccess) {}

    private function applyValidOrderScope($query, string $column = 'orders.status')
    {
        $table = str_contains($column, '.') ? explode('.', $column)[0] : 'orders';
        $col = str_contains($column, '.') ? explode('.', $column)[1] : $column;

        if (Schema::hasTable($table) && Schema::hasColumn($table, $col)) {
            $query->whereNotIn($column, [
                'cancelled', 'canceled', 'void', 'draft', 'unpaid', 'pending_payment',
                'da_huy', 'huy', 'nhap', 'chua_thanh_toan',
            ]);
        }

        return $query;
    }

    private function resolveOrderAmountColumn(): ?string
    {
        if (!Schema::hasTable('orders')) {
            return null;
        }

        foreach (['total_amount', 'grand_total', 'final_amount', 'amount', 'total'] as $col) {
            if (Schema::hasColumn('orders', $col)) {
                return $col;
            }
        }

        return null;
    }

    private function resolveMenuPriceColumn(): ?string
    {
        if (!Schema::hasTable('menu_items')) {
            return null;
        }

        foreach (['price', 'base_price', 'selling_price', 'unit_price', 'default_price', 'cost', 'amount'] as $col) {
            if (Schema::hasColumn('menu_items', $col)) {
                return $col;
            }
        }

        return null;
    }

    private function resolveOrderItemUnitPriceColumn(): ?string
    {
        if (!Schema::hasTable('order_items')) {
            return null;
        }

        foreach (['unit_price', 'price', 'selling_price', 'item_price', 'amount'] as $col) {
            if (Schema::hasColumn('order_items', $col)) {
                return $col;
            }
        }

        return null;
    }

    private function resolveOrderItemSubtotalColumn(): ?string
    {
        if (!Schema::hasTable('order_items')) {
            return null;
        }

        foreach (['subtotal', 'line_total', 'total_price', 'total_amount'] as $col) {
            if (Schema::hasColumn('order_items', $col)) {
                return $col;
            }
        }

        return null;
    }

    public function index(Request $request)
    {
        $user = $this->currentUser($request);
        $branchId = $this->resolveBranchId($request, $user);
        if ($branchId === false) {
            return view('branches.select', [
                'branches' => $this->selectableBranches($user),
                'action' => route('admin.dashboard'),
            ]);
        }

        $filter = $request->input('filter', 'week');
        if (!in_array($filter, ['day', 'week', 'month', 'year'], true)) {
            $filter = 'week';
        }

        $branches = $this->selectableBranches($user);
        [$fromAt, $toAt, $periodLabel] = $this->periodRange($filter);

        // Thẻ đầu trang theo khoảng thời gian đang lọc (Hôm nay / Tuần này / Tháng này / Năm nay).
        // Doanh thu = tiền đã thu thành công (không tính order chưa trả, QR lỗi / đang chờ).
        $doanhThu = $this->paidRevenue($branchId, $fromAt, $toAt);
        $tongDon = $this->validOrders($branchId, $fromAt, $toAt)->count();
        $soBatPhoDaBan = $this->phoBowlsSold($branchId, $fromAt, $toAt);

        // Món bán chạy nhất / bán ít nhất theo khoảng thời gian đang lọc (bỏ món đã hủy, có % đóng góp doanh thu).
        $itemRanking = $this->itemRanking($branchId, $fromAt, $toAt);
        $topItems = $itemRanking->where('qty', '>', 0)->sortByDesc('qty')->take(5)->values();
        // Bán ít nhất: xét cả món đang bán chưa bán được phần nào (0 phần).
        $leastItems = $itemRanking->where('is_active', true)->sortBy([['qty', 'asc'], ['name', 'asc']])->take(5)->values();

        $monBanChay = $topItems->isNotEmpty()
            ? (object) ['dish' => (object) ['name' => $topItems->first()['name']], 'total_qty' => $topItems->first()['qty']]
            : null;
        $monItOrder = $leastItems->isNotEmpty()
            ? (object) ['dish' => (object) ['name' => $leastItems->first()['name']], 'total_qty' => $leastItems->first()['qty']]
            : null;

        [$chartLabels, $chartData] = $this->revenueChart($branchId, $filter);

        // Giờ cao điểm: số đơn + doanh thu đã thu theo từng giờ trong khoảng đang lọc.
        $hourly = $this->hourlyStats($branchId, $fromAt, $toAt);
        $peakHour = $this->peakHour($hourly);

        $paymentStats = $this->paymentBreakdown($branchId, $fromAt, $toAt);

        $donHangs = collect();
        if (Schema::hasTable('orders')) {
            $donHangs = DB::table('orders')
                ->where('orders.branch_id', $branchId)
                ->orderByDesc('orders.created_at')
                ->limit(5)
                ->get();
        }

        // So sánh các chi nhánh: chỉ tài khoản Admin mới xem được, và cần có từ 2 chi nhánh trở lên.
        $branchComparison = $user->hasRole(ConstantHelper::ROLE_ADMIN) && $branches->count() >= 2
            ? $branches->values()->map(fn (Branch $branch, int $position): array => $this->branchSummary($branch, $fromAt, $toAt, $position))
            : collect();

        return view('admin.dashboard', compact(
            'branches',
            'branchId',
            'filter',
            'periodLabel',
            'doanhThu',
            'tongDon',
            'soBatPhoDaBan',
            'monBanChay',
            'monItOrder',
            'topItems',
            'leastItems',
            'chartLabels',
            'chartData',
            'hourly',
            'peakHour',
            'donHangs',
            'paymentStats',
            'branchComparison'
        ));
    }

    /**
     * API giờ cao điểm cho dashboard: số đơn và doanh thu đã thu theo từng giờ.
     */
    public function getHourlyTrafficStats(Request $request)
    {
        $branchId = $this->resolveBranchId($request, $this->currentUser($request));
        abort_if($branchId === false, 422, 'Vui lòng chọn chi nhánh trước khi xem thống kê.');

        $filter = in_array($request->input('filter'), ['day', 'week', 'month', 'year'], true) ? $request->input('filter') : 'day';
        [$fromAt, $toAt, $periodLabel] = $this->periodRange($filter);
        $hourly = $this->hourlyStats($branchId, $fromAt, $toAt);

        return response()->json([
            'status' => 'success',
            'data' => [
                'period' => $periodLabel,
                'hours' => $hourly,
                'peak' => $this->peakHour($hourly),
            ],
        ]);
    }

    /**
     * Khoảng thời gian theo bộ lọc: hôm nay / tuần này / tháng này / năm nay.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function periodRange(string $filter): array
    {
        $now = Carbon::now();

        return match ($filter) {
            'day' => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'Hôm nay'],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), 'Tháng này'],
            'year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear(), 'Năm nay'],
            default => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()->endOfWeek(Carbon::SUNDAY), 'Tuần này'],
        };
    }

    /**
     * Các khoản thanh toán thành công của chi nhánh trong khoảng thời gian (theo lúc trả tiền).
     */
    private function successPayments(int $branchId, Carbon $fromAt, Carbon $toAt)
    {
        return DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.branch_id', $branchId)
            ->where('payments.status', 'success')
            ->whereRaw('COALESCE(payments.paid_at, payments.created_at) BETWEEN ? AND ?', [$fromAt, $toAt]);
    }

    private function paidRevenue(int $branchId, Carbon $fromAt, Carbon $toAt): float
    {
        return (float) ($this->successPayments($branchId, $fromAt, $toAt)->sum('payments.amount') ?? 0);
    }

    /**
     * Order hợp lệ (không phải nháp / đã hủy) tạo trong khoảng thời gian.
     */
    private function validOrders(int $branchId, Carbon $fromAt, Carbon $toAt)
    {
        return DB::table('orders')
            ->where('orders.branch_id', $branchId)
            ->whereNotIn('orders.status', ['draft', 'cancelled'])
            ->whereBetween('orders.created_at', [$fromAt, $toAt]);
    }

    /**
     * Món đã gọi thật (đã gửi bếp, không tính món chưa gửi / đã hủy) trong khoảng thời gian.
     */
    private function soldItems(int $branchId, Carbon $fromAt, Carbon $toAt)
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.branch_id', $branchId)
            ->whereNotIn('orders.status', ['draft', 'cancelled'])
            ->whereNotIn('order_items.status', ['pending', 'cancelled'])
            ->whereBetween('order_items.created_at', [$fromAt, $toAt]);
    }

    private function phoBowlsSold(int $branchId, Carbon $fromAt, Carbon $toAt): int
    {
        return (int) ($this->soldItems($branchId, $fromAt, $toAt)
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->where(fn ($query) => $query
                ->whereRaw('LOWER(menu_items.name) LIKE ?', ['%phở%'])
                ->orWhereRaw('LOWER(menu_items.name) LIKE ?', ['%pho%']))
            ->sum('order_items.quantity') ?? 0);
    }

    /**
     * Số phần bán, doanh thu và % đóng góp doanh thu của từng món (gồm cả món đang bán chưa bán được phần nào).
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, name: string, qty: int, revenue: float, percent: float, is_active: bool}>
     */
    private function itemRanking(int $branchId, Carbon $fromAt, Carbon $toAt): \Illuminate\Support\Collection
    {
        $sold = $this->soldItems($branchId, $fromAt, $toAt)
            ->groupBy('order_items.menu_item_id')
            ->selectRaw('order_items.menu_item_id, SUM(order_items.quantity) as qty, SUM(order_items.line_total) as revenue, MAX(order_items.item_name_snapshot) as snapshot_name')
            ->get()
            ->keyBy('menu_item_id');

        $totalRevenue = (float) $sold->sum('revenue');

        $menuItems = DB::table('menu_items')
            ->where(fn ($query) => $query
                ->whereIn('id', $sold->keys()->all())
                ->orWhere(fn ($active) => $active->where('is_active', true)->whereNull('deleted_at')))
            ->get(['id', 'name', 'is_active', 'deleted_at']);

        return $menuItems->map(function ($menuItem) use ($sold, $totalRevenue): array {
            $row = $sold->get($menuItem->id);
            $revenue = (float) ($row->revenue ?? 0);

            return [
                'id' => (int) $menuItem->id,
                'name' => (string) ($menuItem->name ?: ($row->snapshot_name ?? 'Món #'.$menuItem->id)),
                'qty' => (int) ($row->qty ?? 0),
                'revenue' => $revenue,
                'percent' => $totalRevenue > 0 ? round($revenue / $totalRevenue * 100, 1) : 0.0,
                'is_active' => (bool) $menuItem->is_active && $menuItem->deleted_at === null,
            ];
        })->values();
    }

    /**
     * Ca bán cố định của quán: từ 6h sáng đến 12h trưa (cột cuối là 11h–12h).
     */
    private const SHIFT_START_HOUR = 6;

    private const SHIFT_END_HOUR = 12;

    /**
     * Số đơn (theo giờ tạo order) và doanh thu đã thu (theo giờ trả tiền) cho từng giờ trong ca bán.
     *
     * @return list<array{hour: int, label: string, orders: int, revenue: float}>
     */
    private function hourlyStats(int $branchId, Carbon $fromAt, Carbon $toAt): array
    {
        $orders = $this->validOrders($branchId, $fromAt, $toAt)
            ->selectRaw('HOUR(orders.created_at) as hour_of_day, COUNT(*) as total')
            ->groupBy('hour_of_day')
            ->pluck('total', 'hour_of_day');

        $revenue = $this->successPayments($branchId, $fromAt, $toAt)
            ->selectRaw('HOUR(COALESCE(payments.paid_at, payments.created_at)) as hour_of_day, SUM(payments.amount) as total')
            ->groupBy('hour_of_day')
            ->pluck('total', 'hour_of_day');

        // Chỉ hiện các giờ trong ca bán, đơn ngoài ca không đưa lên biểu đồ.
        $rows = [];
        for ($hour = self::SHIFT_START_HOUR; $hour < self::SHIFT_END_HOUR; $hour++) {
            $rows[] = [
                'hour' => $hour,
                'label' => $hour.'h',
                'orders' => (int) ($orders[$hour] ?? 0),
                'revenue' => (float) ($revenue[$hour] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Giờ đông khách nhất (nhiều đơn nhất, hòa thì lấy giờ doanh thu cao hơn).
     *
     * @param  list<array{hour: int, label: string, orders: int, revenue: float}>  $hourly
     * @return array{hour: int, label: string, orders: int, revenue: float}|null
     */
    private function peakHour(array $hourly): ?array
    {
        $peak = collect($hourly)
            ->filter(fn (array $row): bool => $row['orders'] > 0 || $row['revenue'] > 0)
            ->sortBy([['orders', 'desc'], ['revenue', 'desc']])
            ->first();

        if ($peak === null) {
            return null;
        }

        $peak['label'] = $peak['hour'].'h–'.($peak['hour'] + 1).'h';

        return $peak;
    }

    /**
     * Biểu đồ doanh thu đã thu: theo giờ (ngày), theo ngày (tuần), theo tuần (tháng), theo tháng (năm).
     *
     * @return array{0: list<string>, 1: list<float>}
     */
    private function revenueChart(int $branchId, string $filter): array
    {
        $now = Carbon::now();
        $buckets = [];

        if ($filter === 'day') {
            foreach ($this->hourlyStats($branchId, $now->copy()->startOfDay(), $now->copy()->endOfDay()) as $row) {
                $buckets[] = [$row['label'], $row['revenue']];
            }

            return [array_column($buckets, 0), array_column($buckets, 1)];
        }

        if ($filter === 'year') {
            for ($month = 1; $month <= 12; $month++) {
                $start = Carbon::create($now->year, $month, 1)->startOfMonth();
                $buckets[] = ['Tháng '.$month, $start, $start->copy()->endOfMonth()];
            }
        } elseif ($filter === 'month') {
            $weekNumber = 1;
            for ($startDay = 1; $startDay <= $now->daysInMonth; $startDay += 7) {
                $start = Carbon::create($now->year, $now->month, $startDay)->startOfDay();
                $end = Carbon::create($now->year, $now->month, min($startDay + 6, $now->daysInMonth))->endOfDay();
                $buckets[] = ['Tuần '.$weekNumber++, $start, $end];
            }
        } else {
            $dayNames = ['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ Nhật'];
            $startOfWeek = $now->copy()->startOfWeek(Carbon::MONDAY);
            foreach ($dayNames as $index => $dayName) {
                $day = $startOfWeek->copy()->addDays($index);
                $buckets[] = [$dayName, $day->copy()->startOfDay(), $day->copy()->endOfDay()];
            }
        }

        return [
            array_map(fn (array $bucket): string => $bucket[0], $buckets),
            array_map(fn (array $bucket): float => $this->paidRevenue($branchId, $bucket[1], $bucket[2]), $buckets),
        ];
    }

    /**
     * Tiền mặt / chuyển khoản đã thu thành công trong khoảng thời gian.
     *
     * @return array{cash: float, transfer: float}
     */
    private function paymentBreakdown(int $branchId, Carbon $fromAt, Carbon $toAt): array
    {
        $byMethod = $this->successPayments($branchId, $fromAt, $toAt)
            ->groupBy('payments.method')
            ->selectRaw('payments.method, SUM(payments.amount) as total')
            ->pluck('total', 'method');

        $cash = (float) ($byMethod['cash'] ?? 0);

        return [
            'cash' => $cash,
            'transfer' => (float) $byMethod->sum() - $cash,
        ];
    }

    /**
     * Số liệu tóm tắt một chi nhánh để so sánh giữa các chi nhánh.
     *
     * @return array{id: int, name: string, short_name: string, revenue: float, orders: int, avg_order: float, bowls: int, peak: string, top_item: string, top_item_name: string|null, top_item_qty: int}
     */
    private function branchSummary(Branch $branch, Carbon $fromAt, Carbon $toAt, int $position = 0): array
    {
        $branchId = (int) $branch->id;
        $revenue = $this->paidRevenue($branchId, $fromAt, $toAt);
        $orders = $this->validOrders($branchId, $fromAt, $toAt)->count();
        $peak = $this->peakHour($this->hourlyStats($branchId, $fromAt, $toAt));
        $topItem = $this->itemRanking($branchId, $fromAt, $toAt)->where('qty', '>', 0)->sortByDesc('qty')->first();

        return [
            'id' => $branchId,
            'name' => (string) $branch->name,
            'revenue' => $revenue,
            'orders' => $orders,
            'avg_order' => $orders > 0 ? round($revenue / $orders) : 0.0,
            'bowls' => $this->phoBowlsSold($branchId, $fromAt, $toAt),
            'peak' => $peak['label'] ?? '—',
            'top_item' => $topItem ? $topItem['name'].' ('.$topItem['qty'].')' : '—',
            'top_item_name' => $topItem['name'] ?? null,
            'top_item_qty' => (int) ($topItem['qty'] ?? 0),
            'short_name' => $this->branchShortName((string) $branch->name, $position),
        ];
    }

    /**
     * Tên ngắn dưới cột biểu đồ, ví dụ "Phở MESA - Chi nhánh 1 (Quận 1)" → "CN1 (Quận 1)".
     */
    private function branchShortName(string $name, int $position): string
    {
        $number = preg_match('/chi nhánh\s*(\d+)/iu', $name, $match) ? $match[1] : (string) ($position + 1);
        $area = preg_match('/\(([^)]+)\)\s*$/u', $name, $match) ? ' ('.$match[1].')' : '';

        return 'CN'.$number.$area;
    }

    public function orderDetail(Request $request, $id)
    {
        $user = $this->currentUser($request);
        $branchId = $this->resolveBranchId($request, $user);
        abort_if($branchId === false, 422, 'Vui lòng chọn chi nhánh trước khi xem đơn hàng.');

        if (!Schema::hasTable('orders')) {
            return response()->json(['message' => 'Không tìm thấy bảng orders'], 404);
        }

        $order = DB::table('orders')->where('id', $id)->first();
        if (!$order) {
            return response()->json(['message' => 'Không tìm thấy đơn hàng'], 404);
        }

        abort_unless(isset($order->branch_id), 404);
        $this->branchAccess->authorizeBranch(
            $user,
            (int) $order->branch_id,
            [ConstantHelper::PERM_DASHBOARD_VIEW]
        );
        abort_unless((int) $order->branch_id === $branchId, 404);

        $branchName = null;
        if (Schema::hasTable('branches') && isset($order->branch_id)) {
            $branch = DB::table('branches')->where('id', $order->branch_id)->first();
            $branchName = $branch->name ?? null;
        }

        $items = [];
        if (Schema::hasTable('order_items') && Schema::hasColumn('order_items', 'order_id')) {
            $q = DB::table('order_items')->where('order_items.order_id', $id);
            $qtyExpr = Schema::hasColumn('order_items', 'quantity') ? 'order_items.quantity' : '1';
            $itemPriceCol = $this->resolveOrderItemUnitPriceColumn();
            $subtotalCol = $this->resolveOrderItemSubtotalColumn();

            $hasMenu = Schema::hasTable('menu_items') && Schema::hasColumn('order_items', 'menu_item_id');
            if ($hasMenu) {
                $q->leftJoin('menu_items', 'order_items.menu_item_id', '=', 'menu_items.id');
                $menuPriceCol = $this->resolveMenuPriceColumn();

                $candidates = [];
                if ($itemPriceCol) {
                    $candidates[] = 'order_items.' . $itemPriceCol;
                }
                if ($subtotalCol) {
                    $candidates[] = '(order_items.' . $subtotalCol . ' / NULLIF(' . $qtyExpr . ', 0))';
                }
                if ($menuPriceCol) {
                    $candidates[] = 'menu_items.' . $menuPriceCol;
                }
                $candidates[] = '0';

                $unitPriceExpr = count($candidates) === 1
                    ? $candidates[0]
                    : 'COALESCE(' . implode(', ', $candidates) . ')';

                $items = $q->select(
                    'order_items.id',
                    DB::raw("COALESCE(menu_items.name, CONCAT('Món #', order_items.menu_item_id)) as name"),
                    DB::raw($qtyExpr . ' as quantity'),
                    DB::raw($unitPriceExpr . ' as unit_price')
                )->get();
            } else {
                $candidates = [];
                if ($itemPriceCol) {
                    $candidates[] = 'order_items.' . $itemPriceCol;
                }
                if ($subtotalCol) {
                    $candidates[] = '(order_items.' . $subtotalCol . ' / NULLIF(' . $qtyExpr . ', 0))';
                }
                $candidates[] = '0';

                $unitPriceExpr = count($candidates) === 1
                    ? $candidates[0]
                    : 'COALESCE(' . implode(', ', $candidates) . ')';

                $items = $q->select(
                    'id',
                    DB::raw("'Món ăn' as name"),
                    DB::raw($qtyExpr . ' as quantity'),
                    DB::raw($unitPriceExpr . ' as unit_price')
                )->get();
            }
        }

        $amountCol = $this->resolveOrderAmountColumn();
        $totalAmount = $amountCol ? (float) ($order->{$amountCol} ?? 0) : 0;

        return response()->json([
            'id' => $order->id,
            'code' => $order->order_code ?? $order->code ?? ('#' . $order->id),
            'status' => $order->status ?? 'Đã ghi nhận',
            'branch_name' => $branchName,
            'payment_method' => $order->payment_method ?? null,
            'created_at' => $order->created_at ?? null,
            'total_amount' => $totalAmount,
            'items' => $items,
        ]);
    }

    public function reports(Request $request)
    {
        $user = $this->currentUser($request);
        $branchId = $this->resolveBranchId($request, $user);
        if ($branchId === false) {
            return view('branches.select', [
                'branches' => $this->selectableBranches($user),
                'action' => route('admin.reports'),
            ]);
        }

        $fromDate = $request->input('from_date', Carbon::today()->subDays(7)->format('Y-m-d'));
        $toDate = $request->input('to_date', Carbon::today()->format('Y-m-d'));

        $branches = $this->selectableBranches($user);

        $tongDoanhThuKy = 0.0;
        $tongSoTo = 0;
        $hasBranchOnOrders = Schema::hasTable('orders') && Schema::hasColumn('orders', 'branch_id');

        if (Schema::hasTable('orders')) {
            $amountCol = $this->resolveOrderAmountColumn();
            $q = DB::table('orders')->whereBetween('orders.created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
            if ($hasBranchOnOrders) {
                $q->where('orders.branch_id', $branchId);
            }
            $this->applyValidOrderScope($q, 'orders.status');
            if ($amountCol) {
                $tongDoanhThuKy = (float) ((clone $q)->sum('orders.' . $amountCol) ?? 0);
            }
        }

        if (Schema::hasTable('order_items')) {
            $qi = DB::table('order_items');
            if (Schema::hasColumn('order_items', 'created_at')) {
                $qi->whereBetween('order_items.created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
            }
            if (Schema::hasColumn('order_items', 'order_id') && Schema::hasTable('orders')) {
                $qi->join('orders', 'order_items.order_id', '=', 'orders.id');
                $this->applyValidOrderScope($qi, 'orders.status');
                if ($hasBranchOnOrders) {
                    $qi->where('orders.branch_id', $branchId);
                }
                if (!Schema::hasColumn('order_items', 'created_at') && Schema::hasColumn('orders', 'created_at')) {
                    $qi->whereBetween('orders.created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
                }
            } elseif (Schema::hasColumn('order_items', 'branch_id')) {
                $qi->where('order_items.branch_id', $branchId);
            }
            $qtyCol = Schema::hasColumn('order_items', 'quantity') ? 'order_items.quantity' : '1';
            $tongSoTo = (int) ((clone $qi)->sum(DB::raw($qtyCol)) ?? 0);
        }

        $tongGiaVonKy = 0.0;
        $tongLoiNhuanKy = 0.0;
        if (Schema::hasTable('order_items') && Schema::hasColumn('order_items', 'cogs_total')) {
            $qCogs = DB::table('order_items');
            if (Schema::hasTable('orders') && Schema::hasColumn('order_items', 'order_id')) {
                $qCogs->join('orders', 'order_items.order_id', '=', 'orders.id')
                    ->whereBetween('orders.created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
                $this->applyValidOrderScope($qCogs, 'orders.status');
                if ($hasBranchOnOrders) {
                    $qCogs->where('orders.branch_id', $branchId);
                } else {
                    $qCogs->whereRaw('1 = 0');
                }
            } else {
                $qCogs->whereBetween('order_items.created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
                if (Schema::hasColumn('order_items', 'branch_id')) {
                    $qCogs->where('order_items.branch_id', $branchId);
                } else {
                    $qCogs->whereRaw('1 = 0');
                }
            }
            $tongGiaVonKy = (float) ((clone $qCogs)->sum('order_items.cogs_total') ?? 0);
            if (Schema::hasColumn('order_items', 'gross_profit')) {
                $tongLoiNhuanKy = (float) ((clone $qCogs)->sum('order_items.gross_profit') ?? 0);
            }
        }

        if ($tongLoiNhuanKy == 0.0 && $tongDoanhThuKy > 0 && $tongGiaVonKy > 0) {
            $tongLoiNhuanKy = max(0, $tongDoanhThuKy - $tongGiaVonKy);
        }

        $foodCostPercentage = $tongDoanhThuKy > 0 ? round(($tongGiaVonKy / $tongDoanhThuKy) * 100, 1) : 0;
        $marginPercentage = $tongDoanhThuKy > 0 ? round(($tongLoiNhuanKy / $tongDoanhThuKy) * 100, 1) : 0;

        $topMonAn = collect();
        if (Schema::hasTable('order_items') && Schema::hasTable('menu_items')) {
            $qtyExpr = Schema::hasColumn('order_items', 'quantity') ? 'order_items.quantity' : '1';
            $itemPriceCol = $this->resolveOrderItemUnitPriceColumn();
            $subtotalCol = $this->resolveOrderItemSubtotalColumn();
            $menuPriceCol = $this->resolveMenuPriceColumn();

            $candidates = [];
            if ($itemPriceCol) {
                $candidates[] = 'order_items.' . $itemPriceCol;
            }
            if ($menuPriceCol) {
                $candidates[] = 'menu_items.' . $menuPriceCol;
            }

            if ($subtotalCol) {
                $revExpr = 'SUM(order_items.' . $subtotalCol . ')';
            } elseif (!empty($candidates)) {
                $unitExpr = count($candidates) === 1
                    ? $candidates[0]
                    : 'COALESCE(' . implode(', ', $candidates) . ')';
                $revExpr = 'SUM(' . $qtyExpr . ' * ' . $unitExpr . ')';
            } else {
                $revExpr = '0';
            }

            $hasCogs = Schema::hasColumn('order_items', 'cogs_total') && Schema::hasColumn('order_items', 'gross_profit');
            $cogsSelect = $hasCogs
                ? ', SUM(COALESCE(order_items.cogs_total, 0)) as total_cogs, SUM(COALESCE(order_items.gross_profit, 0)) as total_profit'
                : ', 0 as total_cogs, 0 as total_profit';

            $selectRaw = 'SUM(' . $qtyExpr . ') as total_qty, ' . $revExpr . ' as total_revenue' . $cogsSelect;

            $topQuery = DB::table('order_items')
                ->join('menu_items', 'order_items.menu_item_id', '=', 'menu_items.id');

            if (Schema::hasColumn('order_items', 'created_at')) {
                $topQuery->whereBetween('order_items.created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
            }

            if (Schema::hasColumn('order_items', 'order_id') && Schema::hasTable('orders')) {
                $topQuery->join('orders', 'order_items.order_id', '=', 'orders.id');
                $this->applyValidOrderScope($topQuery, 'orders.status');
                if ($hasBranchOnOrders) {
                    $topQuery->where('orders.branch_id', $branchId);
                }
                if (!Schema::hasColumn('order_items', 'created_at') && Schema::hasColumn('orders', 'created_at')) {
                    $topQuery->whereBetween('orders.created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
                }
            } elseif (Schema::hasColumn('order_items', 'branch_id')) {
                $topQuery->where('order_items.branch_id', $branchId);
            }

            $topMonAn = $topQuery
                ->select(
                    'menu_items.id',
                    'menu_items.name',
                    DB::raw($selectRaw)
                )
                ->groupBy('menu_items.id', 'menu_items.name')
                ->orderByDesc('total_qty')
                ->limit(5)
                ->get()
                ->map(function ($item) {
                    return (object) [
                        'dish' => (object) ['name' => $item->name],
                        'total_qty' => (int) $item->total_qty,
                        'total_revenue' => (float) ($item->total_revenue ?? 0),
                        'total_cogs' => (float) ($item->total_cogs ?? 0),
                        'total_profit' => (float) ($item->total_profit ?? 0),
                    ];
                });
        }

        $ingredients = collect();
        $alertSummary = [];
        if (
            Schema::hasTable(ConstantHelper::TABLE_INGREDIENTS)
            && Schema::hasTable(ConstantHelper::TABLE_STOCK_LEVELS)
            && Schema::hasTable(ConstantHelper::TABLE_STOCK_BATCHES)
            && Schema::hasTable(ConstantHelper::TABLE_WAREHOUSES)
        ) {
            $alertService = app(\App\Services\Inventory\StockAlertService::class);
            $stockPaginator = $alertService->getBranchStockOverview((int) $branchId, [
                'search' => $request->query('search'),
                'type' => $request->query('type'),
                'status_filter' => $request->query('status_filter'),
            ], 100);

            $alertSummary = $alertService->getAlertSummary((int) $branchId);

            $todayStr = Carbon::today()->toDateString();
            $threeDaysStr = Carbon::today()->addDays(3)->toDateString();

            $ingredients = collect($stockPaginator->items())->map(function ($item) use ($todayStr, $threeDaysStr) {
                $currentQty = (float) $item->current_quantity;
                $minStock = (float) $item->min_stock;
                $expiry = $item->earliest_expiry;

                if ($currentQty <= 0) {
                    $status = 'Hết hàng';
                    $statusClass = 'danger';
                } elseif ($expiry !== null && $expiry < $todayStr) {
                    $status = 'Đã hết hạn';
                    $statusClass = 'danger';
                } elseif ($expiry !== null && $expiry <= $threeDaysStr) {
                    $status = 'Sắp hết hạn';
                    $statusClass = 'warning';
                } elseif ($currentQty <= $minStock) {
                    $status = 'Sắp hết';
                    $statusClass = 'warning';
                } else {
                    $status = 'Ổn định';
                    $statusClass = 'success';
                }

                return (object) [
                    'id' => $item->ingredient_id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'ingredient_type' => $item->ingredient_type,
                    'unit' => $item->base_uom,
                    'stock_quantity' => $currentQty,
                    'min_stock' => $minStock,
                    'avg_cost' => (float) $item->avg_cost,
                    'total_value' => (float) $item->total_value,
                    'expiry_date' => $expiry,
                    'active_batches_count' => (int) $item->active_batches_count,
                    'quality_status' => $status,
                    'status_class' => $statusClass,
                ];
            });
        }

        return view('admin.reports', compact(
            'branches',
            'branchId',
            'fromDate',
            'toDate',
            'tongDoanhThuKy',
            'tongSoTo',
            'tongGiaVonKy',
            'tongLoiNhuanKy',
            'foodCostPercentage',
            'marginPercentage',
            'topMonAn',
            'ingredients',
            'alertSummary'
        ));
    }

    public function exportExcel(Request $request)
    {
        $branchId = $this->resolveBranchId($request, $this->currentUser($request));
        abort_if($branchId === false, 422, 'Vui lòng chọn chi nhánh trước khi xuất báo cáo.');

        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $fileName = 'bao-cao-kinh-doanh-' . date('Y-m-d') . '.csv';

        $headers = [
            'Content-type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=$fileName",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($branchId, $fromDate, $toDate) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, ['ID Đơn Hàng', 'Chi Nhánh ID', 'Tổng Tiền (VNĐ)', 'Ngày Tạo']);

            if (Schema::hasTable('orders')) {
                $amountCol = $this->resolveOrderAmountColumn() ?? 'total_amount';
                $query = DB::table('orders');

                if ($branchId && Schema::hasColumn('orders', 'branch_id')) {
                    $query->where('branch_id', $branchId);
                }
                if ($fromDate && $toDate) {
                    $query->whereBetween('created_at', [$fromDate . ' 00:00:00', $toDate . ' 23:59:59']);
                }
                $this->applyValidOrderScope($query, 'status');

                $orders = $query
                    ->select(
                        'id',
                        Schema::hasColumn('orders', 'branch_id') ? 'branch_id' : DB::raw('1 as branch_id'),
                        DB::raw($amountCol . ' as total_amount'),
                        'created_at'
                    )
                    ->orderByDesc('created_at')
                    ->get();

                foreach ($orders as $order) {
                    fputcsv($file, [
                        $order->id,
                        $order->branch_id ?? 1,
                        $order->total_amount,
                        $order->created_at,
                    ]);
                }
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function getPaymentMethodStats(Request $request)
    {
        $branchId = $this->resolveBranchId($request, $this->currentUser($request));
        abort_if($branchId === false, 422, 'Vui lòng chọn chi nhánh trước khi xem thống kê.');

        $cashTotal = 0;
        $transferTotal = 0;

        if (Schema::hasTable('payments')) {
            // Chỉ tính tiền đã thu thành công (bỏ QR lỗi / đang chờ).
            $query = DB::table('payments')->where('status', 'success');
            if ($branchId && Schema::hasColumn('payments', 'branch_id')) {
                $query->where('branch_id', $branchId);
            }
            $cashTotal = (float) ((clone $query)->where('method', 'cash')->sum('amount') ?? 0);
            $transferTotal = (float) ((clone $query)->whereIn('method', ['transfer', 'qr', 'banking'])->sum('amount') ?? 0);
        } elseif (Schema::hasTable('orders') && Schema::hasColumn('orders', 'payment_method')) {
            $amountCol = $this->resolveOrderAmountColumn() ?? 'total_amount';
            $query = DB::table('orders');
            if ($branchId && Schema::hasColumn('orders', 'branch_id')) {
                $query->where('branch_id', $branchId);
            }
            $this->applyValidOrderScope($query, 'status');
            $cashTotal = (float) ((clone $query)->where('payment_method', 'cash')->sum($amountCol) ?? 0);
            $transferTotal = (float) ((clone $query)->whereIn('payment_method', ['transfer', 'qr', 'banking'])->sum($amountCol) ?? 0);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'cash' => $cashTotal,
                'transfer' => $transferTotal,
            ],
        ]);
    }

    public function getFoodStorageReport(Request $request)
    {
        $branchId = $this->resolveBranchId($request, $this->currentUser($request));
        abort_if($branchId === false, 422, 'Vui lòng chọn chi nhánh trước khi xem báo cáo.');

        $ingredients = collect();

        if (
            Schema::hasTable(ConstantHelper::TABLE_INGREDIENTS)
            && Schema::hasTable(ConstantHelper::TABLE_STOCK_LEVELS)
            && Schema::hasTable(ConstantHelper::TABLE_STOCK_BATCHES)
            && Schema::hasTable(ConstantHelper::TABLE_WAREHOUSES)
        ) {
            $alertService = app(\App\Services\Inventory\StockAlertService::class);
            $stockPaginator = $alertService->getBranchStockOverview($branchId, [], 100);

            $todayStr = Carbon::today()->toDateString();
            $threeDaysStr = Carbon::today()->addDays(3)->toDateString();

            $ingredients = collect($stockPaginator->items())->map(function ($item) use ($todayStr, $threeDaysStr) {
                $currentQty = (float) $item->current_quantity;
                $minStock = (float) $item->min_stock;
                $expiry = $item->earliest_expiry;

                if ($currentQty <= 0) {
                    $status = 'Hết hàng';
                } elseif ($expiry !== null && $expiry < $todayStr) {
                    $status = 'Đã hết hạn';
                } elseif ($expiry !== null && $expiry <= $threeDaysStr) {
                    $status = 'Sắp hết hạn';
                } elseif ($currentQty <= $minStock) {
                    $status = 'Sắp hết';
                } else {
                    $status = 'Ổn định';
                }

                return [
                    'id' => $item->ingredient_id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'stock_quantity' => $currentQty,
                    'unit' => $item->base_uom,
                    'min_stock' => $minStock,
                    'expiry_date' => $expiry,
                    'quality_status' => $status,
                ];
            });
        }

        return response()->json([
            'status' => 'success',
            'data' => $ingredients,
        ]);
    }

    private function currentUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function resolveBranchId(Request $request, User $user): int|false
    {
        $permissions = [ConstantHelper::PERM_DASHBOARD_VIEW];
        $branchIds = $this->branchAccess->accessibleBranchIds($user, $permissions);

        if (is_array($branchIds) && $branchIds === []) {
            abort(403, 'Bạn chưa được cấp quyền xem chi nhánh nào.');
        }

        if ($request->filled('branch_id')) {
            $branchId = $request->integer('branch_id');
            $this->branchAccess->authorizeBranch($user, $branchId, $permissions);
            $request->session()->put('branch_id', $branchId);

            return $branchId;
        }

        $sessionBranchId = $request->session()->get('branch_id');
        if (is_numeric($sessionBranchId)) {
            $sessionBranchId = (int) $sessionBranchId;
            if ($this->branchAccess->canAccessBranch($user, $sessionBranchId, $permissions)) {
                return $sessionBranchId;
            }

            $request->session()->forget('branch_id');
        }

        if (is_array($branchIds) && count($branchIds) > 1) {
            return false;
        }

        $branch = $this->selectableBranches($user)->first();
        abort_if($branch === null, 403, 'Hiện không có chi nhánh đang hoạt động để truy cập.');

        $branchId = (int) $branch->getKey();
        $request->session()->put('branch_id', $branchId);

        return $branchId;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Branch>
     */
    private function selectableBranches(User $user): \Illuminate\Database\Eloquent\Collection
    {
        $branchIds = $this->branchAccess->accessibleBranchIds(
            $user,
            [ConstantHelper::PERM_DASHBOARD_VIEW]
        );

        return Branch::query()
            ->where('status', BranchStatus::ACTIVE)
            ->when(is_array($branchIds), fn ($query) => $query->whereIn('id', $branchIds))
            ->orderBy('name')
            ->get();
    }
}
