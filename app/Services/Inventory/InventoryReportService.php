<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tổng hợp dữ liệu cho bộ báo cáo kho (R1–R11).
 *
 * Mỗi báo cáo trả về cùng một cấu trúc để view dùng chung:
 *  - kpis:    [label, value, sub, tone]
 *  - charts:  [id, type, title, labels, datasets[label,data,color?], opts]
 *  - columns: [key, label, type(text|num|money|pct|badge|date), dec?]
 *  - rows:    mảng assoc (badge dùng thêm khóa "{key}_tone")
 *  - actions: danh sách đề xuất hành động
 */
class InventoryReportService
{
    /** Tồn an toàn: số ngày tiêu thụ cần giữ thêm. */
    public const SAFETY_DAYS = 2;

    /** Thời gian giao hàng giả định (ngày) khi chưa có dữ liệu thực tế. */
    public const LEAD_TIME_DAYS = 2;

    /** Số ngày muốn phủ tồn khi đề xuất đặt hàng. */
    public const COVER_DAYS = 7;

    /** Ngưỡng cảnh báo lệch định mức (%). */
    public const VARIANCE_WARN = 5.0;

    public const VARIANCE_BAD = 10.0;

    /** @return array<string, array<string, mixed>> */
    public static function catalog(): array
    {
        return [
            'overview' => ['code' => 'R1', 'core' => true, 'short' => 'Tổng quan', 'group' => 'Báo cáo chính', 'title' => 'Tổng quan kho (điều hành)', 'question' => 'Kho đang khỏe hay yếu, cần xử lý gì trước?', 'depts' => ['Giám đốc', 'Quản lý chi nhánh'], 'freq' => 'Hằng ngày / Tuần', 'method' => 'overview'],
            'stock' => ['code' => 'R2', 'core' => true, 'short' => 'Tồn kho', 'group' => 'Báo cáo chính', 'title' => 'Tồn kho & ngưỡng', 'question' => 'Nguyên liệu nào sắp hết, đủ dùng bao lâu?', 'depts' => ['Thủ kho', 'Quản lý chi nhánh', 'Mua hàng'], 'freq' => 'Hằng ngày', 'method' => 'stock'],
            'expiry' => ['code' => 'R3', 'core' => true, 'short' => 'Hạn dùng', 'group' => 'Báo cáo chính', 'title' => 'Hạn sử dụng & lô hàng', 'question' => 'Lô nào sắp/đã hết hạn, cần xuất trước (FEFO)?', 'depts' => ['Thủ kho', 'Bếp'], 'freq' => 'Hằng ngày', 'method' => 'expiry'],
            'ledger' => ['code' => 'R4', 'core' => true, 'short' => 'Nhập–xuất–tồn', 'group' => 'Báo cáo chính', 'title' => 'Nhập – Xuất – Tồn', 'question' => 'Tồn đầu, nhập, xuất, hao hụt và tồn cuối kỳ có khớp không?', 'depts' => ['Thủ kho', 'Kế toán'], 'freq' => 'Tuần / Tháng', 'method' => 'ledger'],
            'cogs' => ['code' => 'R6', 'core' => true, 'short' => 'Giá vốn & lãi gộp', 'group' => 'Báo cáo chính', 'title' => 'Giá vốn & lợi nhuận gộp', 'question' => 'Food cost bao nhiêu, món nào lãi/lỗ?', 'depts' => ['Giám đốc', 'Kế toán', 'Bếp'], 'freq' => 'Tuần / Tháng', 'method' => 'cogs'],
            'reorder' => ['code' => 'R5', 'core' => false, 'short' => 'Cần đặt hàng', 'group' => 'Mua hàng', 'title' => 'Đề xuất đặt hàng', 'question' => 'Cần đặt gì, bao nhiêu, từ ai?', 'depts' => ['Mua hàng', 'Thủ kho'], 'freq' => 'Hằng ngày', 'method' => 'reorder'],
            'waste' => ['code' => 'R7', 'core' => false, 'short' => 'Hao hụt', 'group' => 'Kiểm soát', 'title' => 'Hao hụt & hủy hàng', 'question' => 'Mất bao nhiêu tiền vì hao hụt, nguyên nhân chính?', 'depts' => ['Bếp', 'Quản lý chi nhánh', 'Giám đốc'], 'freq' => 'Hằng ngày / Tuần', 'method' => 'waste'],
            'stocktake' => ['code' => 'R8', 'core' => false, 'short' => 'Kiểm kê', 'group' => 'Kiểm soát', 'title' => 'Kiểm kê & chênh lệch', 'question' => 'Sổ sách có khớp thực tế? Độ chính xác tồn kho?', 'depts' => ['Thủ kho', 'Kế toán'], 'freq' => 'Hằng tháng', 'method' => 'stocktake'],
            'purchase-orders' => ['code' => 'R10', 'core' => false, 'short' => 'Đơn nhập', 'group' => 'Mua hàng', 'title' => 'Theo dõi đơn nhập hàng', 'question' => 'Đơn nào đang chờ, quá hạn, giá trị bao nhiêu?', 'depts' => ['Mua hàng', 'Kế toán'], 'freq' => 'Hằng ngày', 'method' => 'purchaseOrders'],
            'variance' => ['code' => 'R11', 'core' => false, 'short' => 'Lệch định mức', 'group' => 'Kiểm soát', 'title' => 'So sánh xuất kho & công thức', 'question' => 'Bếp dùng nhiều/ít hơn công thức bao nhiêu?', 'depts' => ['Bếp', 'Quản lý chi nhánh'], 'freq' => 'Hằng tuần', 'method' => 'variance'],
        ];
    }

    /**
     * @param  array{branch_id?:int|null,warehouse_id?:int|null,from?:string|null,to?:string|null}  $filters
     * @return array<string, mixed>
     */
    public function build(string $key, array $filters): array
    {
        $catalog = self::catalog();
        abort_unless(isset($catalog[$key]), 404);

        $ctx = $this->context($filters);
        $method = $catalog[$key]['method'];
        $data = $this->{$method}($ctx);

        return array_merge([
            'key' => $key,
            'meta' => $catalog[$key],
            'filters' => [
                'branch_id' => $ctx['branch_id'],
                'warehouse_id' => $ctx['warehouse_id'],
                'from' => $ctx['from']->toDateString(),
                'to' => $ctx['to']->toDateString(),
            ],
            'generated_at' => now()->format('d/m/Y H:i'),
            'kpis' => [], 'charts' => [], 'columns' => [], 'rows' => [], 'actions' => [], 'note' => null,
        ], $data);
    }

    // ------------------------------------------------------------------
    // Context & helpers
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function context(array $f): array
    {
        $to = ! empty($f['to']) ? Carbon::parse($f['to'])->endOfDay() : now()->endOfDay();
        $from = ! empty($f['from']) ? Carbon::parse($f['from'])->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $branchId = ! empty($f['branch_id']) ? (int) $f['branch_id'] : null;
        $warehouseId = ! empty($f['warehouse_id']) ? (int) $f['warehouse_id'] : null;

        $q = DB::table('warehouses')->where('is_active', true);
        if ($branchId) {
            $q->where('branch_id', $branchId);
        }
        if ($warehouseId) {
            $q->where('id', $warehouseId);
        }

        return [
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'wh' => $q->pluck('id')->map(fn ($v) => (int) $v)->all(),
            'from' => $from,
            'to' => $to,
        ];
    }

    private function money(float|int|string|null $v): string
    {
        return number_format((float) round((float) $v), 0, ',', '.').' ₫';
    }

    private function num(float|int|string|null $v, int $dec = 1): string
    {
        return number_format((float) $v, $dec, ',', '.');
    }

    private function pct(float|int|string|null $v, int $dec = 1): string
    {
        return number_format((float) $v, $dec, ',', '.').'%';
    }

    private function kpi(string $label, string $value, string $sub = '', string $tone = 'info'): array
    {
        return compact('label', 'value', 'sub', 'tone');
    }

    private function chart(string $id, string $type, string $title, array $labels, array $datasets, array $opts = []): array
    {
        return compact('id', 'type', 'title', 'labels', 'datasets', 'opts');
    }

    /** Lượng xuất ròng bình quân/ngày (xuất bán - trả hàng bán + hao hụt) theo [kho-nguyên liệu]. */
    private function dailyOutMap(array $wh, int $days): Collection
    {
        if (! $wh) {
            return collect();
        }

        return DB::table('stock_movements')
            ->whereIn('warehouse_id', $wh)
            ->whereIn('movement_type', ['sale_out', 'sale_return', 'waste'])
            ->where('created_at', '>=', now()->subDays($days)->startOfDay())
            ->selectRaw("warehouse_id, ingredient_id, GREATEST(0, SUM(CASE WHEN movement_type = 'sale_return' THEN -ABS(quantity) ELSE ABS(quantity) END)) / ? as avg_out", [$days])
            ->groupBy('warehouse_id', 'ingredient_id')
            ->get()
            ->keyBy(fn ($r) => $r->warehouse_id.'-'.$r->ingredient_id);
    }

    private function stockRows(array $ctx): Collection
    {
        if (! $ctx['wh']) {
            return collect();
        }

        $out = $this->dailyOutMap($ctx['wh'], 7);

        return DB::table('stock_levels as sl')
            ->join('ingredients as i', 'i.id', '=', 'sl.ingredient_id')
            ->join('warehouses as w', 'w.id', '=', 'sl.warehouse_id')
            ->whereNull('i.deleted_at')
            ->whereIn('sl.warehouse_id', $ctx['wh'])
            ->select('sl.warehouse_id', 'sl.ingredient_id', 'sl.quantity', 'sl.avg_cost', 'i.name', 'i.sku', 'i.base_uom', 'i.min_stock', 'i.ingredient_type', 'w.name as wh_name')
            ->get()
            ->map(function ($r) use ($out) {
                $qty = (float) $r->quantity;
                $min = (float) $r->min_stock;
                $avgOut = (float) ($out->get($r->warehouse_id.'-'.$r->ingredient_id)->avg_out ?? 0);
                [$status, $tone] = match (true) {
                    $qty <= 0 => ['Hết hàng', 'bad'],
                    $min > 0 && $qty < $min => ['Dưới tối thiểu', 'bad'],
                    $min > 0 && $qty < $min * 1.25 => ['Sắp chạm ngưỡng', 'warn'],
                    default => ['Bình thường', 'ok'],
                };
                $r->value = $qty * (float) $r->avg_cost;
                $r->avg_out = $avgOut;
                $r->days_left = $avgOut > 0 ? $qty / $avgOut : null;
                $r->status = $status;
                $r->tone = $tone;

                return $r;
            });
    }

    private function batchRows(array $ctx): Collection
    {
        if (! $ctx['wh']) {
            return collect();
        }
        $today = now()->startOfDay();

        return DB::table('stock_batches as b')
            ->join('ingredients as i', 'i.id', '=', 'b.ingredient_id')
            ->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'b.supplier_id')
            ->whereIn('b.warehouse_id', $ctx['wh'])
            ->where('b.status', 'active')
            ->where('b.current_quantity', '>', 0)
            ->select('b.*', 'i.name as ing_name', 'i.base_uom', 'w.name as wh_name', 's.name as supplier_name')
            ->orderBy('b.expiry_date')
            ->get()
            ->map(function ($b) use ($today) {
                $days = (int) $today->diffInDays(Carbon::parse($b->expiry_date)->startOfDay(), false);
                $b->days = $days;
                $b->value = (float) $b->current_quantity * (float) $b->unit_cost;
                [$b->bucket, $b->tone, $b->action] = match (true) {
                    $days < 0 => ['Đã hết hạn', 'bad', 'Tiêu hủy & ghi nhận hao hụt'],
                    $days <= 3 => ['≤ 3 ngày', 'bad', 'Ưu tiên xuất / chế biến ngay'],
                    $days <= 7 => ['≤ 7 ngày', 'warn', 'Đưa lên đầu quy trình FEFO, cân nhắc khuyến mãi'],
                    default => ['> 7 ngày', 'ok', 'Theo dõi'],
                };

                return $b;
            });
    }

    // ------------------------------------------------------------------
    // R1 – Tổng quan
    // ------------------------------------------------------------------

    private function overview(array $ctx): array
    {
        $stock = $this->stockRows($ctx);
        $batches = $this->batchRows($ctx);
        $totalValue = $stock->sum('value');
        $below = $stock->whereIn('tone', ['bad'])->count();
        $items = max($stock->count(), 1);
        $expRisk = $batches->where('days', '<=', 3)->sum('value');

        $moves = $this->movementSummary($ctx['wh'], $ctx['from'], $ctx['to']);
        $netSaleOut = max(0.0, $moves['sale_out'] - $moves['sale_return']);
        $wasteBase = $netSaleOut + $moves['waste'];
        $wastePct = $wasteBase > 0 ? $moves['waste'] / $wasteBase * 100 : 0;

        $openPo = DB::table('purchase_orders as p')
            ->join('purchase_order_items as pi', 'pi.purchase_order_id', '=', 'p.id')
            ->whereIn('p.warehouse_id', $ctx['wh'] ?: [0])
            ->whereIn('p.status', ['pending_approval', 'approved'])
            ->selectRaw('COUNT(DISTINCT p.id) as c, COALESCE(SUM(pi.quantity * pi.unit_price),0) as v')
            ->first();

        // Giá trị theo kho
        $byWh = $stock->groupBy('wh_name')->map(fn ($g) => round($g->sum('value')));

        // Giá trị nhập & xuất thực tế theo ngày trong kỳ đang lọc
        $dailyFlow = $this->dailyInOutTrend($ctx['wh'], $ctx['from'], $ctx['to']);

        // Cơ cấu theo loại nguyên liệu
        $byType = $stock->groupBy('ingredient_type')->map(fn ($g) => round($g->sum('value')));

        $buckets = ['Đã hết hạn' => 0, '≤ 3 ngày' => 0, '≤ 7 ngày' => 0, '> 7 ngày' => 0];
        foreach ($batches as $b) {
            $buckets[$b->bucket] += $b->value;
        }

        // Cảnh báo ưu tiên
        $rows = [];
        foreach ($stock->whereIn('tone', ['bad'])->sortByDesc('value')->take(8) as $s) {
            $rows[] = ['type' => 'Tồn kho', 'item' => $s->name, 'where' => $s->wh_name, 'detail' => $this->num((float) $s->quantity, 2).' '.$s->base_uom.' / tối thiểu '.$this->num((float) $s->min_stock, 2), 'level' => $s->status, 'level_tone' => 'bad'];
        }
        foreach ($batches->where('days', '<=', 3)->take(10) as $b) {
            $rows[] = ['type' => 'Hạn dùng', 'item' => $b->ing_name.' ('.$b->batch_code.')', 'where' => $b->wh_name, 'detail' => $b->days < 0 ? 'Quá hạn '.abs($b->days).' ngày' : 'Còn '.$b->days.' ngày', 'level' => $b->bucket, 'level_tone' => 'bad'];
        }

        return [
            'kpis' => [
                $this->kpi('Tổng giá trị tồn', $this->money($totalValue), $stock->count().' mã hàng', 'info'),
                $this->kpi('Dưới mức tối thiểu', $this->num($below, 0).' mã', $this->pct($below / $items * 100).' tổng mã', $below === 0 ? 'ok' : ($below / $items > .15 ? 'bad' : 'warn')),
                $this->kpi('Giá trị sắp / đã hết hạn (≤3 ngày)', $this->money($expRisk), $batches->where('days', '<=', 3)->count().' lô', $expRisk > 0 ? 'bad' : 'ok'),
                $this->kpi('Tỷ lệ hao hụt kỳ này', $this->pct($wastePct), 'Giá trị: '.$this->money($moves['waste']), $wastePct > 5 ? 'bad' : ($wastePct > 2 ? 'warn' : 'ok')),
                $this->kpi('Đơn nhập đang mở', $this->num((float) ($openPo->c ?? 0), 0).' đơn', $this->money($openPo->v ?? 0), 'info'),
            ],
            'charts' => [
                $this->chart('inout', 'bar', 'Giá trị nhập & xuất thực tế theo ngày', $dailyFlow['labels'], [
                    ['label' => 'Nhập kho (mua + trả hàng)', 'data' => $dailyFlow['in'], 'color' => 'emerald'],
                    ['label' => 'Xuất kho (bán + hao hụt)', 'data' => $dailyFlow['out'], 'color' => 'rose'],
                ], ['unit' => 'vnd', 'span' => 2]),
                $this->chart('type', 'doughnut', 'Cơ cấu giá trị tồn theo loại', $byType->keys()->all(), [['label' => 'Giá trị', 'data' => $byType->values()->all()]], ['unit' => 'vnd', 'third' => true]),
                $this->chart('wh', 'bar', 'Giá trị tồn theo kho', $byWh->keys()->all(), [['label' => 'Giá trị', 'data' => $byWh->values()->all(), 'color' => 'emerald']], ['unit' => 'vnd', 'third' => true]),
                $this->chart('exp', 'bar', 'Giá trị tồn theo nhóm hạn dùng', array_keys($buckets), [['label' => 'Giá trị', 'data' => array_map('round', array_values($buckets)), 'color' => ['rose', 'orange', 'amber', 'emerald']]], ['unit' => 'vnd', 'third' => true]),
            ],
            'columns' => [
                ['key' => 'type', 'label' => 'Loại cảnh báo', 'type' => 'text'],
                ['key' => 'item', 'label' => 'Đối tượng', 'type' => 'text'],
                ['key' => 'where', 'label' => 'Kho', 'type' => 'text'],
                ['key' => 'detail', 'label' => 'Chi tiết', 'type' => 'text'],
                ['key' => 'level', 'label' => 'Mức độ', 'type' => 'badge'],
            ],
            'rows' => $rows,
            'table_title' => 'Top cảnh báo cần xử lý ngay',
            'actions' => array_values(array_filter([
                $below > 0 ? "Có {$below} mã dưới mức tối thiểu → mở báo cáo Đề xuất đặt hàng (R5)." : null,
                $expRisk > 0 ? 'Có lô sắp/đã hết hạn → xử lý theo FEFO ở báo cáo Hạn sử dụng (R3).' : null,
                $wastePct > 2 ? 'Hao hụt vượt 2% → xem nguyên nhân ở báo cáo Hao hụt (R7).' : null,
            ])),
        ];
    }

    /** Tổng giá trị biến động theo loại trong khoảng. */
    private function movementSummary(array $wh, Carbon $from, Carbon $to): array
    {
        $res = ['sale_out' => 0.0, 'sale_return' => 0.0, 'waste' => 0.0, 'purchase_in' => 0.0, 'adjust' => 0.0];
        if (! $wh) {
            return $res;
        }
        $rows = $this->movementBase($wh)
            ->whereBetween('sm.created_at', [$from, $to])
            ->selectRaw('sm.movement_type as t, SUM(ABS(sm.quantity) * COALESCE(sm.unit_cost, sl.avg_cost, 0)) as v')
            ->groupBy('sm.movement_type')->get();
        foreach ($rows as $r) {
            $res[$r->t] = (float) $r->v;
        }

        return $res;
    }

    private function movementBase(array $wh)
    {
        return DB::table('stock_movements as sm')
            ->leftJoin('stock_levels as sl', fn ($j) => $j->on('sl.warehouse_id', '=', 'sm.warehouse_id')->on('sl.ingredient_id', '=', 'sm.ingredient_id'))
            ->whereIn('sm.warehouse_id', $wh);
    }

    /** @return array{labels: array<int, string>, in: array<int, float>, out: array<int, float>} */
    private function dailyInOutTrend(array $wh, Carbon $from, Carbon $to): array
    {
        if (! $wh) {
            return ['labels' => [], 'in' => [], 'out' => []];
        }

        $rows = $this->movementBase($wh)
            ->whereBetween('sm.created_at', [$from, $to])
            ->selectRaw("DATE(sm.created_at) as d,
                SUM(CASE WHEN sm.movement_type IN ('purchase_in', 'sale_return') THEN ABS(sm.quantity) * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as in_v,
                SUM(CASE WHEN sm.movement_type IN ('sale_out', 'waste') THEN ABS(sm.quantity) * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as out_v")
            ->groupBy('d')
            ->orderBy('d')
            ->get();

        return [
            'labels' => $rows->map(fn ($r) => Carbon::parse($r->d)->format('d/m'))->all(),
            'in' => $rows->map(fn ($r) => round((float) $r->in_v))->all(),
            'out' => $rows->map(fn ($r) => round((float) $r->out_v))->all(),
        ];
    }

    // ------------------------------------------------------------------
    // R2 – Tồn kho
    // ------------------------------------------------------------------

    private function stock(array $ctx): array
    {
        $rows = $this->stockRows($ctx);
        $total = $rows->sum('value');
        $bad = $rows->where('tone', 'bad')->count();
        $warn = $rows->where('tone', 'warn')->count();
        $out = $rows->where('status', 'Hết hàng')->count();
        $count = max($rows->count(), 1);

        $sorted = $rows->sortByDesc('value')->values();
        $top = $sorted->take(10);
        $lowest = $rows->filter(fn ($r) => $r->min_stock > 0)->sortBy(fn ($r) => $r->quantity / $r->min_stock)->take(10);
        $byStatus = $rows->groupBy('status')->map->count();

        return [
            'kpis' => [
                $this->kpi('Tổng giá trị tồn', $this->money($total), $rows->count().' dòng tồn', 'info'),
                $this->kpi('Dưới tối thiểu / hết', $bad.' mã', $out.' mã đã hết hàng', $bad ? 'bad' : 'ok'),
                $this->kpi('Sắp chạm ngưỡng', $warn.' mã', 'Trong vòng 25% trên mức tối thiểu', $warn ? 'warn' : 'ok'),
                $this->kpi('Tỷ lệ mã bình thường', $this->pct(($count - $bad - $warn) / $count * 100), 'Mục tiêu ≥ 90%', ($count - $bad - $warn) / $count >= .9 ? 'ok' : 'warn'),
            ],
            'charts' => [
                $this->chart('top', 'bar', 'Top 10 nguyên liệu giá trị tồn cao nhất', $top->pluck('name')->all(), [['label' => 'Giá trị tồn', 'data' => $top->pluck('value')->map(fn ($v) => round($v))->all(), 'color' => 'indigo']], ['unit' => 'vnd', 'horizontal' => true]),
                $this->chart('status', 'doughnut', 'Trạng thái tồn kho', $byStatus->keys()->all(), [['label' => 'Số mã', 'data' => $byStatus->values()->all(), 'color' => $byStatus->keys()->map(fn ($k) => match ($k) { 'Bình thường' => 'emerald', 'Sắp chạm ngưỡng' => 'amber', default => 'rose' })->all()]], ['unit' => 'num']),
                $this->chart('cover', 'bar', 'Tồn / Tối thiểu — 10 mã thấp nhất', $lowest->pluck('name')->all(), [['label' => 'Tồn', 'data' => $lowest->pluck('quantity')->map(fn ($v) => round((float) $v, 2))->all(), 'color' => 'sky'], ['label' => 'Tối thiểu', 'data' => $lowest->pluck('min_stock')->map(fn ($v) => round((float) $v, 2))->all(), 'color' => 'rose']], ['unit' => 'num', 'span' => 2]),
            ],
            'columns' => [
                ['key' => 'wh', 'label' => 'Kho', 'type' => 'text'],
                ['key' => 'sku', 'label' => 'Mã', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Nguyên liệu', 'type' => 'text'],
                ['key' => 'uom', 'label' => 'ĐVT', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'Tồn hiện tại', 'type' => 'num', 'dec' => 2],
                ['key' => 'min', 'label' => 'Tối thiểu', 'type' => 'num', 'dec' => 2],
                ['key' => 'avg_cost', 'label' => 'Giá vốn BQ', 'type' => 'money'],
                ['key' => 'value', 'label' => 'Giá trị tồn', 'type' => 'money'],
                ['key' => 'days_left', 'label' => 'Đủ dùng (ngày)', 'type' => 'num', 'dec' => 1],
                ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'badge'],
            ],
            'rows' => $sorted->sortBy(fn ($r) => ['bad' => 0, 'warn' => 1, 'ok' => 2][$r->tone])->map(fn ($r) => [
                'wh' => $r->wh_name, 'sku' => $r->sku, 'name' => $r->name, 'uom' => $r->base_uom,
                'qty' => (float) $r->quantity, 'min' => (float) $r->min_stock, 'avg_cost' => (float) $r->avg_cost,
                'value' => $r->value, 'days_left' => $r->days_left,
                'status' => $r->status, 'status_tone' => $r->tone,
            ])->values()->all(),
            'table_title' => 'Chi tiết tồn kho (ưu tiên dòng cảnh báo)',
        ];
    }

    // ------------------------------------------------------------------
    // R3 – Hạn dùng
    // ------------------------------------------------------------------

    private function expiry(array $ctx): array
    {
        $b = $this->batchRows($ctx);
        $groups = ['Đã hết hạn' => 'rose', '≤ 3 ngày' => 'orange', '≤ 7 ngày' => 'amber', '> 7 ngày' => 'emerald'];
        $cnt = []; $val = [];
        foreach (array_keys($groups) as $g) {
            $cnt[] = $b->where('bucket', $g)->count();
            $val[] = round($b->where('bucket', $g)->sum('value'));
        }
        $next = [];
        for ($i = 0; $i < 14; $i++) {
            $d = now()->addDays($i)->startOfDay();
            $next[$d->format('d/m')] = $b->filter(fn ($x) => Carbon::parse($x->expiry_date)->isSameDay($d))->sum('value');
        }
        $risk = $b->where('days', '<=', 3);

        return [
            'kpis' => [
                $this->kpi('Lô đã hết hạn', (string) $b->where('days', '<', 0)->count(), $this->money($b->where('days', '<', 0)->sum('value')), $b->where('days', '<', 0)->count() ? 'bad' : 'ok'),
                $this->kpi('Lô còn ≤ 3 ngày', (string) $b->whereBetween('days', [0, 3])->count(), $this->money($b->whereBetween('days', [0, 3])->sum('value')), $b->whereBetween('days', [0, 3])->count() ? 'bad' : 'ok'),
                $this->kpi('Lô còn ≤ 7 ngày', (string) $b->whereBetween('days', [4, 7])->count(), $this->money($b->whereBetween('days', [4, 7])->sum('value')), $b->whereBetween('days', [4, 7])->count() ? 'warn' : 'ok'),
                $this->kpi('Giá trị có nguy cơ mất', $this->money($risk->sum('value')), 'Đã hết hạn + ≤ 3 ngày', $risk->sum('value') > 0 ? 'bad' : 'ok'),
                $this->kpi('Tổng lô đang tồn', (string) $b->count(), $this->money($b->sum('value')), 'info'),
            ],
            'charts' => [
                $this->chart('bucket', 'bar', 'Giá trị theo nhóm hạn dùng', array_keys($groups), [['label' => 'Giá trị', 'data' => $val, 'color' => array_values($groups)]], ['unit' => 'vnd']),
                $this->chart('cnt', 'doughnut', 'Số lô theo nhóm hạn dùng', array_keys($groups), [['label' => 'Số lô', 'data' => $cnt, 'color' => array_values($groups)]], ['unit' => 'num']),
                $this->chart('cal', 'bar', 'Lịch hết hạn 14 ngày tới (giá trị)', array_keys($next), [['label' => 'Giá trị hết hạn', 'data' => array_map('round', array_values($next)), 'color' => 'orange']], ['unit' => 'vnd', 'span' => 2]),
            ],
            'columns' => [
                ['key' => 'code', 'label' => 'Mã lô', 'type' => 'text'],
                ['key' => 'wh', 'label' => 'Kho', 'type' => 'text'],
                ['key' => 'ing', 'label' => 'Nguyên liệu', 'type' => 'text'],
                ['key' => 'sup', 'label' => 'NCC', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'SL còn', 'type' => 'num', 'dec' => 2],
                ['key' => 'uom', 'label' => 'ĐVT', 'type' => 'text'],
                ['key' => 'exp', 'label' => 'Hạn dùng', 'type' => 'date'],
                ['key' => 'days', 'label' => 'Ngày còn lại', 'type' => 'num', 'dec' => 0],
                ['key' => 'value', 'label' => 'Giá trị', 'type' => 'money'],
                ['key' => 'bucket', 'label' => 'Nhóm', 'type' => 'badge'],
                ['key' => 'action', 'label' => 'Hành động đề xuất', 'type' => 'text'],
            ],
            'rows' => $b->map(fn ($x) => [
                'code' => $x->batch_code, 'wh' => $x->wh_name, 'ing' => $x->ing_name, 'sup' => $x->supplier_name ?? '—',
                'qty' => (float) $x->current_quantity, 'uom' => $x->base_uom, 'exp' => $x->expiry_date,
                'days' => $x->days, 'value' => $x->value, 'bucket' => $x->bucket, 'bucket_tone' => $x->tone, 'action' => $x->action,
            ])->values()->all(),
            'table_title' => 'Danh sách lô theo hạn dùng tăng dần (FEFO)',
            'actions' => array_values(array_filter([
                $b->where('days', '<', 0)->count() ? 'Lập phiếu điều chỉnh/hủy cho lô đã hết hạn để tồn sổ sách khớp thực tế.' : null,
                $risk->count() ? 'Báo Bếp ưu tiên dùng các lô ≤ 3 ngày trong thực đơn ngày.' : null,
            ])),
        ];
    }

    // ------------------------------------------------------------------
    // R4 – Nhập xuất tồn
    // ------------------------------------------------------------------

    private function ledger(array $ctx): array
    {
        if (! $ctx['wh']) {
            return ['note' => 'Không có kho phù hợp bộ lọc.'];
        }
        $from = $ctx['from']; $to = $ctx['to'];

        $rows = $this->movementBase($ctx['wh'])
            ->join('ingredients as i', 'i.id', '=', 'sm.ingredient_id')
            ->join('warehouses as w', 'w.id', '=', 'sm.warehouse_id')
            ->where('sm.created_at', '<=', $to)
            ->selectRaw("sm.warehouse_id, sm.ingredient_id, i.name, i.sku, i.base_uom, w.name as wh_name,
                SUM(CASE WHEN sm.created_at < ? THEN sm.quantity ELSE 0 END) as open_q,
                SUM(CASE WHEN sm.created_at < ? THEN sm.quantity * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as open_v,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'purchase_in' THEN sm.quantity ELSE 0 END) as in_q,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'purchase_in' THEN sm.quantity * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as in_v,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'sale_return' THEN sm.quantity ELSE 0 END) as ret_q,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'sale_return' THEN sm.quantity * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as ret_v,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'sale_out' THEN sm.quantity ELSE 0 END) as sale_q,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'sale_out' THEN sm.quantity * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as sale_v,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'waste' THEN sm.quantity ELSE 0 END) as waste_q,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'waste' THEN sm.quantity * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as waste_v,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'adjust' THEN sm.quantity ELSE 0 END) as adj_q,
                SUM(CASE WHEN sm.created_at >= ? AND sm.movement_type = 'adjust' THEN sm.quantity * COALESCE(sm.unit_cost, sl.avg_cost, 0) ELSE 0 END) as adj_v,
                SUM(sm.quantity) as close_q,
                SUM(sm.quantity * COALESCE(sm.unit_cost, sl.avg_cost, 0)) as close_v,
                MAX(sl.quantity) as current_q",
                [$from, $from, $from, $from, $from, $from, $from, $from, $from, $from, $from, $from])
            ->groupBy('sm.warehouse_id', 'sm.ingredient_id', 'i.name', 'i.sku', 'i.base_uom', 'w.name')
            ->orderBy('i.name')
            ->get();

        $t = fn (string $f) => (float) $rows->sum($f);
        $isToday = $to->gte(now()->startOfDay());
        $mismatch = $isToday ? $rows->filter(fn ($r) => abs((float) $r->close_q - (float) $r->current_q) > 0.0005)->count() : 0;

        $o = $t('open_v'); $in = $t('in_v'); $rt = $t('ret_v'); $sale = $t('sale_v'); $w = $t('waste_v'); $adj = $t('adj_v');
        // Waterfall: cột nổi [từ, đến]
        $steps = [['Tồn đầu', 0, $o]];
        $run = $o;
        foreach ([['Nhập mua', $in], ['Trả hàng bán', $rt], ['Xuất bán', $sale], ['Hao hụt', $w], ['Điều chỉnh', $adj]] as [$lbl, $v]) {
            $steps[] = [$lbl, $run, $run + $v];
            $run += $v;
        }
        $steps[] = ['Tồn cuối', 0, $run];
        $colors = ['indigo', 'emerald', 'emerald', 'rose', 'rose', 'amber', 'indigo'];
        $colors[3] = $sale >= 0 ? 'emerald' : 'rose';

        return [
            'kpis' => [
                $this->kpi('Tồn đầu kỳ', $this->money($o), 'Giá trị', 'info'),
                $this->kpi('Nhập trong kỳ', $this->money($in + $rt), 'Mua hàng + trả hàng bán', 'ok'),
                $this->kpi('Xuất trong kỳ', $this->money(abs($sale) + abs($w)), 'Bán '.$this->money(abs($sale)).' · Hao hụt '.$this->money(abs($w)), 'warn'),
                $this->kpi('Tồn cuối kỳ', $this->money($run), 'Điều chỉnh: '.$this->money($adj), 'info'),
                $this->kpi('Dòng lệch với tồn hệ thống', $isToday ? (string) $mismatch : 'n/a', $isToday ? 'Sổ biến động vs bảng tồn hiện tại' : 'Chỉ đối chiếu khi "Đến ngày" là hôm nay', $mismatch ? 'bad' : 'ok'),
            ],
            'charts' => [
                $this->chart('wf', 'bar', 'Cầu biến động giá trị kho (Waterfall)', array_column($steps, 0), [['label' => 'Giá trị', 'data' => array_map(fn ($s) => [round($s[1]), round($s[2])], $steps), 'color' => $colors]], ['unit' => 'vnd', 'span' => 2]),
            ],
            'columns' => [
                ['key' => 'wh', 'label' => 'Kho', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Nguyên liệu', 'type' => 'text'],
                ['key' => 'uom', 'label' => 'ĐVT', 'type' => 'text'],
                ['key' => 'open', 'label' => 'Tồn đầu', 'type' => 'num', 'dec' => 2],
                ['key' => 'in', 'label' => 'Nhập mua', 'type' => 'num', 'dec' => 2],
                ['key' => 'ret', 'label' => 'Trả hàng bán', 'type' => 'num', 'dec' => 2],
                ['key' => 'sale', 'label' => 'Xuất bán', 'type' => 'num', 'dec' => 2],
                ['key' => 'waste', 'label' => 'Hao hụt', 'type' => 'num', 'dec' => 2],
                ['key' => 'adj', 'label' => 'Điều chỉnh', 'type' => 'num', 'dec' => 2],
                ['key' => 'close', 'label' => 'Tồn cuối', 'type' => 'num', 'dec' => 2],
                ['key' => 'close_v', 'label' => 'Giá trị cuối', 'type' => 'money'],
                ['key' => 'check', 'label' => 'Đối chiếu', 'type' => 'badge'],
            ],
            'rows' => $rows->map(function ($r) use ($isToday) {
                $diff = (float) $r->close_q - (float) $r->current_q;
                $ok = ! $isToday || abs($diff) <= 0.0005;

                return [
                    'wh' => $r->wh_name, 'name' => $r->name, 'uom' => $r->base_uom,
                    'open' => (float) $r->open_q, 'in' => (float) $r->in_q, 'ret' => (float) $r->ret_q,
                    'sale' => abs((float) $r->sale_q), 'waste' => abs((float) $r->waste_q), 'adj' => (float) $r->adj_q,
                    'close' => (float) $r->close_q, 'close_v' => (float) $r->close_v,
                    'check' => $isToday ? ($ok ? 'Khớp' : 'Lệch '.$this->num($diff, 2)) : '—', 'check_tone' => $isToday ? ($ok ? 'ok' : 'bad') : 'info',
                ];
            })->all(),
            'table_title' => 'Sổ nhập – xuất – tồn theo nguyên liệu (số lượng)',
        ];
    }

    // ------------------------------------------------------------------
    // R5 – Đề xuất đặt hàng
    // ------------------------------------------------------------------

    private function reorder(array $ctx): array
    {
        if (! $ctx['wh']) {
            return ['note' => 'Không có kho phù hợp bộ lọc.'];
        }
        $out30 = $this->dailyOutMap($ctx['wh'], 30);
        $incoming = DB::table('purchase_orders as p')
            ->join('purchase_order_items as pi', 'pi.purchase_order_id', '=', 'p.id')
            ->whereIn('p.warehouse_id', $ctx['wh'])
            ->where('p.status', 'approved')
            ->selectRaw('p.warehouse_id, pi.ingredient_id, SUM(GREATEST(pi.quantity - pi.received_qty,0)) as q')
            ->groupBy('p.warehouse_id', 'pi.ingredient_id')->get()
            ->keyBy(fn ($r) => $r->warehouse_id.'-'.$r->ingredient_id);

        $last = DB::table('purchase_order_items as pi')
            ->join('purchase_orders as p', 'p.id', '=', 'pi.purchase_order_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->whereIn('p.status', ['approved', 'received'])
            ->orderByDesc('p.id')
            ->select('pi.ingredient_id', 'pi.unit_price', 's.name as supplier')
            ->get()->unique('ingredient_id')->keyBy('ingredient_id');

        $rows = $this->stockRows($ctx)->map(function ($r) use ($out30, $incoming, $last) {
            $key = $r->warehouse_id.'-'.$r->ingredient_id;
            $daily = (float) ($out30->get($key)->avg_out ?? 0);
            $in = (float) ($incoming->get($key)->q ?? 0);
            $need = $daily * (self::LEAD_TIME_DAYS + self::COVER_DAYS) + max((float) $r->min_stock, $daily * self::SAFETY_DAYS);
            $suggest = max(0, $need - (float) $r->quantity - $in);
            $price = (float) ($last->get($r->ingredient_id)->unit_price ?? $r->avg_cost);
            $r->daily = $daily; $r->incoming = $in; $r->suggest = ceil($suggest * 100) / 100;
            $r->price = $price; $r->supplier = $last->get($r->ingredient_id)->supplier ?? '—';
            $r->suggest_value = $r->suggest * $price;
            $r->rtone = $r->suggest <= 0 ? 'ok' : ($r->quantity <= 0 || $r->tone === 'bad' ? 'bad' : 'warn');
            $r->urgency = $r->suggest <= 0 ? 'Đủ hàng' : ($r->rtone === 'bad' ? 'Khẩn' : 'Nên đặt');

            return $r;
        })->filter(fn ($r) => $r->suggest > 0)->sortByDesc('suggest_value')->values();

        $top = $rows->take(10);

        return [
            'kpis' => [
                $this->kpi('Mã cần đặt', (string) $rows->count(), 'Khẩn: '.$rows->where('rtone', 'bad')->count(), $rows->where('rtone', 'bad')->count() ? 'bad' : 'info'),
                $this->kpi('Giá trị đề xuất', $this->money($rows->sum('suggest_value')), 'Theo giá nhập gần nhất', 'info'),
                $this->kpi('Hàng đang về', $this->num($rows->sum('incoming'), 1), 'Từ đơn đã duyệt chưa nhận', 'info'),
                $this->kpi('Nhà cung cấp liên quan', (string) $rows->pluck('supplier')->unique()->count(), '', 'info'),
            ],
            'charts' => [
                $this->chart('top', 'bar', 'Top 10 giá trị cần đặt', $top->pluck('name')->all(), [['label' => 'Giá trị đề xuất', 'data' => $top->pluck('suggest_value')->map(fn ($v) => round($v))->all(), 'color' => 'indigo']], ['unit' => 'vnd', 'horizontal' => true]),
                $this->chart('cmp', 'bar', 'Tồn hiện tại vs Tối thiểu vs Đề xuất (Top 10)', $top->pluck('name')->all(), [
                    ['label' => 'Tồn', 'data' => $top->pluck('quantity')->map(fn ($v) => round((float) $v, 2))->all(), 'color' => 'sky'],
                    ['label' => 'Tối thiểu', 'data' => $top->pluck('min_stock')->map(fn ($v) => round((float) $v, 2))->all(), 'color' => 'rose'],
                    ['label' => 'Đề xuất đặt', 'data' => $top->pluck('suggest')->map(fn ($v) => round((float) $v, 2))->all(), 'color' => 'emerald'],
                ], ['unit' => 'num']),
            ],
            'columns' => [
                ['key' => 'wh', 'label' => 'Kho', 'type' => 'text'],
                ['key' => 'name', 'label' => 'Nguyên liệu', 'type' => 'text'],
                ['key' => 'uom', 'label' => 'ĐVT', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'Tồn', 'type' => 'num', 'dec' => 2],
                ['key' => 'min', 'label' => 'Tối thiểu', 'type' => 'num', 'dec' => 2],
                ['key' => 'incoming', 'label' => 'Đang về', 'type' => 'num', 'dec' => 2],
                ['key' => 'daily', 'label' => 'Xuất TB/ngày (30n)', 'type' => 'num', 'dec' => 2],
                ['key' => 'suggest', 'label' => 'SL đề xuất', 'type' => 'num', 'dec' => 2],
                ['key' => 'price', 'label' => 'Giá gần nhất', 'type' => 'money'],
                ['key' => 'value', 'label' => 'Thành tiền', 'type' => 'money'],
                ['key' => 'supplier', 'label' => 'NCC gần nhất', 'type' => 'text'],
                ['key' => 'urgency', 'label' => 'Mức ưu tiên', 'type' => 'badge'],
            ],
            'rows' => $rows->map(fn ($r) => [
                'wh' => $r->wh_name, 'name' => $r->name, 'uom' => $r->base_uom, 'qty' => (float) $r->quantity, 'min' => (float) $r->min_stock,
                'incoming' => $r->incoming, 'daily' => $r->daily, 'suggest' => $r->suggest, 'price' => $r->price,
                'value' => $r->suggest_value, 'supplier' => $r->supplier, 'urgency' => $r->urgency, 'urgency_tone' => $r->rtone,
            ])->all(),
            'table_title' => 'Danh sách đề xuất đặt hàng',
        ];
    }

    // ------------------------------------------------------------------
    // R6 – Giá vốn & lợi nhuận
    // ------------------------------------------------------------------

    private function cogs(array $ctx): array
    {
        $baseQuery = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereBetween('o.created_at', [$ctx['from'], $ctx['to']])
            ->where('o.status', '!=', 'cancelled')
            ->where('oi.status', '!=', 'cancelled')
            ->when($ctx['branch_id'], fn ($q, $b) => $q->where('o.branch_id', $b));

        $daily = (clone $baseQuery)
            ->selectRaw('DATE(o.created_at) as sales_date,
                COALESCE(SUM(oi.line_total), 0) as rev,
                COALESCE(SUM(oi.cogs_total), 0) as cogs,
                COALESCE(SUM(COALESCE(oi.gross_profit, oi.line_total - COALESCE(oi.cogs_total, 0))), 0) as gp')
            ->groupBy('sales_date')
            ->orderBy('sales_date')
            ->get();

        $rev = (float) $daily->sum('rev');
        $cogs = (float) $daily->sum('cogs');
        $gp = (float) $daily->sum('gp');
        $fc = $rev > 0 ? $cogs / $rev * 100 : 0;

        $items = (clone $baseQuery)
            ->join('menu_items as m', 'm.id', '=', 'oi.menu_item_id')
            ->selectRaw('m.name,
                COALESCE(SUM(oi.quantity), 0) as qty,
                COALESCE(SUM(oi.line_total), 0) as rev,
                COALESCE(SUM(oi.cogs_total), 0) as cogs,
                COALESCE(SUM(COALESCE(oi.gross_profit, oi.line_total - COALESCE(oi.cogs_total, 0))), 0) as gp')
            ->groupBy('m.id', 'm.name')
            ->get()
            ->map(function ($r) {
                $r->margin = $r->rev > 0 ? $r->gp / $r->rev * 100 : 0;
                $r->foodcost = $r->rev > 0 ? $r->cogs / $r->rev * 100 : 0;

                return $r;
            })
            ->sortByDesc('rev')
            ->values();

        $topRev = $items->take(10);
        $topGp = $items->sortByDesc('gp')->take(10)->values();
        $lowMargin = $items->filter(fn ($r) => $r->rev > 0)->sortBy('margin')->take(10);
        $note = $ctx['warehouse_id']
            ? 'Lưu ý: Doanh thu và giá vốn được tổng hợp theo chi nhánh từ đơn hàng thực tế (orders/order_items), không tách riêng theo từng kho.'
            : 'Số liệu lấy trực tiếp từ đơn hàng thực tế (orders/order_items), đã loại bỏ đơn và món bị hủy.';

        return [
            'note' => $note,
            'kpis' => [
                $this->kpi('Doanh thu bán hàng', $this->money($rev), $items->sum('qty').' món đã bán', 'info'),
                $this->kpi('Giá vốn hàng bán (COGS)', $this->money($cogs), 'Chốt khi bếp hoàn thành / phục vụ', 'info'),
                $this->kpi('Lợi nhuận gộp', $this->money($gp), 'Biên: '.$this->pct($rev > 0 ? $gp / $rev * 100 : 0), $gp >= 0 ? 'ok' : 'bad'),
                $this->kpi('Food cost %', $this->pct($fc), 'Tham khảo F&B: 30–35%', $fc > 38 ? 'bad' : ($fc > 35 ? 'warn' : 'ok')),
            ],
            'charts' => [
                $this->chart('rc', 'bar', 'Doanh thu vs Giá vốn theo ngày', $daily->map(fn ($d) => Carbon::parse($d->sales_date)->format('d/m'))->all(), [['label' => 'Doanh thu', 'data' => $daily->pluck('rev')->map(fn ($v) => round((float) $v))->all(), 'color' => 'emerald'], ['label' => 'Giá vốn', 'data' => $daily->pluck('cogs')->map(fn ($v) => round((float) $v))->all(), 'color' => 'rose']], ['unit' => 'vnd', 'span' => 2]),
                $this->chart('topgp', 'bar', 'Top 10 món lợi nhuận gộp cao nhất', $topGp->pluck('name')->all(), [['label' => 'Lợi nhuận gộp', 'data' => $topGp->pluck('gp')->map(fn ($v) => round((float) $v))->all(), 'color' => 'emerald']], ['unit' => 'vnd', 'horizontal' => true, 'third' => true]),
                $this->chart('toprev', 'bar', 'Top 10 món doanh thu cao nhất', $topRev->pluck('name')->all(), [['label' => 'Doanh thu', 'data' => $topRev->pluck('rev')->map(fn ($v) => round((float) $v))->all(), 'color' => 'indigo'], ['label' => 'Giá vốn', 'data' => $topRev->pluck('cogs')->map(fn ($v) => round((float) $v))->all(), 'color' => 'amber']], ['unit' => 'vnd', 'horizontal' => true, 'third' => true]),
                $this->chart('low', 'bar', '10 món biên lợi nhuận thấp nhất (%)', $lowMargin->pluck('name')->all(), [['label' => 'Biên LN %', 'data' => $lowMargin->pluck('margin')->map(fn ($v) => round($v, 1))->all(), 'color' => 'amber']], ['unit' => 'pct', 'horizontal' => true, 'third' => true]),
            ],
            'columns' => [
                ['key' => 'name', 'label' => 'Món', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'SL bán', 'type' => 'num', 'dec' => 0],
                ['key' => 'rev', 'label' => 'Doanh thu', 'type' => 'money'],
                ['key' => 'cogs', 'label' => 'Giá vốn', 'type' => 'money'],
                ['key' => 'gp', 'label' => 'Lợi nhuận gộp', 'type' => 'money'],
                ['key' => 'fc', 'label' => 'Food cost %', 'type' => 'pct'],
                ['key' => 'margin', 'label' => 'Biên LN %', 'type' => 'pct'],
            ],
            'rows' => $items->map(fn ($r) => [
                'name' => $r->name, 'qty' => (int) $r->qty, 'rev' => (float) $r->rev, 'cogs' => (float) $r->cogs, 'gp' => (float) $r->gp,
                'fc' => $r->foodcost, 'margin' => $r->margin,
            ])->all(),
            'table_title' => 'Hiệu quả doanh thu & giá vốn theo món',
        ];
    }

    // ------------------------------------------------------------------
    // R7 – Hao hụt
    // ------------------------------------------------------------------

    private function waste(array $ctx): array
    {
        if (! $ctx['wh']) {
            return ['note' => 'Không có kho phù hợp bộ lọc.'];
        }
        $rows = $this->movementBase($ctx['wh'])
            ->join('ingredients as i', 'i.id', '=', 'sm.ingredient_id')
            ->join('warehouses as w', 'w.id', '=', 'sm.warehouse_id')
            ->leftJoin('stock_adjustments as sa', fn ($j) => $j->on('sa.id', '=', 'sm.ref_id')->where('sm.ref_type', '=', 'stock_adjustment'))
            ->whereBetween('sm.created_at', [$ctx['from'], $ctx['to']])
            ->where(function ($q) {
                $q->where('sm.movement_type', 'waste')->orWhere(fn ($x) => $x->where('sm.movement_type', 'adjust')->where('sm.quantity', '<', 0));
            })
            ->selectRaw('sm.created_at, sm.movement_type, sm.quantity, COALESCE(sm.unit_cost, sl.avg_cost, 0) as cost, i.name, i.base_uom, w.name as wh_name, sa.reason')
            ->get();

        $reasonLabel = fn ($r) => $r->movement_type === 'waste'
            ? 'Hao hụt / Hủy'
            : (\App\Enums\AdjustmentReason::tryFrom((string) $r->reason)?->label() ?? 'Điều chỉnh âm');
        $rows = $rows->map(function ($r) use ($reasonLabel) {
            $r->value = abs((float) $r->quantity) * (float) $r->cost;
            $r->cause = $reasonLabel($r);

            return $r;
        });

        $totalWaste = $rows->sum('value');
        $base = $this->movementSummary($ctx['wh'], $ctx['from'], $ctx['to']);
        $outBase = $base['sale_out'] + $base['waste'];
        $pct = $outBase > 0 ? $base['waste'] / $outBase * 100 : 0;

        $byCause = $rows->groupBy('cause')->map(fn ($g) => round($g->sum('value')))->sortDesc();
        $total = max($byCause->sum(), 1); $cum = 0;
        $pareto = $byCause->map(function ($v) use (&$cum, $total) { $cum += $v; return round($cum / $total * 100, 1); });
        $byDay = $rows->groupBy(fn ($r) => Carbon::parse($r->created_at)->format('d/m'))->map(fn ($g) => round($g->sum('value')));
        $byWh = $rows->groupBy('wh_name')->map(fn ($g) => round($g->sum('value')))->sortDesc();
        $byIng = $rows->groupBy('name')->map(fn ($g) => [
            'name' => $g->first()->name, 'uom' => $g->first()->base_uom, 'qty' => $g->sum(fn ($r) => abs((float) $r->quantity)),
            'value' => $g->sum('value'), 'count' => $g->count(), 'cause' => $g->groupBy('cause')->map->count()->sortDesc()->keys()->first(),
        ])->sortByDesc('value')->values();

        return [
            'kpis' => [
                $this->kpi('Giá trị hao hụt & hủy', $this->money($totalWaste), $rows->count().' lần ghi nhận', $totalWaste > 0 ? 'warn' : 'ok'),
                $this->kpi('Tỷ lệ hao hụt', $this->pct($pct), 'Trên tổng giá trị xuất (bán + hao hụt)', $pct > 5 ? 'bad' : ($pct > 2 ? 'warn' : 'ok')),
                $this->kpi('Nguyên nhân lớn nhất', (string) ($byCause->keys()->first() ?? '—'), $byCause->count() ? $this->money($byCause->first()) : '', 'info'),
                $this->kpi('Nguyên liệu hao nhiều nhất', (string) ($byIng->first()['name'] ?? '—'), isset($byIng[0]) ? $this->money($byIng[0]['value']) : '', 'info'),
            ],
            'charts' => [
                $this->chart('pareto', 'bar', 'Pareto nguyên nhân hao hụt (giá trị)', $byCause->keys()->all(), [['label' => 'Giá trị', 'data' => $byCause->values()->all(), 'color' => 'rose'], ['label' => '% tích lũy', 'data' => $pareto->values()->all(), 'type' => 'line', 'yAxisID' => 'y1', 'color' => 'indigo']], ['unit' => 'vnd', 'span' => 2, 'secondary' => 'pct']),
                $this->chart('day', 'line', 'Xu hướng hao hụt theo ngày', $byDay->keys()->all(), [['label' => 'Giá trị hao hụt', 'data' => $byDay->values()->all(), 'color' => 'orange']], ['unit' => 'vnd']),
                $this->chart('wh', 'bar', 'Xếp hạng kho theo hao hụt', $byWh->keys()->all(), [['label' => 'Giá trị', 'data' => $byWh->values()->all(), 'color' => 'amber']], ['unit' => 'vnd', 'horizontal' => true]),
            ],
            'columns' => [
                ['key' => 'name', 'label' => 'Nguyên liệu', 'type' => 'text'],
                ['key' => 'uom', 'label' => 'ĐVT', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'SL hao hụt', 'type' => 'num', 'dec' => 2],
                ['key' => 'value', 'label' => 'Giá trị', 'type' => 'money'],
                ['key' => 'share', 'label' => '% tổng', 'type' => 'pct'],
                ['key' => 'count', 'label' => 'Số lần', 'type' => 'num', 'dec' => 0],
                ['key' => 'cause', 'label' => 'Nguyên nhân chính', 'type' => 'text'],
            ],
            'rows' => $byIng->map(fn ($r) => $r + ['share' => $totalWaste > 0 ? $r['value'] / $totalWaste * 100 : 0])->all(),
            'table_title' => 'Hao hụt theo nguyên liệu',
        ];
    }

    // ------------------------------------------------------------------
    // R8 – Kiểm kê
    // ------------------------------------------------------------------

    private function stocktake(array $ctx): array
    {
        $docs = DB::table('stock_adjustments as a')
            ->join('warehouses as w', 'w.id', '=', 'a.warehouse_id')
            ->leftJoin('users as c', 'c.id', '=', 'a.created_by')
            ->leftJoin('users as ap', 'ap.id', '=', 'a.approved_by')
            ->whereIn('a.warehouse_id', $ctx['wh'] ?: [0])
            ->whereBetween('a.created_at', [$ctx['from'], $ctx['to']])
            ->select('a.*', 'w.name as wh_name', 'c.full_name as creator', 'ap.full_name as approver')
            ->orderByDesc('a.id')->get();

        $lines = DB::table('stock_adjustment_items as it')
            ->join('stock_adjustments as a', 'a.id', '=', 'it.adjustment_id')
            ->join('ingredients as i', 'i.id', '=', 'it.ingredient_id')
            ->leftJoin('stock_levels as sl', fn ($j) => $j->on('sl.warehouse_id', '=', 'a.warehouse_id')->on('sl.ingredient_id', '=', 'it.ingredient_id'))
            ->whereIn('it.adjustment_id', $docs->pluck('id')->all() ?: [0])
            ->selectRaw('it.adjustment_id, i.name, it.system_qty, it.actual_qty, COALESCE(sl.avg_cost,0) as cost')
            ->get()
            ->map(function ($l) {
                $l->diff = (float) $l->actual_qty - (float) $l->system_qty;
                $l->value = $l->diff * (float) $l->cost;

                return $l;
            });

        $byDoc = $lines->groupBy('adjustment_id');
        $totalLines = $lines->count();
        $match = $lines->filter(fn ($l) => abs($l->diff) < 0.0005)->count();
        $ira = $totalLines > 0 ? $match / $totalLines * 100 : 0;
        $netDiff = $lines->sum('value');
        $absDiff = $lines->sum(fn ($l) => abs($l->value));

        $byStatus = $docs->groupBy('status')->map->count();
        $byReason = $docs->groupBy(fn ($d) => \App\Enums\AdjustmentReason::tryFrom($d->reason)?->label() ?? $d->reason)
            ->map(fn ($g) => round($g->sum(fn ($d) => $byDoc->get($d->id)?->sum(fn ($l) => abs($l->value)) ?? 0)));
        $topIng = $lines->groupBy('name')->map(fn ($g) => round($g->sum(fn ($l) => abs($l->value))))->sortDesc()->take(10);

        $statusLabel = fn ($s) => \App\Enums\AdjustmentStatus::tryFrom($s)?->label() ?? $s;
        $tone = ['draft' => 'info', 'pending_approval' => 'warn', 'approved' => 'ok', 'rejected' => 'bad'];

        return [
            'kpis' => [
                $this->kpi('Số phiếu kiểm kê', (string) $docs->count(), 'Chờ duyệt: '.$docs->where('status', 'pending_approval')->count(), 'info'),
                $this->kpi('Độ chính xác tồn (IRA)', $this->pct($ira), 'Mục tiêu ≥ 95% · '.$match.'/'.$totalLines.' dòng khớp', $ira >= 95 ? 'ok' : ($ira >= 90 ? 'warn' : 'bad')),
                $this->kpi('Chênh lệch ròng', $this->money($netDiff), $netDiff >= 0 ? 'Thừa' : 'Thiếu', $netDiff < 0 ? 'bad' : 'ok'),
                $this->kpi('Tổng chênh lệch tuyệt đối', $this->money($absDiff), 'Bất kể thừa/thiếu', $absDiff > 0 ? 'warn' : 'ok'),
            ],
            'charts' => [
                $this->chart('st', 'doughnut', 'Trạng thái phiếu', $byStatus->keys()->map($statusLabel)->all(), [['label' => 'Phiếu', 'data' => $byStatus->values()->all(), 'color' => $byStatus->keys()->map(fn ($k) => ['draft' => 'slate', 'pending_approval' => 'amber', 'approved' => 'emerald', 'rejected' => 'rose'][$k] ?? 'sky')->all()]], ['unit' => 'num']),
                $this->chart('rs', 'bar', 'Chênh lệch theo lý do (giá trị tuyệt đối)', $byReason->keys()->all(), [['label' => 'Giá trị', 'data' => $byReason->values()->all(), 'color' => 'orange']], ['unit' => 'vnd']),
                $this->chart('ti', 'bar', 'Top 10 nguyên liệu lệch nhiều nhất', $topIng->keys()->all(), [['label' => 'Giá trị lệch', 'data' => $topIng->values()->all(), 'color' => 'rose']], ['unit' => 'vnd', 'horizontal' => true, 'span' => 2]),
            ],
            'columns' => [
                ['key' => 'no', 'label' => 'Số phiếu', 'type' => 'text'],
                ['key' => 'date', 'label' => 'Ngày lập', 'type' => 'date'],
                ['key' => 'wh', 'label' => 'Kho', 'type' => 'text'],
                ['key' => 'reason', 'label' => 'Lý do', 'type' => 'text'],
                ['key' => 'lines', 'label' => 'Số dòng', 'type' => 'num', 'dec' => 0],
                ['key' => 'bad', 'label' => 'Dòng lệch', 'type' => 'num', 'dec' => 0],
                ['key' => 'value', 'label' => 'Giá trị lệch (±)', 'type' => 'money'],
                ['key' => 'creator', 'label' => 'Người lập', 'type' => 'text'],
                ['key' => 'approver', 'label' => 'Người duyệt', 'type' => 'text'],
                ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'badge'],
            ],
            'rows' => $docs->map(function ($d) use ($byDoc, $tone, $statusLabel) {
                $ls = $byDoc->get($d->id, collect());

                return [
                    'no' => $d->adjustment_no, 'date' => $d->created_at, 'wh' => $d->wh_name,
                    'reason' => \App\Enums\AdjustmentReason::tryFrom($d->reason)?->label() ?? $d->reason,
                    'lines' => $ls->count(), 'bad' => $ls->filter(fn ($l) => abs($l->diff) >= 0.0005)->count(), 'value' => $ls->sum('value'),
                    'creator' => $d->creator ?? '—', 'approver' => $d->approver ?? '—',
                    'status' => $statusLabel($d->status), 'status_tone' => $tone[$d->status] ?? 'info',
                ];
            })->all(),
            'table_title' => 'Danh sách phiếu kiểm kê',
        ];
    }

    // ------------------------------------------------------------------
    // R10 – Đơn nhập
    // ------------------------------------------------------------------

    private function purchaseOrders(array $ctx): array
    {
        $pos = DB::table('purchase_orders as p')
            ->join('warehouses as w', 'w.id', '=', 'p.warehouse_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->leftJoin('purchase_order_items as pi', 'pi.purchase_order_id', '=', 'p.id')
            ->whereIn('p.warehouse_id', $ctx['wh'] ?: [0])
            ->whereBetween('p.created_at', [$ctx['from'], $ctx['to']])
            ->groupBy('p.id', 'p.po_no', 'p.status', 'p.source', 'p.created_at', 'w.name', 's.name')
            ->selectRaw('p.id, p.po_no, p.status, p.source, p.created_at, w.name as wh_name, s.name as supplier, COUNT(pi.id) as line_count, COALESCE(SUM(pi.quantity * pi.unit_price),0) as total_value, COALESCE(SUM(pi.received_qty),0) as rq, COALESCE(SUM(pi.quantity),0) as oq')
            ->orderByDesc('p.id')->get()
            ->map(function ($p) {
                $age = (int) Carbon::parse($p->created_at)->startOfDay()->diffInDays(now()->startOfDay());
                $p->age = $age;
                $p->overdue = ($p->status === 'pending_approval' && $age > 2) || ($p->status === 'approved' && $age > 5);

                return $p;
            });

        $order = ['draft', 'pending_approval', 'approved', 'received', 'cancelled'];
        $cnt = collect($order)->map(fn ($s) => $pos->where('status', $s)->count())->all();
        $labels = collect($order)->map(fn ($s) => \App\Enums\PurchaseOrderStatus::from($s)->label())->all();
        $open = $pos->whereIn('status', ['pending_approval', 'approved']);
        $overdue = $pos->where('overdue', true);
        $tone = ['draft' => 'info', 'pending_approval' => 'warn', 'approved' => 'info', 'received' => 'ok', 'cancelled' => 'bad'];

        return [
            'kpis' => [
                $this->kpi('Tổng số đơn', (string) $pos->count(), 'Giá trị '.$this->money($pos->sum('total_value')), 'info'),
                $this->kpi('Đơn đang mở', (string) $open->count(), $this->money($open->sum('total_value')).' (công nợ dự kiến)', 'warn'),
                $this->kpi('Đơn quá hạn xử lý', (string) $overdue->count(), 'Chờ duyệt > 2 ngày hoặc chưa nhận > 5 ngày', $overdue->count() ? 'bad' : 'ok'),
                $this->kpi('Đã nhận hàng', (string) $pos->where('status', 'received')->count(), $this->pct($pos->count() ? $pos->where('status', 'received')->count() / $pos->count() * 100 : 0).' tổng đơn', 'ok'),
            ],
            'charts' => [
                $this->chart('fn', 'bar', 'Phễu trạng thái đơn nhập', $labels, [['label' => 'Số đơn', 'data' => $cnt, 'color' => ['slate', 'amber', 'sky', 'emerald', 'rose']]], ['unit' => 'num', 'horizontal' => true]),
                $this->chart('val', 'doughnut', 'Giá trị theo trạng thái', $labels, [['label' => 'Giá trị', 'data' => collect($order)->map(fn ($s) => round($pos->where('status', $s)->sum('total_value')))->all(), 'color' => ['slate', 'amber', 'sky', 'emerald', 'rose']]], ['unit' => 'vnd']),
            ],
            'columns' => [
                ['key' => 'no', 'label' => 'Số đơn', 'type' => 'text'],
                ['key' => 'date', 'label' => 'Ngày tạo', 'type' => 'date'],
                ['key' => 'wh', 'label' => 'Kho', 'type' => 'text'],
                ['key' => 'supplier', 'label' => 'NCC', 'type' => 'text'],
                ['key' => 'lines', 'label' => 'Số dòng', 'type' => 'num', 'dec' => 0],
                ['key' => 'value', 'label' => 'Giá trị', 'type' => 'money'],
                ['key' => 'recv', 'label' => 'Đã nhận %', 'type' => 'pct'],
                ['key' => 'age', 'label' => 'Tuổi đơn (ngày)', 'type' => 'num', 'dec' => 0],
                ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'badge'],
            ],
            'rows' => $pos->sortByDesc('overdue')->map(fn ($p) => [
                'no' => $p->po_no, 'date' => $p->created_at, 'wh' => $p->wh_name, 'supplier' => $p->supplier ?? '—',
                'lines' => (int) $p->line_count, 'value' => (float) $p->total_value, 'recv' => $p->oq > 0 ? $p->rq / $p->oq * 100 : 0, 'age' => $p->age,
                'status' => \App\Enums\PurchaseOrderStatus::from($p->status)->label().($p->overdue ? ' · QUÁ HẠN' : ''),
                'status_tone' => $p->overdue ? 'bad' : $tone[$p->status],
            ])->values()->all(),
            'table_title' => 'Danh sách đơn nhập (đơn quá hạn lên đầu)',
        ];
    }

    // ------------------------------------------------------------------
    // R11 – So sánh xuất kho & công thức
    // ------------------------------------------------------------------

    private function variance(array $ctx): array
    {
        if (! $ctx['wh']) {
            return ['note' => 'Không có kho phù hợp bộ lọc.'];
        }
        $theory = DB::table('daily_item_sales as d')
            ->join('recipes as r', fn ($j) => $j->on('r.menu_item_id', '=', 'd.menu_item_id')->where('r.is_active', true)->whereNull('r.variant_id'))
            ->join('recipe_items as ri', 'ri.recipe_id', '=', 'r.id')
            ->whereBetween('d.sales_date', [$ctx['from']->toDateString(), $ctx['to']->toDateString()])
            ->when($ctx['branch_id'], fn ($q, $b) => $q->where('d.branch_id', $b))
            ->selectRaw('ri.ingredient_id, SUM(d.quantity * ri.quantity) as q')
            ->groupBy('ri.ingredient_id')->pluck('q', 'ingredient_id');

        $actual = DB::table('stock_movements')
            ->whereIn('warehouse_id', $ctx['wh'])
            ->where('movement_type', 'sale_out')
            ->whereBetween('created_at', [$ctx['from'], $ctx['to']])
            ->selectRaw('ingredient_id, SUM(ABS(quantity)) as q')
            ->groupBy('ingredient_id')->pluck('q', 'ingredient_id');

        $ids = $theory->keys()->merge($actual->keys())->unique()->all();
        $ing = DB::table('ingredients as i')->leftJoin('stock_levels as sl', 'sl.ingredient_id', '=', 'i.id')
            ->whereIn('i.id', $ids ?: [0])
            ->groupBy('i.id', 'i.name', 'i.base_uom')
            ->selectRaw('i.id, i.name, i.base_uom, COALESCE(AVG(sl.avg_cost),0) as cost')->get()->keyBy('id');

        $rows = collect($ids)->map(function ($id) use ($theory, $actual, $ing) {
            $t = (float) ($theory[$id] ?? 0); $a = (float) ($actual[$id] ?? 0);
            $diff = $a - $t;
            $pct = $t > 0 ? $diff / $t * 100 : ($a > 0 ? 100 : 0);
            $tone = abs($pct) >= self::VARIANCE_BAD ? 'bad' : (abs($pct) >= self::VARIANCE_WARN ? 'warn' : 'ok');

            return [
                'name' => $ing[$id]->name ?? '#'.$id, 'uom' => $ing[$id]->base_uom ?? '', 'theory' => $t, 'actual' => $a,
                'diff' => $diff, 'pct' => $pct, 'value' => $diff * (float) ($ing[$id]->cost ?? 0),
                'status' => $tone === 'ok' ? 'Đạt định mức' : ($diff > 0 ? 'Dùng vượt định mức' : 'Dùng thấp hơn định mức'), 'status_tone' => $tone,
            ];
        })->sortByDesc(fn ($r) => abs($r['value']))->values();

        $over = $rows->where('diff', '>', 0)->sum('value');
        $top = $rows->take(10);

        return [
            'kpis' => [
                $this->kpi('Mã vượt định mức', (string) $rows->where('status_tone', '!=', 'ok')->where('diff', '>', 0)->count(), 'Lệch ≥ '.self::VARIANCE_WARN.'%', 'warn'),
                $this->kpi('Giá trị thất thoát ước tính', $this->money($over), 'Phần dùng vượt công thức', $over > 0 ? 'bad' : 'ok'),
                $this->kpi('Mã đạt định mức', $this->pct($rows->count() ? $rows->where('status_tone', 'ok')->count() / $rows->count() * 100 : 0), '', 'ok'),
            ],
            'charts' => [
                $this->chart('cmp', 'bar', 'Theo công thức vs Đã xuất kho (Top 10 lệch giá trị)', $top->pluck('name')->all(), [['label' => 'Theo công thức', 'data' => $top->pluck('theory')->map(fn ($v) => round($v, 2))->all(), 'color' => 'sky'], ['label' => 'Đã xuất kho', 'data' => $top->pluck('actual')->map(fn ($v) => round($v, 2))->all(), 'color' => 'amber']], ['unit' => 'num', 'span' => 2]),
                $this->chart('pct', 'bar', 'Độ lệch % (Top 10)', $top->pluck('name')->all(), [['label' => 'Lệch %', 'data' => $top->pluck('pct')->map(fn ($v) => round($v, 1))->all(), 'color' => 'rose']], ['unit' => 'pct', 'horizontal' => true]),
            ],
            'columns' => [
                ['key' => 'name', 'label' => 'Nguyên liệu', 'type' => 'text'],
                ['key' => 'uom', 'label' => 'ĐVT', 'type' => 'text'],
                ['key' => 'theory', 'label' => 'Theo công thức', 'type' => 'num', 'dec' => 2],
                ['key' => 'actual', 'label' => 'Đã xuất kho', 'type' => 'num', 'dec' => 2],
                ['key' => 'diff', 'label' => 'Chênh lệch', 'type' => 'num', 'dec' => 2],
                ['key' => 'pct', 'label' => 'Lệch %', 'type' => 'pct'],
                ['key' => 'value', 'label' => 'Giá trị lệch', 'type' => 'money'],
                ['key' => 'status', 'label' => 'Đánh giá', 'type' => 'badge'],
            ],
            'rows' => $rows->all(),
            'table_title' => 'Chi tiết lệch định mức theo nguyên liệu',
        ];
    }
}
