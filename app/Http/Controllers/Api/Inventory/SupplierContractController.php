<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Inventory;

use App\Enums\ContractPricePolicy;
use App\Enums\SupplierContractStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreSupplierContractRequest;
use App\Http\Requests\Inventory\UpdateSupplierContractRequest;
use App\Http\Resources\Inventory\SupplierContractResource;
use App\Models\Supplier;
use App\Models\SupplierContract;
use App\Repositories\Contracts\SupplierContractRepositoryInterface;
use App\Services\Inventory\SupplierContractService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierContractController extends Controller
{
    public function __construct(
        protected SupplierContractRepositoryInterface $contractRepository,
        protected SupplierContractService $contractService
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 15);
        $filters = $request->only([
            'search',
            'supplier_id',
            'branch_id',
            'status',
            'price_lock_policy',
            'expiring_only',
            'expiring_days',
        ]);

        $contracts = $this->contractRepository->paginate($filters, $perPage);

        return SupplierContractResource::collection($contracts);
    }

    public function store(StoreSupplierContractRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $items = $validated['items'] ?? [];
        unset($validated['items'], $validated['file']);

        $contract = $this->contractService->create(
            $validated,
            $items,
            (int) auth()->id(),
            $request->file('file')
        );

        return (new SupplierContractResource($contract))
            ->response()
            ->setStatusCode(201);
    }

    public function show(SupplierContract $contract): JsonResponse
    {
        $detailed = $this->contractRepository->findById($contract->id) ?? $contract;
        $compliance = $this->contractService->buildComplianceSummary($detailed);

        return response()->json([
            'data' => (new SupplierContractResource($detailed))->resolve(),
            'compliance' => $compliance,
        ]);
    }

    public function update(UpdateSupplierContractRequest $request, SupplierContract $contract): SupplierContractResource
    {
        $validated = $request->validated();
        $hasItems = array_key_exists('items', $validated);
        $items = $hasItems ? $validated['items'] : null;
        unset($validated['items'], $validated['file']);

        $updated = $this->contractService->update(
            $contract,
            $validated,
            $items,
            $request->file('file')
        );

        return new SupplierContractResource($updated);
    }

    public function destroy(SupplierContract $contract): JsonResponse
    {
        $this->contractService->delete($contract);

        return response()->json([
            'message' => 'Đã xóa hợp đồng nhà cung cấp thành công.',
        ]);
    }

    public function activate(SupplierContract $contract): SupplierContractResource
    {
        $updated = $this->contractService->activate($contract, (int) auth()->id());

        return new SupplierContractResource($updated);
    }

    public function suspend(SupplierContract $contract): SupplierContractResource
    {
        $updated = $this->contractService->suspend($contract);

        return new SupplierContractResource($updated);
    }

    public function terminate(Request $request, SupplierContract $contract): SupplierContractResource
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->contractService->terminate($contract, $request->input('reason'));

        return new SupplierContractResource($updated);
    }

    public function checkCompliance(Request $request, SupplierContract $contract): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $result = $this->contractService->checkPurchaseOrderCompliance($contract, $validated['items']);

        return response()->json([
            'data' => $result,
        ]);
    }

    public function activeBySupplier(Request $request, Supplier $supplier): AnonymousResourceCollection
    {
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $contracts = $this->contractRepository->getActiveBySupplier($supplier->id, $branchId);

        return SupplierContractResource::collection($contracts);
    }

    public function expiring(Request $request): AnonymousResourceCollection
    {
        $days = (int) $request->input('days', 30);
        $contracts = $this->contractRepository->getExpiringOrExpired($days);

        return SupplierContractResource::collection($contracts);
    }

    public function meta(): JsonResponse
    {
        return response()->json([
            'data' => [
                'statuses' => SupplierContractStatus::options(),
                'price_policies' => ContractPricePolicy::options(),
            ],
        ]);
    }
}
