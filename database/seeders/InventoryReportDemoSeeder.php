<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AdjustmentReason;
use App\Enums\AdjustmentStatus;
use App\Enums\BranchStatus;
use App\Enums\MovementType;
use App\Enums\PurchaseOrderSource;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockBatchStatus;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * InventoryReportDemoSeeder – Bộ dữ liệu mẫu đầy đủ cho 11 báo cáo kho (R1–R11).
 *
 * Đặc điểm:
 * - Idempotent: chỉ quản lý các bản ghi có tiền tố `IRPT-` / `PO-IRPT-` / `KK-IRPT-` / `LOT-IRPT-`.
 * - Đồng bộ `stock_levels.quantity` với tổng `stock_movements` để báo cáo R4 (Nhập – Xuất – Tồn) khớp số liệu.
 * - Phủ đủ trạng thái cảnh báo tồn kho (R2), 4 nhóm hạn dùng FEFO (R3), NCC hạng A/B/C (R9),
 *   đơn nhập quá hạn (R10), Menu Engineering 4 góc phần tư (R6), hao hụt Pareto (R7) và lệch định mức (R11).
 *
 * Chạy: php artisan db:seed --class=InventoryReportDemoSeeder
 */
class InventoryReportDemoSeeder extends Seeder
{
    private const KEY_PREFIX = 'IRPT-';

    private const PO_PREFIX = 'PO-IRPT-';

    private const ADJ_PREFIX = 'KK-IRPT-';

    private const LOT_PREFIX = 'LOT-IRPT-';

    public function run(): void
    {
        $warehouses = DB::table('warehouses as w')
            ->join('branches as b', 'b.id', '=', 'w.branch_id')
            ->where('w.is_active', true)
            ->where('b.status', BranchStatus::ACTIVE->value)
            ->orderBy('w.id')
            ->select('w.id', 'w.branch_id', 'w.name', 'b.code as branch_code')
            ->get();

        $ingredients = DB::table('ingredients')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $users = DB::table('users')->orderBy('id')->pluck('id')->all();

        if ($warehouses->isEmpty() || $ingredients->isEmpty() || empty($users)) {
            $this->command?->warn('Thiếu dữ liệu nền (warehouses/ingredients/users). Hãy chạy SampleDataSeeder trước.');

            return;
        }

        $creatorId = (int) $users[0];
        $approverId = (int) ($users[1] ?? $users[0]);
        $receiverId = (int) ($users[2] ?? $users[0]);

        DB::transaction(function () use ($warehouses, $ingredients, $creatorId, $approverId, $receiverId) {
            // Dọn dữ liệu demo cũ của seeder này để chạy lại không nhân đôi
            $this->cleanupPreviousDemoData();

            $supplierIds = $this->seedSuppliers();
            $avgCosts = $this->resolveIngredientCosts($ingredients);

            // Tạo dữ liệu bán hàng 30 ngày gần nhất (R6 & R11)
            $theoryByWh = $this->seedSalesAndComputeTheory($warehouses, $ingredients, $avgCosts);

            foreach ($warehouses as $whIndex => $wh) {
                $whId = (int) $wh->id;
                $branchId = (int) $wh->branch_id;
                $branchTag = $whIndex === 0 ? 'B1' : 'B2';

                // 1. Đơn nhập hàng (R1, R5, R9, R10)
                $receivedMovements = $this->seedPurchaseOrders(
                    $branchId,
                    $whId,
                    $branchTag,
                    $supplierIds,
                    $ingredients,
                    $avgCosts,
                    $creatorId,
                    $approverId,
                    $receiverId,
                    $whIndex
                );

                // 2. Phiếu kiểm kê & điều chỉnh (R7, R8)
                $adjustmentMovements = $this->seedStockAdjustments(
                    $whId,
                    $branchTag,
                    $ingredients,
                    $avgCosts,
                    $creatorId,
                    $approverId,
                    $whIndex
                );

                // 3. Biến động kho 35 ngày & đồng bộ stock_levels (R1, R2, R4, R5, R7, R11)
                $this->seedMovementsAndSyncStockLevels(
                    $whId,
                    $branchTag,
                    $ingredients,
                    $avgCosts,
                    $theoryByWh[$whId] ?? [],
                    $receivedMovements,
                    $adjustmentMovements,
                    $creatorId,
                    $whIndex
                );

                // 4. Lô hàng & hạn sử dụng FEFO (R1, R3)
                $this->seedStockBatches(
                    $whId,
                    $branchTag,
                    $supplierIds,
                    $ingredients,
                    $avgCosts,
                    $creatorId,
                    $whIndex
                );
            }
        });

        $this->command?->info('Đã seed dữ liệu mẫu đầy đủ cho bộ báo cáo kho (R1–R11).');
    }

    private function cleanupPreviousDemoData(): void
    {
        DB::table('stock_movements')->where('idempotency_key', 'like', self::KEY_PREFIX.'%')->delete();
        DB::table('stock_batches')->where('batch_code', 'like', self::LOT_PREFIX.'%')->delete();

        $oldAdjIds = DB::table('stock_adjustments')
            ->where('adjustment_no', 'like', self::ADJ_PREFIX.'%')
            ->pluck('id')
            ->all();
        if (! empty($oldAdjIds)) {
            DB::table('stock_adjustment_items')->whereIn('adjustment_id', $oldAdjIds)->delete();
            DB::table('stock_adjustments')->whereIn('id', $oldAdjIds)->delete();
        }

        $oldPoIds = DB::table('purchase_orders')
            ->where('po_no', 'like', self::PO_PREFIX.'%')
            ->pluck('id')
            ->all();
        if (! empty($oldPoIds)) {
            DB::table('purchase_order_items')->whereIn('purchase_order_id', $oldPoIds)->delete();
            DB::table('purchase_orders')->whereIn('id', $oldPoIds)->delete();
        }
    }

    /**
     * Đảm bảo có ít nhất 5 nhà cung cấp để báo cáo R9 đa dạng hạng A/B/C.
     *
     * @return array<int, int>
     */
    private function seedSuppliers(): array
    {
        $catalog = [
            ['name' => 'Công ty Thực phẩm Sạch Ba Vì', 'contact' => 'Nguyễn Văn Hùng', 'phone' => '0912345601', 'address' => 'Ba Vì, Hà Nội'],
            ['name' => 'NPP Thịt Bò Tươi Minh Phát', 'contact' => 'Trần Thị Lan', 'phone' => '0912345602', 'address' => 'Bình Thạnh, TP.HCM'],
            ['name' => 'HTX Rau Sạch & Gia Vị Đà Lạt', 'contact' => 'Lê Hoàng Nam', 'phone' => '0912345603', 'address' => 'Lạc Dương, Lâm Đồng'],
            ['name' => 'Xưởng Bánh Phở & Quẩy Gia Truyền', 'contact' => 'Phạm Minh Tuấn', 'phone' => '0912345604', 'address' => 'Hoàn Kiếm, Hà Nội'],
            ['name' => 'Công ty Đồ Uống & Trà Việt', 'contact' => 'Vũ Thị Mai', 'phone' => '0912345605', 'address' => 'Quận 3, TP.HCM'],
        ];

        $ids = [];
        foreach ($catalog as $row) {
            $existing = DB::table('suppliers')->where('name', $row['name'])->value('id');
            if ($existing) {
                $ids[] = (int) $existing;
            } else {
                $ids[] = (int) DB::table('suppliers')->insertGetId([
                    'name' => $row['name'],
                    'contact' => $row['contact'],
                    'phone' => $row['phone'],
                    'address' => $row['address'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $ids;
    }

    /**
     * @return array<int, float> [ingredient_id => avg_cost]
     */
    private function resolveIngredientCosts($ingredients): array
    {
        $existing = DB::table('stock_levels')
            ->selectRaw('ingredient_id, AVG(avg_cost) as avg_cost')
            ->groupBy('ingredient_id')
            ->pluck('avg_cost', 'ingredient_id');

        $fallbackBySku = [
            'NL_BANH_PHO' => 14.0,
            'NL_THIT_BO_TAI' => 170.0,
            'NL_THIT_BO_CHIN' => 155.0,
            'NL_XUONG_BO' => 46.0,
            'NL_HANH_LA' => 20.0,
            'NL_QUAY' => 1550.0,
            'NL_NUOC_DUNG' => 12.0,
            'NL_TRA' => 115.0,
            'NL_NUOC_NGOT' => 6200.0,
        ];

        $costs = [];
        foreach ($ingredients as $ing) {
            $id = (int) $ing->id;
            $c = (float) ($existing[$id] ?? 0);
            $costs[$id] = $c > 0 ? $c : ($fallbackBySku[$ing->sku] ?? 100.0);
        }

        return $costs;
    }

    /**
     * Seed 30 ngày `daily_sales_summary` và `daily_item_sales` cho cả 2 chi nhánh.
     *
     * @return array<int, array<int, float>> [warehouse_id => [ingredient_id => theoretical_qty_30d]]
     */
    private function seedSalesAndComputeTheory($warehouses, $ingredients, array $avgCosts): array
    {
        $recipes = DB::table('recipes as r')
            ->join('menu_items as m', 'm.id', '=', 'r.menu_item_id')
            ->where('r.is_active', true)
            ->whereNull('r.variant_id')
            ->select('r.id as recipe_id', 'm.id as menu_item_id', 'm.name', 'm.base_price')
            ->orderBy('m.id')
            ->get();

        if ($recipes->isEmpty()) {
            return [];
        }

        $recipeItems = DB::table('recipe_items')
            ->whereIn('recipe_id', $recipes->pluck('recipe_id')->all())
            ->get()
            ->groupBy('recipe_id');

        // Tính giá vốn lý thuyết 1 suất cho từng món
        $itemUnitCost = [];
        foreach ($recipes as $rec) {
            $cost = 0.0;
            foreach ($recipeItems->get($rec->recipe_id, collect()) as $ri) {
                $cost += (float) $ri->quantity * ($avgCosts[(int) $ri->ingredient_id] ?? 0.0);
            }
            $itemUnitCost[(int) $rec->menu_item_id] = $cost;
        }

        // Hồ sơ số lượng bán/ngày để ma trận Menu Engineering (R6) có đủ 4 nhóm rõ ràng
        $baseQtyByName = [
            'Phở Tái' => 42,
            'Phở Chín' => 28,
            'Phở Tái Chín' => 36,
            'Quẩy Mã Mây (4c đơn)' => 34,
            'Trà Đá' => 52,
            'Nước Ngọt Lon' => 18,
            'Tái Thêm' => 14,
            'Chín Thêm' => 9,
        ];

        $theoryByWh = [];

        foreach ($warehouses as $whIndex => $wh) {
            $whId = (int) $wh->id;
            $branchId = (int) $wh->branch_id;
            $branchFactor = $whIndex === 0 ? 1.0 : 0.78;
            $theoryByWh[$whId] = [];

            for ($daysAgo = 29; $daysAgo >= 0; $daysAgo--) {
                $date = now()->subDays($daysAgo)->toDateString();
                $dayOfWeek = Carbon::parse($date)->dayOfWeekIso; // 1=T2 .. 7=CN
                $weekendBoost = $dayOfWeek >= 6 ? 1.28 : ($dayOfWeek === 5 ? 1.12 : 1.0);
                // Sóng nhẹ ổn định không ngẫu nhiên quá mạnh
                $wave = 0.9 + (($daysAgo * 7 + $whIndex * 3) % 5) * 0.05;

                $grossRevenueDay = 0.0;
                $cogsDay = 0.0;
                $totalQtyDay = 0;

                foreach ($recipes as $rec) {
                    $menuItemId = (int) $rec->menu_item_id;
                    $baseQty = $baseQtyByName[$rec->name] ?? 15;
                    $qty = max(1, (int) round($baseQty * $branchFactor * $weekendBoost * $wave));

                    // Tạo biên lợi nhuận đa dạng (có món lãi cao, có món food cost cao)
                    $price = (float) $rec->base_price;
                    $rev = $qty * $price;
                    $costMult = match (true) {
                        str_contains($rec->name, 'Trà') => 1.05,
                        str_contains($rec->name, 'Quẩy') => 1.15,
                        str_contains($rec->name, 'Chín Thêm') => 1.35,
                        str_contains($rec->name, 'Nước Ngọt') => 1.20,
                        default => 1.00,
                    };
                    $unitCost = $itemUnitCost[$menuItemId] > 0 ? $itemUnitCost[$menuItemId] * $costMult : $price * 0.34;
                    $cogs = round($qty * $unitCost, 2);
                    $gp = round($rev - $cogs, 2);

                    DB::table('daily_item_sales')->updateOrInsert(
                        [
                            'branch_id' => $branchId,
                            'sales_date' => $date,
                            'menu_item_id' => $menuItemId,
                        ],
                        [
                            'quantity' => $qty,
                            'gross_revenue' => round($rev),
                            'total_cogs' => $cogs,
                            'gross_profit' => $gp,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );

                    // Cộng dồn nhu cầu nguyên liệu lý thuyết cho R11
                    foreach ($recipeItems->get($rec->recipe_id, collect()) as $ri) {
                        $ingId = (int) $ri->ingredient_id;
                        $theoryByWh[$whId][$ingId] = ($theoryByWh[$whId][$ingId] ?? 0.0) + ($qty * (float) $ri->quantity);
                    }

                    $grossRevenueDay += $rev;
                    $cogsDay += $cogs;
                    $totalQtyDay += $qty;
                }

                $discountDay = round($grossRevenueDay * 0.04);
                $netRevenueDay = round($grossRevenueDay - $discountDay);
                $gpDay = round($netRevenueDay - $cogsDay, 2);
                $orderCount = max(10, (int) round($totalQtyDay / 2.6));
                $guestCount = (int) round($orderCount * 1.8);

                DB::table('daily_sales_summary')->updateOrInsert(
                    [
                        'branch_id' => $branchId,
                        'sales_date' => $date,
                    ],
                    [
                        'order_count' => $orderCount,
                        'guest_count' => $guestCount,
                        'gross_revenue' => round($grossRevenueDay),
                        'discount_amount' => $discountDay,
                        'net_revenue' => $netRevenueDay,
                        'total_cogs' => round($cogsDay, 2),
                        'gross_profit' => $gpDay,
                        'payment_breakdown' => json_encode([
                            'cash' => round($netRevenueDay * 0.42),
                            'qr' => round($netRevenueDay * 0.43),
                            'card' => round($netRevenueDay * 0.15),
                        ]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }

        return $theoryByWh;
    }

    /**
     * Tạo các đơn nhập hàng đủ trạng thái (draft, pending_approval, approved, received, cancelled)
     * kể cả đơn quá hạn cho R10, hàng đang về cho R5 và chênh lệch giao đủ/giá cho R9.
     *
     * @return array<int, array<string, mixed>> Danh sách biến động `purchase_in` cần ghi vào sổ kho
     */
    private function seedPurchaseOrders(
        int $branchId,
        int $whId,
        string $branchTag,
        array $supplierIds,
        $ingredients,
        array $avgCosts,
        int $creatorId,
        int $approverId,
        int $receiverId,
        int $whIndex
    ): array {
        $ingIds = $ingredients->keys()->map(fn ($v) => (int) $v)->values()->all();
        $qtyPack = [
            'NL_BANH_PHO' => 30000,
            'NL_THIT_BO_TAI' => 14000,
            'NL_THIT_BO_CHIN' => 12000,
            'NL_XUONG_BO' => 25000,
            'NL_HANH_LA' => 6000,
            'NL_QUAY' => 450,
            'NL_NUOC_DUNG' => 60000,
            'NL_TRA' => 3000,
            'NL_NUOC_NGOT' => 120,
        ];

        $getPack = function (int $ingId) use ($ingredients, $qtyPack): float {
            $sku = $ingredients[$ingId]->sku ?? '';

            return (float) ($qtyPack[$sku] ?? 100);
        };

        $poSpecs = [
            // NCC 0 (Ba Vì) – Hạng A: giao đủ 100%, giá ổn định
            ['code' => '01', 'sup' => 0, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 24, 'fill' => 1.00, 'price_mult' => 1.00, 'ings' => [0, 3, 6], 'note' => 'Nhập định kỳ đầu tháng'],
            ['code' => '02', 'sup' => 0, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 10, 'fill' => 1.00, 'price_mult' => 1.01, 'ings' => [0, 3, 6], 'note' => 'Nhập bổ sung giữa tháng'],

            // NCC 1 (Minh Phát - Thịt bò) – Hạng A/B: giao 95–100%, giá hơi dao động
            ['code' => '03', 'sup' => 1, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 21, 'fill' => 1.00, 'price_mult' => 0.98, 'ings' => [1, 2], 'note' => 'Thịt bò tươi loại 1'],
            ['code' => '04', 'sup' => 1, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 7, 'fill' => 0.94, 'price_mult' => 1.06, 'ings' => [1, 2], 'note' => 'Giao thiếu nhẹ do nguồn hàng'],

            // NCC 2 (Đà Lạt - Rau gia vị) – Hạng B: giao 86%, giá dao động vừa
            ['code' => '05', 'sup' => 2, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 18, 'fill' => 0.88, 'price_mult' => 0.92, 'ings' => [4], 'note' => 'Hành lá & rau thơm'],
            ['code' => '06', 'sup' => 2, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 5, 'fill' => 0.84, 'price_mult' => 1.12, 'ings' => [4], 'note' => 'Giá tăng nhẹ mùa mưa'],

            // NCC 3 (Quẩy & Bánh phở) – Hạng C: giao thiếu 70%, giá biến động mạnh
            ['code' => '07', 'sup' => 3, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 15, 'fill' => 0.72, 'price_mult' => 0.85, 'ings' => [0, 5], 'note' => 'Đơn bánh phở & quẩy'],
            ['code' => '08', 'sup' => 3, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 3, 'fill' => 0.68, 'price_mult' => 1.18, 'ings' => [5], 'note' => 'Giao thiếu, cần đánh giá lại NCC'],

            // NCC 4 (Đồ uống & Trà) – Hạng A: giao đủ 100%, giá ổn định
            ['code' => '09', 'sup' => 4, 'status' => PurchaseOrderStatus::RECEIVED->value, 'days_ago' => 12, 'fill' => 1.00, 'price_mult' => 1.00, 'ings' => [7, 8], 'note' => 'Nhập trà khô và nước ngọt lon'],

            // Đơn đang mở & quá hạn cho R1, R5, R10
            ['code' => '10', 'sup' => 1, 'status' => PurchaseOrderStatus::APPROVED->value, 'days_ago' => 7, 'fill' => 0.35, 'price_mult' => 1.02, 'ings' => [1, 2], 'note' => 'Đã duyệt quá 5 ngày chưa giao đủ'],
            ['code' => '11', 'sup' => 0, 'status' => PurchaseOrderStatus::APPROVED->value, 'days_ago' => 2, 'fill' => 0.00, 'price_mult' => 1.00, 'ings' => [0, 5], 'note' => 'Đang trên đường giao'],
            ['code' => '12', 'sup' => 2, 'status' => PurchaseOrderStatus::PENDING_APPROVAL->value, 'days_ago' => 4, 'fill' => 0.00, 'price_mult' => 1.03, 'ings' => [4], 'note' => 'Chờ duyệt quá 2 ngày'],
            ['code' => '13', 'sup' => 4, 'status' => PurchaseOrderStatus::PENDING_APPROVAL->value, 'days_ago' => 1, 'fill' => 0.00, 'price_mult' => 1.00, 'ings' => [7, 8], 'note' => 'Đề xuất nhập bổ sung tuần tới'],
            ['code' => '14', 'sup' => 3, 'status' => PurchaseOrderStatus::DRAFT->value, 'days_ago' => 0, 'fill' => 0.00, 'price_mult' => 1.00, 'ings' => [5], 'note' => 'Bản nháp chờ kiểm lại tồn'],
            ['code' => '15', 'sup' => 3, 'status' => PurchaseOrderStatus::CANCELLED->value, 'days_ago' => 9, 'fill' => 0.00, 'price_mult' => 1.15, 'ings' => [0], 'note' => 'Hủy do báo giá cao'],
        ];

        $receivedMovements = [];
        $branchFactor = $whIndex === 0 ? 1.0 : 0.8;

        foreach ($poSpecs as $spec) {
            $poNo = self::PO_PREFIX.$branchTag.'-'.$spec['code'];
            $supId = $supplierIds[$spec['sup'] % count($supplierIds)];
            $createdAt = now()->subDays($spec['days_ago'])->setTime(9, 30);
            $status = $spec['status'];

            $approvedAt = in_array($status, [PurchaseOrderStatus::APPROVED->value, PurchaseOrderStatus::RECEIVED->value], true)
                ? $createdAt->copy()->addHours(3)
                : null;
            $receivedAt = $status === PurchaseOrderStatus::RECEIVED->value
                ? $createdAt->copy()->addHours(20)
                : null;

            $poId = (int) DB::table('purchase_orders')->insertGetId([
                'branch_id' => $branchId,
                'warehouse_id' => $whId,
                'supplier_id' => $supId,
                'po_no' => $poNo,
                'status' => $status,
                'source' => in_array($spec['code'], ['11', '13'], true)
                    ? PurchaseOrderSource::AI_SUGGESTION->value
                    : PurchaseOrderSource::MANUAL->value,
                'note' => $spec['note'],
                'created_by' => $creatorId,
                'approved_by' => $approvedAt ? $approverId : null,
                'approved_at' => $approvedAt,
                'received_by' => $receivedAt ? $receiverId : null,
                'received_at' => $receivedAt,
                'created_at' => $createdAt,
                'updated_at' => $receivedAt ?? $approvedAt ?? $createdAt,
            ]);

            foreach ($spec['ings'] as $ingOffset) {
                if (! isset($ingIds[$ingOffset])) {
                    continue;
                }
                $ingId = $ingIds[$ingOffset];
                $orderedQty = round($getPack($ingId) * $branchFactor, 3);
                $receivedQty = round($orderedQty * $spec['fill'], 3);
                $unitPrice = round(($avgCosts[$ingId] ?? 100.0) * $spec['price_mult'], 2);

                DB::table('purchase_order_items')->insert([
                    'purchase_order_id' => $poId,
                    'ingredient_id' => $ingId,
                    'quantity' => $orderedQty,
                    'unit_price' => $unitPrice,
                    'received_qty' => $receivedQty,
                    'batch_no' => $receivedAt ? self::LOT_PREFIX.$branchTag.'-PO'.$spec['code'] : null,
                    'expiry_date' => $receivedAt ? now()->addDays(15 + (int) $spec['code'])->toDateString() : null,
                    'created_at' => $createdAt,
                    'updated_at' => $receivedAt ?? $createdAt,
                ]);

                if ($status === PurchaseOrderStatus::RECEIVED->value && $receivedQty > 0) {
                    $receivedMovements[] = [
                        'key' => self::KEY_PREFIX.$branchTag.'-PO-'.$spec['code'].'-I'.$ingId,
                        'ingredient_id' => $ingId,
                        'quantity' => $receivedQty,
                        'unit_cost' => $unitPrice,
                        'ref_id' => $poId,
                        'created_at' => $receivedAt,
                        'note' => 'Nhập từ đơn '.$poNo,
                    ];
                }
            }
        }

        return $receivedMovements;
    }

    /**
     * Tạo phiếu kiểm kê & điều chỉnh với đủ trạng thái (draft, pending_approval, approved, rejected)
     * và lý do (stocktake, waste, damage, correction) để báo cáo R7 & R8 đầy đủ.
     *
     * @return array<int, array<string, mixed>> Biến động `adjust` của các phiếu đã duyệt
     */
    private function seedStockAdjustments(
        int $whId,
        string $branchTag,
        $ingredients,
        array $avgCosts,
        int $creatorId,
        int $approverId,
        int $whIndex
    ): array {
        $ingIds = $ingredients->keys()->map(fn ($v) => (int) $v)->values()->all();
        $docs = [
            [
                'code' => '01',
                'reason' => AdjustmentReason::WASTE->value,
                'status' => AdjustmentStatus::APPROVED->value,
                'days_ago' => 20,
                'note' => 'Hao hụt nguyên liệu quá hạn bảo quản',
                'lines' => [
                    ['idx' => 0, 'sys' => 25000, 'act' => 23200, 'note' => 'Bánh phở bị khô góc'],
                    ['idx' => 4, 'sys' => 4200, 'act' => 3600, 'note' => 'Hành lá úa vàng'],
                ],
            ],
            [
                'code' => '02',
                'reason' => AdjustmentReason::DAMAGE->value,
                'status' => AdjustmentStatus::APPROVED->value,
                'days_ago' => 13,
                'note' => 'Hư hỏng do sự cố tủ mát',
                'lines' => [
                    ['idx' => 1, 'sys' => 8500, 'act' => 7600, 'note' => 'Thịt bò đổi màu'],
                    ['idx' => 5, 'sys' => 280, 'act' => 255, 'note' => 'Quẩy bị ẩm'],
                ],
            ],
            [
                'code' => '03',
                'reason' => AdjustmentReason::STOCKTAKE->value,
                'status' => AdjustmentStatus::APPROVED->value,
                'days_ago' => 6,
                'note' => 'Kiểm kê định kỳ cuối tuần',
                'lines' => [
                    ['idx' => 0, 'sys' => 18000, 'act' => 18000, 'note' => 'Khớp sổ sách'],
                    ['idx' => 2, 'sys' => 7500, 'act' => 7200, 'note' => 'Thiếu 300g'],
                    ['idx' => 3, 'sys' => 32000, 'act' => 32000, 'note' => 'Khớp sổ sách'],
                    ['idx' => 6, 'sys' => 85000, 'act' => 85000, 'note' => 'Khớp sổ sách'],
                    ['idx' => 7, 'sys' => 4000, 'act' => 4150, 'note' => 'Thừa nhẹ 150g'],
                    ['idx' => 8, 'sys' => 160, 'act' => 160, 'note' => 'Khớp sổ sách'],
                ],
            ],
            [
                'code' => '04',
                'reason' => AdjustmentReason::CORRECTION->value,
                'status' => AdjustmentStatus::APPROVED->value,
                'days_ago' => 3,
                'note' => 'Sửa sai do nhập nhầm số lượng',
                'lines' => [
                    ['idx' => 4, 'sys' => 3100, 'act' => 2850, 'note' => 'Điều chỉnh cân lại'],
                ],
            ],
            [
                'code' => '05',
                'reason' => AdjustmentReason::STOCKTAKE->value,
                'status' => AdjustmentStatus::PENDING_APPROVAL->value,
                'days_ago' => 1,
                'note' => 'Phiếu kiểm kê đột xuất chờ quản lý duyệt',
                'lines' => [
                    ['idx' => 1, 'sys' => 4500, 'act' => 4250, 'note' => 'Chênh lệch 250g'],
                    ['idx' => 5, 'sys' => 180, 'act' => 180, 'note' => 'Khớp sổ sách'],
                ],
            ],
            [
                'code' => '06',
                'reason' => AdjustmentReason::OTHER->value,
                'status' => AdjustmentStatus::DRAFT->value,
                'days_ago' => 0,
                'note' => 'Bản nháp kiểm kê cuối ngày',
                'lines' => [
                    ['idx' => 8, 'sys' => 110, 'act' => 108, 'note' => 'Cần đếm lại kho lạnh'],
                ],
            ],
            [
                'code' => '07',
                'reason' => AdjustmentReason::DAMAGE->value,
                'status' => AdjustmentStatus::REJECTED->value,
                'days_ago' => 11,
                'note' => 'Từ chối do thiếu ảnh biên bản hủy',
                'lines' => [
                    ['idx' => 3, 'sys' => 28000, 'act' => 26500, 'note' => 'Chưa đủ chứng từ'],
                ],
            ],
        ];

        $movements = [];
        $scale = $whIndex === 0 ? 1.0 : 0.85;

        foreach ($docs as $doc) {
            $adjNo = self::ADJ_PREFIX.$branchTag.'-'.$doc['code'];
            $createdAt = now()->subDays($doc['days_ago'])->setTime(16, 0);
            $isApproved = $doc['status'] === AdjustmentStatus::APPROVED->value;
            $approvedAt = $isApproved ? $createdAt->copy()->addHours(2) : null;

            $adjId = (int) DB::table('stock_adjustments')->insertGetId([
                'warehouse_id' => $whId,
                'adjustment_no' => $adjNo,
                'reason' => $doc['reason'],
                'note' => $doc['note'],
                'status' => $doc['status'],
                'created_by' => $creatorId,
                'approved_by' => in_array($doc['status'], [AdjustmentStatus::APPROVED->value, AdjustmentStatus::REJECTED->value], true) ? $approverId : null,
                'approved_at' => $approvedAt,
                'created_at' => $createdAt,
                'updated_at' => $approvedAt ?? $createdAt,
            ]);

            foreach ($doc['lines'] as $lIdx => $line) {
                if (! isset($ingIds[$line['idx']])) {
                    continue;
                }
                $ingId = $ingIds[$line['idx']];
                $sysQty = round($line['sys'] * $scale, 3);
                $actQty = round($line['act'] * $scale, 3);
                $diff = round($actQty - $sysQty, 3);

                DB::table('stock_adjustment_items')->insert([
                    'adjustment_id' => $adjId,
                    'ingredient_id' => $ingId,
                    'system_qty' => $sysQty,
                    'actual_qty' => $actQty,
                    'note' => $line['note'],
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                if ($isApproved && abs($diff) > 0.0005) {
                    $movements[] = [
                        'key' => self::KEY_PREFIX.$branchTag.'-ADJ-'.$doc['code'].'-L'.$lIdx,
                        'ingredient_id' => $ingId,
                        'quantity' => $diff,
                        'unit_cost' => $avgCosts[$ingId] ?? 100.0,
                        'ref_id' => $adjId,
                        'created_at' => $approvedAt,
                        'note' => 'Điều chỉnh từ phiếu '.$adjNo,
                    ];
                }
            }
        }

        return $movements;
    }

    /**
     * Ghi nhận toàn bộ biến động kho (tồn đầu, nhập mua, trả hàng, xuất bán, hao hụt, điều chỉnh)
     * và cập nhật `stock_levels.quantity` đúng bằng tổng `stock_movements`.
     */
    private function seedMovementsAndSyncStockLevels(
        int $whId,
        string $branchTag,
        $ingredients,
        array $avgCosts,
        array $theoryMap,
        array $receivedMovements,
        array $adjustmentMovements,
        int $creatorId,
        int $whIndex
    ): void {
        // Hệ số lệch thực tế vs lý thuyết để R11 có cả Đạt (<5%), Cảnh báo (5-10%) và Vượt (>10%)
        $varianceFactorBySku = [
            'NL_BANH_PHO' => 1.03,     // +3% đạt
            'NL_THIT_BO_TAI' => 1.14,  // +14% vượt định mức
            'NL_THIT_BO_CHIN' => 1.08, // +8% cảnh báo
            'NL_HANH_LA' => 1.18,      // +18% vượt định mức
            'NL_QUAY' => 0.98,         // -2% đạt
            'NL_NUOC_DUNG' => 1.06,    // +6% cảnh báo
            'NL_TRA' => 0.92,          // -8% thấp hơn định mức
            'NL_NUOC_NGOT' => 1.01,    // +1% đạt
        ];

        // Mục tiêu tồn kho cuối kỳ theo min_stock để R2/R5 có đủ mã Bình thường / Sắp chạm / Dưới tối thiểu / Hết hàng
        $targetEndRatioBySku = [
            'NL_BANH_PHO' => 3.2,      // Bình thường
            'NL_THIT_BO_TAI' => 0.65,  // Dưới tối thiểu (R1/R2/R5 cảnh báo đỏ)
            'NL_THIT_BO_CHIN' => 1.12, // Sắp chạm ngưỡng (cảnh báo vàng)
            'NL_XUONG_BO' => 3.8,      // Bình thường
            'NL_HANH_LA' => 0.0,       // Hết hàng (cảnh báo đỏ)
            'NL_QUAY' => 0.70,         // Dưới tối thiểu (cảnh báo đỏ)
            'NL_NUOC_DUNG' => 4.2,     // Bình thường
            'NL_TRA' => 5.5,           // Bình thường
            'NL_NUOC_NGOT' => 2.6,     // Bình thường
        ];

        // 1. Nhóm purchase_in từ các đơn đã nhận
        $inSumByIng = [];
        foreach ($receivedMovements as $m) {
            DB::table('stock_movements')->insert([
                'warehouse_id' => $whId,
                'ingredient_id' => $m['ingredient_id'],
                'movement_type' => MovementType::PURCHASE_IN->value,
                'quantity' => $m['quantity'],
                'unit_cost' => $m['unit_cost'],
                'ref_type' => 'purchase_order',
                'ref_id' => $m['ref_id'],
                'idempotency_key' => $m['key'],
                'note' => $m['note'],
                'created_by' => $creatorId,
                'created_at' => $m['created_at'],
            ]);
            $ingId = (int) $m['ingredient_id'];
            $inSumByIng[$ingId] = ($inSumByIng[$ingId] ?? 0.0) + (float) $m['quantity'];
        }

        // 2. Nhóm adjust từ các phiếu kiểm kê đã duyệt
        $adjSumByIng = [];
        foreach ($adjustmentMovements as $m) {
            DB::table('stock_movements')->insert([
                'warehouse_id' => $whId,
                'ingredient_id' => $m['ingredient_id'],
                'movement_type' => MovementType::ADJUST->value,
                'quantity' => $m['quantity'],
                'unit_cost' => $m['unit_cost'],
                'ref_type' => 'stock_adjustment',
                'ref_id' => $m['ref_id'],
                'idempotency_key' => $m['key'],
                'note' => $m['note'],
                'created_by' => $creatorId,
                'created_at' => $m['created_at'],
            ]);
            $ingId = (int) $m['ingredient_id'];
            $adjSumByIng[$ingId] = ($adjSumByIng[$ingId] ?? 0.0) + (float) $m['quantity'];
        }

        // 3. Nhóm sale_out, waste, sale_return và tồn đầu kỳ (trước 30 ngày) cho từng nguyên liệu
        $existingMovSum = DB::table('stock_movements')
            ->where('warehouse_id', $whId)
            ->where(function ($q) {
                $q->whereNull('idempotency_key')
                    ->orWhere('idempotency_key', 'not like', self::KEY_PREFIX.'%');
            })
            ->selectRaw('ingredient_id, SUM(quantity) as s')
            ->groupBy('ingredient_id')
            ->pluck('s', 'ingredient_id');

        foreach ($ingredients as $ing) {
            $ingId = (int) $ing->id;
            $sku = (string) $ing->sku;
            $cost = $avgCosts[$ingId] ?? 100.0;
            $minStock = (float) $ing->min_stock;

            $theory = (float) ($theoryMap[$ingId] ?? 0.0);
            $actualOutTotal = $theory > 0
                ? round($theory * ($varianceFactorBySku[$sku] ?? 1.02), 3)
                : round(max($minStock * 0.6, 50), 3);

            // Chia xuất bán thành 10 mốc trong 30 ngày (bao gồm 7 ngày gần nhất cho R2)
            $saleOutChunks = [
                28 => 0.12, 24 => 0.11, 20 => 0.10, 16 => 0.11, 12 => 0.10,
                9 => 0.10, 6 => 0.10, 4 => 0.09, 2 => 0.09, 0 => 0.08,
            ];
            $saleOutTotal = 0.0;
            foreach ($saleOutChunks as $daysAgo => $ratio) {
                $chunkQty = round($actualOutTotal * $ratio, 3);
                if ($chunkQty <= 0) {
                    continue;
                }
                DB::table('stock_movements')->insert([
                    'warehouse_id' => $whId,
                    'ingredient_id' => $ingId,
                    'movement_type' => MovementType::SALE_OUT->value,
                    'quantity' => -$chunkQty,
                    'unit_cost' => $cost,
                    'ref_type' => 'order_item',
                    'ref_id' => null,
                    'idempotency_key' => self::KEY_PREFIX.$branchTag.'-SALE-I'.$ingId.'-D'.$daysAgo,
                    'note' => 'Xuất bán tổng hợp ngày -'.$daysAgo,
                    'created_by' => $creatorId,
                    'created_at' => now()->subDays($daysAgo)->setTime(19, 30),
                ]);
                $saleOutTotal += $chunkQty;
            }

            // Hao hụt (waste) 3 mốc trong 30 ngày để R7 có xu hướng theo ngày
            $wasteTotal = 0.0;
            $wasteRate = in_array($sku, ['NL_THIT_BO_TAI', 'NL_HANH_LA', 'NL_BANH_PHO', 'NL_QUAY'], true) ? 0.045 : 0.015;
            foreach ([22, 11, 3] as $wDay) {
                $wQty = round($actualOutTotal * $wasteRate / 3, 3);
                if ($wQty <= 0) {
                    continue;
                }
                DB::table('stock_movements')->insert([
                    'warehouse_id' => $whId,
                    'ingredient_id' => $ingId,
                    'movement_type' => MovementType::WASTE->value,
                    'quantity' => -$wQty,
                    'unit_cost' => $cost,
                    'ref_type' => null,
                    'ref_id' => null,
                    'idempotency_key' => self::KEY_PREFIX.$branchTag.'-WASTE-I'.$ingId.'-D'.$wDay,
                    'note' => 'Hao hụt sơ chế / bảo quản',
                    'created_by' => $creatorId,
                    'created_at' => now()->subDays($wDay)->setTime(21, 0),
                ]);
                $wasteTotal += $wQty;
            }

            // Trả hàng bán (sale_return) để R4 Waterfall đầy đủ
            $retTotal = 0.0;
            if (in_array($sku, ['NL_BANH_PHO', 'NL_NUOC_NGOT', 'NL_QUAY'], true)) {
                $retQty = round(max($minStock * 0.03, 1), 3);
                DB::table('stock_movements')->insert([
                    'warehouse_id' => $whId,
                    'ingredient_id' => $ingId,
                    'movement_type' => MovementType::SALE_RETURN->value,
                    'quantity' => $retQty,
                    'unit_cost' => $cost,
                    'ref_type' => 'order_item',
                    'ref_id' => null,
                    'idempotency_key' => self::KEY_PREFIX.$branchTag.'-RET-I'.$ingId,
                    'note' => 'Hoàn nhập do khách hủy món chưa chế biến',
                    'created_by' => $creatorId,
                    'created_at' => now()->subDays(8)->setTime(14, 15),
                ]);
                $retTotal = $retQty;
            }

            // Tính tồn đầu kỳ (trước 30 ngày) để tổng toàn bộ sổ khớp với mức tồn mục tiêu
            $ratio = $targetEndRatioBySku[$sku] ?? 2.5;
            // Biến tấu nhẹ giữa 2 chi nhánh để biểu đồ tồn theo kho không giống hệt nhau
            if ($whIndex === 1 && $ratio > 0) {
                $ratio *= 0.85;
            }
            $targetQty = round($minStock * $ratio, 3);
            $netSoFar = (float) ($existingMovSum[$ingId] ?? 0)
                + ($inSumByIng[$ingId] ?? 0.0)
                + ($adjSumByIng[$ingId] ?? 0.0)
                + $retTotal
                - $saleOutTotal
                - $wasteTotal;

            $openingQty = round($targetQty - $netSoFar, 3);
            if ($openingQty > 0) {
                DB::table('stock_movements')->insert([
                    'warehouse_id' => $whId,
                    'ingredient_id' => $ingId,
                    'movement_type' => MovementType::PURCHASE_IN->value,
                    'quantity' => $openingQty,
                    'unit_cost' => $cost,
                    'ref_type' => null,
                    'ref_id' => null,
                    'idempotency_key' => self::KEY_PREFIX.$branchTag.'-OPEN-I'.$ingId,
                    'note' => 'Tồn đầu kỳ chuyển sang',
                    'created_by' => $creatorId,
                    'created_at' => now()->subDays(35)->setTime(8, 0),
                ]);
            }

            // Đồng bộ tuyệt đối stock_levels.quantity = SUM(stock_movements.quantity)
            $finalQty = (float) DB::table('stock_movements')
                ->where('warehouse_id', $whId)
                ->where('ingredient_id', $ingId)
                ->sum('quantity');

            DB::table('stock_levels')->updateOrInsert(
                ['warehouse_id' => $whId, 'ingredient_id' => $ingId],
                [
                    'quantity' => round($finalQty, 3),
                    'avg_cost' => round($cost, 2),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    /**
     * Tạo các lô hàng active với hạn dùng trải đều 4 nhóm cho R1 & R3 (FEFO).
     */
    private function seedStockBatches(
        int $whId,
        string $branchTag,
        array $supplierIds,
        $ingredients,
        array $avgCosts,
        int $creatorId,
        int $whIndex
    ): void {
        $ingIds = $ingredients->keys()->map(fn ($v) => (int) $v)->values()->all();
        $batchSpecs = [
            // Đã hết hạn (< 0 ngày)
            ['code' => '01', 'idx' => 4, 'sup' => 2, 'qty' => 850, 'exp_days' => -3, 'imp_days' => -8, 'note' => 'Cần tiêu hủy ngay'],
            ['code' => '02', 'idx' => 5, 'sup' => 3, 'qty' => 35, 'exp_days' => -1, 'imp_days' => -5, 'note' => 'Quá hạn 1 ngày'],

            // ≤ 3 ngày (0..3)
            ['code' => '03', 'idx' => 1, 'sup' => 1, 'qty' => 1200, 'exp_days' => 0, 'imp_days' => -4, 'note' => 'Dùng trong hôm nay'],
            ['code' => '04', 'idx' => 0, 'sup' => 0, 'qty' => 4500, 'exp_days' => 1, 'imp_days' => -3, 'note' => 'Ưu tiên FEFO'],
            ['code' => '05', 'idx' => 2, 'sup' => 1, 'qty' => 1800, 'exp_days' => 2, 'imp_days' => -3, 'note' => 'Ưu tiên ca sáng'],
            ['code' => '06', 'idx' => 6, 'sup' => 0, 'qty' => 18000, 'exp_days' => 3, 'imp_days' => -2, 'note' => 'Bảo quản lạnh'],

            // ≤ 7 ngày (4..7)
            ['code' => '07', 'idx' => 0, 'sup' => 3, 'qty' => 6000, 'exp_days' => 4, 'imp_days' => -2, 'note' => 'Theo dõi hạn'],
            ['code' => '08', 'idx' => 1, 'sup' => 1, 'qty' => 950, 'exp_days' => 5, 'imp_days' => -1, 'note' => 'Kho mát ngăn 2'],
            ['code' => '09', 'idx' => 5, 'sup' => 3, 'qty' => 45, 'exp_days' => 6, 'imp_days' => -1, 'note' => 'Túi kín khí'],
            ['code' => '10', 'idx' => 3, 'sup' => 0, 'qty' => 9500, 'exp_days' => 7, 'imp_days' => -2, 'note' => 'Tủ đông'],

            // > 7 ngày
            ['code' => '11', 'idx' => 2, 'sup' => 1, 'qty' => 2200, 'exp_days' => 10, 'imp_days' => -1, 'note' => 'Hút chân không'],
            ['code' => '12', 'idx' => 3, 'sup' => 0, 'qty' => 18000, 'exp_days' => 12, 'imp_days' => -2, 'note' => 'Kho đông sâu'],
            ['code' => '13', 'idx' => 6, 'sup' => 0, 'qty' => 42000, 'exp_days' => 18, 'imp_days' => -1, 'note' => 'Lô mới nhập'],
            ['code' => '14', 'idx' => 7, 'sup' => 4, 'qty' => 2600, 'exp_days' => 60, 'imp_days' => -5, 'note' => 'Kho khô'],
            ['code' => '15', 'idx' => 8, 'sup' => 4, 'qty' => 130, 'exp_days' => 90, 'imp_days' => -5, 'note' => 'Kho đồ uống'],
        ];

        $scale = $whIndex === 0 ? 1.0 : 0.78;
        foreach ($batchSpecs as $spec) {
            if (! isset($ingIds[$spec['idx']])) {
                continue;
            }
            $ingId = $ingIds[$spec['idx']];
            $qty = round($spec['qty'] * $scale, 3);
            $impDate = now()->addDays($spec['imp_days'])->toDateString();
            $expDate = now()->addDays($spec['exp_days'])->toDateString();

            DB::table('stock_batches')->insert([
                'batch_code' => self::LOT_PREFIX.$branchTag.'-'.$spec['code'],
                'warehouse_id' => $whId,
                'ingredient_id' => $ingId,
                'purchase_order_id' => null,
                'supplier_id' => $supplierIds[$spec['sup'] % count($supplierIds)],
                'initial_quantity' => round($qty * 1.25, 3),
                'current_quantity' => $qty,
                'unit_cost' => round($avgCosts[$ingId] ?? 100.0, 2),
                'import_date' => $impDate,
                'expiry_date' => $expDate,
                'status' => StockBatchStatus::ACTIVE->value,
                'note' => $spec['note'],
                'created_by' => $creatorId,
                'created_at' => now()->addDays($spec['imp_days']),
                'updated_at' => now(),
            ]);
        }
    }
}
