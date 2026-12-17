<?php

declare(strict_types=1);

use App\Helpers\ConstantHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(ConstantHelper::TABLE_SUPPLIER_CONTRACTS, function (Blueprint $table) {
            $table->id()->comment('Mã định danh hợp đồng nhà cung cấp');
            $table->string('contract_no', 60)->unique()->comment('Số hiệu hợp đồng (VD: HD-2026-0001)');
            $table->foreignId('supplier_id')->constrained(ConstantHelper::TABLE_SUPPLIERS)->restrictOnDelete()->comment('Nhà cung cấp');
            $table->foreignId('branch_id')->nullable()->constrained(ConstantHelper::TABLE_BRANCHES)->nullOnDelete()->comment('Chi nhánh áp dụng (null = toàn chuỗi)');
            $table->string('title', 255)->comment('Tên/Tiêu đề hợp đồng');
            $table->string('status', 30)->default('draft')->comment('Trạng thái hợp đồng (draft, active, suspended, expired, terminated)');
            $table->date('signed_date')->nullable()->comment('Ngày ký kết');
            $table->date('start_date')->comment('Ngày bắt đầu hiệu lực');
            $table->date('end_date')->comment('Ngày kết thúc hiệu lực');
            $table->boolean('auto_renew')->default(false)->comment('Tự động gia hạn khi hết hạn');
            $table->unsignedSmallInteger('renewal_notice_days')->default(30)->comment('Số ngày thông báo trước khi hết hạn/gia hạn');
            $table->string('price_lock_policy', 30)->default('fixed')->comment('Chính sách bình ổn giá (fixed, tolerance, ceiling)');
            $table->decimal('default_price_tolerance_pct', 5, 2)->default(0.00)->comment('Biên độ dao động giá mặc định (%)');
            $table->string('payment_terms', 255)->nullable()->comment('Điều khoản thanh toán / công nợ');
            $table->string('delivery_schedule', 255)->nullable()->comment('Lịch giao hàng cam kết');
            $table->unsignedSmallInteger('delivery_lead_time_days')->default(1)->comment('Thời gian giao hàng cam kết (ngày)');
            $table->text('quality_terms')->nullable()->comment('Cam kết chất lượng & ATVSTP');
            $table->text('quantity_terms')->nullable()->comment('Cam kết số lượng & dự phòng nguồn cung');
            $table->text('penalty_terms')->nullable()->comment('Điều khoản phạt vi phạm giá / chất lượng / giao trễ');
            $table->text('notes')->nullable()->comment('Ghi chú bổ sung');
            $table->string('file_path', 500)->nullable()->comment('Đường dẫn file hợp đồng đã ký');
            $table->string('file_name', 255)->nullable()->comment('Tên file gốc');
            $table->unsignedBigInteger('file_size')->nullable()->comment('Kích thước file (bytes)');
            $table->string('mime_type', 100)->nullable()->comment('MIME type của file');
            $table->foreignId('created_by')->nullable()->constrained(ConstantHelper::TABLE_USERS)->nullOnDelete()->comment('Người tạo hợp đồng');
            $table->foreignId('approved_by')->nullable()->constrained(ConstantHelper::TABLE_USERS)->nullOnDelete()->comment('Người kích hoạt/duyệt hợp đồng');
            $table->dateTime('approved_at')->nullable()->comment('Thời điểm duyệt/kích hoạt');
            $table->dateTime('created_at')->nullable()->comment('Thời điểm tạo');
            $table->dateTime('updated_at')->nullable()->comment('Thời điểm cập nhật');

            $table->index(['supplier_id', 'status'], 'idx_supplier_contracts_sup_status');
            $table->index(['start_date', 'end_date'], 'idx_supplier_contracts_dates');
            $table->index('end_date', 'idx_supplier_contracts_end_date');
        });

        Schema::create(ConstantHelper::TABLE_SUPPLIER_CONTRACT_ITEMS, function (Blueprint $table) {
            $table->id()->comment('Mã dòng điều khoản nguyên liệu trong hợp đồng');
            $table->foreignId('supplier_contract_id')->constrained(ConstantHelper::TABLE_SUPPLIER_CONTRACTS)->cascadeOnDelete()->comment('Hợp đồng liên kết');
            $table->foreignId('ingredient_id')->constrained(ConstantHelper::TABLE_INGREDIENTS)->restrictOnDelete()->comment('Nguyên vật liệu');
            $table->string('unit', 30)->nullable()->comment('Đơn vị tính theo hợp đồng');
            $table->decimal('unit_price', 14, 2)->comment('Đơn giá cam kết bình ổn');
            $table->decimal('min_unit_price', 14, 2)->nullable()->comment('Giá sàn cam kết');
            $table->decimal('max_unit_price', 14, 2)->nullable()->comment('Giá trần cam kết');
            $table->decimal('price_tolerance_pct', 5, 2)->default(0.00)->comment('Biên độ dao động giá cho phép (%)');
            $table->decimal('min_order_qty', 14, 3)->nullable()->comment('Số lượng đặt tối thiểu mỗi PO');
            $table->decimal('max_order_qty', 14, 3)->nullable()->comment('Số lượng đặt tối đa mỗi PO');
            $table->decimal('committed_qty', 14, 3)->nullable()->comment('Tổng sản lượng cam kết trong kỳ hợp đồng');
            $table->string('quality_standard', 500)->nullable()->comment('Tiêu chuẩn chất lượng riêng (nhiệt độ, độ tươi, COA...)');
            $table->decimal('max_defect_rate_pct', 5, 2)->nullable()->comment('Tỷ lệ lỗi/hao hụt tối đa cho phép (%)');
            $table->string('origin_requirement', 255)->nullable()->comment('Yêu cầu nguồn gốc / xuất xứ');
            $table->text('notes')->nullable()->comment('Ghi chú dòng mặt hàng');
            $table->dateTime('created_at')->nullable()->comment('Thời điểm tạo');
            $table->dateTime('updated_at')->nullable()->comment('Thời điểm cập nhật');

            $table->unique(['supplier_contract_id', 'ingredient_id'], 'uq_contract_ingredient');
            $table->index('ingredient_id', 'idx_contract_items_ingredient');
        });

        Schema::table(ConstantHelper::TABLE_PURCHASE_ORDERS, function (Blueprint $table) {
            $table->foreignId('supplier_contract_id')
                ->nullable()
                ->after('supplier_id')
                ->constrained(ConstantHelper::TABLE_SUPPLIER_CONTRACTS)
                ->nullOnDelete()
                ->comment('Hợp đồng nhà cung cấp áp dụng');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement(sprintf("ALTER TABLE `%s` COMMENT = 'Hợp đồng ký kết nhà cung cấp (bình ổn giá, chất lượng, số lượng)'", ConstantHelper::TABLE_SUPPLIER_CONTRACTS));
            DB::statement(sprintf("ALTER TABLE `%s` COMMENT = 'Chi tiết điều khoản giá, số lượng, chất lượng theo nguyên liệu trong hợp đồng NCC'", ConstantHelper::TABLE_SUPPLIER_CONTRACT_ITEMS));
        }
    }

    public function down(): void
    {
        Schema::table(ConstantHelper::TABLE_PURCHASE_ORDERS, function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_contract_id');
        });

        Schema::dropIfExists(ConstantHelper::TABLE_SUPPLIER_CONTRACT_ITEMS);
        Schema::dropIfExists(ConstantHelper::TABLE_SUPPLIER_CONTRACTS);
    }
};
