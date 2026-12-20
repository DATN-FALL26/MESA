<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreSupplierRequest;
use App\Http\Requests\Inventory\UpdateSupplierRequest;
use App\Http\Resources\Inventory\SupplierResource;
use App\Models\Supplier;
use App\Repositories\Contracts\SupplierRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierController extends Controller
{
    public function __construct(
        protected SupplierRepositoryInterface $supplierRepository
    ) {}

    /**
     * Danh sách nhà cung cấp có phân trang và tìm kiếm.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 15);
        $filters = $request->only(['search', 'is_active']);

        $suppliers = $this->supplierRepository->paginate($filters, $perPage);

        return SupplierResource::collection($suppliers);
    }

    /**
     * Danh sách toàn bộ nhà cung cấp đang hoạt động (dùng cho PO / Dropdown).
     */
    public function active(): AnonymousResourceCollection
    {
        $suppliers = $this->supplierRepository->getActiveSuppliers();

        return SupplierResource::collection($suppliers);
    }

    /**
     * Hợp đồng đang hiệu lực của NCC (theo chi nhánh) kèm giá cam kết, dùng để điền đơn giá khi lập PO.
     */
    public function activeContract(Request $request, Supplier $supplier): JsonResponse
    {
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $contract = $supplier->activeContract($branchId);

        if ($contract === null) {
            return response()->json(['data' => null]);
        }

        return response()->json(['data' => [
            'id' => $contract->id,
            'contract_no' => $contract->contract_no,
            'items' => $contract->items()->get(['ingredient_id', 'unit_price'])
                ->map(fn ($i) => ['ingredient_id' => (int) $i->ingredient_id, 'unit_price' => (float) $i->unit_price])
                ->values(),
        ]]);
    }

    /**
     * Thêm mới nhà cung cấp.
     */
    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $supplier = $this->supplierRepository->create($request->validated());

        return (new SupplierResource($supplier))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Chi tiết nhà cung cấp.
     */
    public function show(Supplier $supplier): SupplierResource
    {
        return new SupplierResource($supplier);
    }

    /**
     * Cập nhật thông tin nhà cung cấp.
     */
    public function update(UpdateSupplierRequest $request, Supplier $supplier): SupplierResource
    {
        $updated = $this->supplierRepository->update($supplier, $request->validated());

        return new SupplierResource($updated);
    }

    /**
     * Xóa nhà cung cấp (chặn xóa nếu đã có đơn mua hàng PO).
     */
    public function destroy(Supplier $supplier): JsonResponse
    {
        if ($this->supplierRepository->hasPurchaseOrders($supplier->id)) {
            return response()->json([
                'message' => 'Không thể xóa nhà cung cấp đã có đơn mua hàng (Purchase Order) liên quan.',
            ], 422);
        }

        $this->supplierRepository->delete($supplier);

        return response()->json([
            'message' => 'Đã xóa nhà cung cấp thành công.',
        ]);
    }
}
