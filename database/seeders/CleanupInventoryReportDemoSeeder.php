<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CleanupInventoryReportDemoSeeder – Dọn dữ liệu mẫu do InventoryReportDemoSeeder tạo ra.
 *
 * Chỉ xóa các bản ghi có tiền tố cố định (`IRPT-`, `LOT-IRPT-`, `KK-IRPT-`, `PO-IRPT-`),
 * các nhà cung cấp demo không còn được tham chiếu, và đồng bộ lại `stock_levels.quantity`
 * theo tổng `stock_movements` còn lại.
 *
 * Lưu ý: Không xóa `daily_sales_summary` / `daily_item_sales` vì seeder cũ dùng updateOrInsert
 * không có tiền tố riêng để phân biệt với dữ liệu thật.
 *
 * Chạy: php artisan db:seed --class=CleanupInventoryReportDemoSeeder
 */
class CleanupInventoryReportDemoSeeder extends Seeder
{
    private const KEY_PREFIX = 'IRPT-';

    private const PO_PREFIX = 'PO-IRPT-';

    private const ADJ_PREFIX = 'KK-IRPT-';

    private const LOT_PREFIX = 'LOT-IRPT-';

    /** @var array<int, string> */
    private const DEMO_SUPPLIER_NAMES = [
        'Công ty Thực phẩm Sạch Ba Vì',
        'NPP Thịt Bò Tươi Minh Phát',
        'HTX Rau Sạch & Gia Vị Đà Lạt',
        'Xưởng Bánh Phở & Quẩy Gia Truyền',
        'Công ty Đồ Uống & Trà Việt',
    ];

    public function run(): void
    {
        $stats = [
            'stock_movements' => 0,
            'stock_batches' => 0,
            'stock_adjustment_items' => 0,
            'stock_adjustments' => 0,
            'purchase_order_items' => 0,
            'purchase_orders' => 0,
            'suppliers' => 0,
            'stock_levels_synced' => 0,
        ];

        DB::transaction(function () use (&$stats): void {
            // Lưu lại các cặp (warehouse_id, ingredient_id) bị ảnh hưởng để đồng bộ stock_levels sau khi xóa
            $affectedPairs = DB::table('stock_movements')
                ->where('idempotency_key', 'like', self::KEY_PREFIX.'%')
                ->select('warehouse_id', 'ingredient_id')
                ->distinct()
                ->get();

            $stats['stock_movements'] = DB::table('stock_movements')
                ->where('idempotency_key', 'like', self::KEY_PREFIX.'%')
                ->delete();

            $stats['stock_batches'] = DB::table('stock_batches')
                ->where('batch_code', 'like', self::LOT_PREFIX.'%')
                ->delete();

            $oldAdjIds = DB::table('stock_adjustments')
                ->where('adjustment_no', 'like', self::ADJ_PREFIX.'%')
                ->pluck('id')
                ->all();
            if (! empty($oldAdjIds)) {
                $stats['stock_adjustment_items'] = DB::table('stock_adjustment_items')
                    ->whereIn('adjustment_id', $oldAdjIds)
                    ->delete();
                $stats['stock_adjustments'] = DB::table('stock_adjustments')
                    ->whereIn('id', $oldAdjIds)
                    ->delete();
            }

            $oldPoIds = DB::table('purchase_orders')
                ->where('po_no', 'like', self::PO_PREFIX.'%')
                ->pluck('id')
                ->all();
            if (! empty($oldPoIds)) {
                $stats['purchase_order_items'] = DB::table('purchase_order_items')
                    ->whereIn('purchase_order_id', $oldPoIds)
                    ->delete();
                $stats['purchase_orders'] = DB::table('purchase_orders')
                    ->whereIn('id', $oldPoIds)
                    ->delete();
            }

            // Chỉ xóa nhà cung cấp demo nếu không còn bản ghi nào tham chiếu
            $stats['suppliers'] = $this->deleteUnusedDemoSuppliers();

            // Đồng bộ lại stock_levels.quantity = SUM(stock_movements.quantity) cho các cặp bị ảnh hưởng
            foreach ($affectedPairs as $pair) {
                $remainingQty = (float) DB::table('stock_movements')
                    ->where('warehouse_id', $pair->warehouse_id)
                    ->where('ingredient_id', $pair->ingredient_id)
                    ->sum('quantity');

                $updated = DB::table('stock_levels')
                    ->where('warehouse_id', $pair->warehouse_id)
                    ->where('ingredient_id', $pair->ingredient_id)
                    ->update([
                        'quantity' => round($remainingQty, 3),
                        'updated_at' => now(),
                    ]);

                if ($updated > 0) {
                    $stats['stock_levels_synced']++;
                }
            }
        });

        $this->command?->info('Đã dọn dữ liệu mẫu của InventoryReportDemoSeeder:');
        $this->command?->line("- stock_movements: {$stats['stock_movements']}");
        $this->command?->line("- stock_batches: {$stats['stock_batches']}");
        $this->command?->line("- stock_adjustment_items: {$stats['stock_adjustment_items']}");
        $this->command?->line("- stock_adjustments: {$stats['stock_adjustments']}");
        $this->command?->line("- purchase_order_items: {$stats['purchase_order_items']}");
        $this->command?->line("- purchase_orders: {$stats['purchase_orders']}");
        $this->command?->line("- suppliers (không còn tham chiếu): {$stats['suppliers']}");
        $this->command?->line("- stock_levels đã đồng bộ lại: {$stats['stock_levels_synced']}");
        $this->command?->warn('Lưu ý: daily_sales_summary và daily_item_sales không được xóa tự động vì không có tiền tố phân biệt với dữ liệu thật.');
    }

    private function deleteUnusedDemoSuppliers(): int
    {
        $demoSupplierIds = DB::table('suppliers')
            ->whereIn('name', self::DEMO_SUPPLIER_NAMES)
            ->pluck('id')
            ->all();

        if (empty($demoSupplierIds)) {
            return 0;
        }

        $usedIds = collect();

        foreach (['purchase_orders', 'stock_batches', 'supplier_documents', 'supplier_contracts'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $ids = DB::table($table)
                ->whereIn('supplier_id', $demoSupplierIds)
                ->distinct()
                ->pluck('supplier_id');

            $usedIds = $usedIds->merge($ids);
        }

        $deletableIds = array_values(array_diff($demoSupplierIds, $usedIds->unique()->all()));

        if (empty($deletableIds)) {
            return 0;
        }

        return DB::table('suppliers')->whereIn('id', $deletableIds)->delete();
    }
}
