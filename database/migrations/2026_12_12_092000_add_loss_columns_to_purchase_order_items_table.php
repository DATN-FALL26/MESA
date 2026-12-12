<?php

declare(strict_types=1);

use App\Helpers\ConstantHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS)) {
            return;
        }

        Schema::table(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS, function (Blueprint $table) {
            if (! Schema::hasColumn(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS, 'loss_qty')) {
                $table->decimal('loss_qty', 15, 3)->default(0)->after('received_qty')->comment('Số lượng hao hụt khi nhập / sơ chế');
            }
            if (! Schema::hasColumn(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS, 'net_received_qty')) {
                $table->decimal('net_received_qty', 15, 3)->default(0)->after('loss_qty')->comment('Số lượng thực nhập kho sử dụng được (received_qty - loss_qty)');
            }
            if (! Schema::hasColumn(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS, 'loss_rate')) {
                $table->decimal('loss_rate', 5, 2)->default(0)->after('net_received_qty')->comment('Tỷ lệ hao hụt (%)');
            }
            if (! Schema::hasColumn(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS, 'loss_note')) {
                $table->string('loss_note', 255)->nullable()->after('loss_rate')->comment('Ghi chú lý do hao hụt');
            }
        });

        // Đồng bộ dữ liệu cũ: các dòng đã nhận hàng trước đó có net_received_qty = received_qty
        DB::table(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS)
            ->where('received_qty', '>', 0)
            ->where('net_received_qty', 0)
            ->where('loss_qty', 0)
            ->update([
                'net_received_qty' => DB::raw('received_qty'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS)) {
            return;
        }

        Schema::table(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS, function (Blueprint $table) {
            $columns = array_filter(
                ['loss_note', 'loss_rate', 'net_received_qty', 'loss_qty'],
                fn (string $col) => Schema::hasColumn(ConstantHelper::TABLE_PURCHASE_ORDER_ITEMS, $col)
            );
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
