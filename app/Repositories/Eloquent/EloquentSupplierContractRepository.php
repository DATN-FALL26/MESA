<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\SupplierContractStatus;
use App\Models\SupplierContract;
use App\Repositories\Contracts\SupplierContractRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentSupplierContractRepository implements SupplierContractRepositoryInterface
{
    /**
     * @param array<string, mixed> $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = SupplierContract::query()
            ->with(['supplier:id,name,contact,phone', 'branch:id,name', 'creator:id,full_name', 'approver:id,full_name'])
            ->withCount(['items', 'purchaseOrders']);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($sub) use ($search) {
                $sub->where('contract_no', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('supplier', function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if (! empty($filters['supplier_id'])) {
            $query->where('supplier_id', (int) $filters['supplier_id']);
        }

        if (! empty($filters['branch_id'])) {
            $branchId = (int) $filters['branch_id'];
            $query->where(function ($sub) use ($branchId) {
                $sub->where('branch_id', $branchId)->orWhereNull('branch_id');
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['price_lock_policy'])) {
            $query->where('price_lock_policy', (string) $filters['price_lock_policy']);
        }

        if (! empty($filters['expiring_only'])) {
            $days = (int) ($filters['expiring_days'] ?? 30);
            $query->where('status', SupplierContractStatus::ACTIVE)
                ->whereDate('end_date', '<=', now()->addDays($days)->toDateString());
        }

        return $query
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'draft' THEN 1 WHEN status = 'suspended' THEN 2 ELSE 3 END")
            ->orderBy('end_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findById(int $id): ?SupplierContract
    {
        return SupplierContract::query()
            ->with([
                'supplier:id,name,contact,phone,address,is_active',
                'branch:id,name',
                'creator:id,full_name',
                'approver:id,full_name',
                'items.ingredient:id,sku,name,base_uom,is_active',
                'purchaseOrders' => function ($query) {
                    $query->with(['items.ingredient:id,name,base_uom', 'warehouse:id,name'])
                        ->orderByDesc('id')
                        ->limit(50);
                },
            ])
            ->find($id);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $items
     */
    public function create(array $data, array $items = []): SupplierContract
    {
        return DB::transaction(function () use ($data, $items): SupplierContract {
            $contract = SupplierContract::query()->create($data);

            foreach ($items as $item) {
                $contract->items()->create($item);
            }

            return $contract->load(['supplier:id,name,contact,phone', 'branch:id,name', 'items.ingredient:id,sku,name,base_uom']);
        });
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>>|null $items
     */
    public function update(SupplierContract $contract, array $data, ?array $items = null): SupplierContract
    {
        return DB::transaction(function () use ($contract, $data, $items): SupplierContract {
            $contract->update($data);

            if ($items !== null) {
                $contract->items()->delete();
                foreach ($items as $item) {
                    $contract->items()->create($item);
                }
            }

            return $contract->load(['supplier:id,name,contact,phone', 'branch:id,name', 'items.ingredient:id,sku,name,base_uom']);
        });
    }

    public function delete(SupplierContract $contract): bool
    {
        return (bool) $contract->delete();
    }

    /**
     * @return Collection<int, SupplierContract>
     */
    public function getActiveBySupplier(int $supplierId, ?int $branchId = null): Collection
    {
        $today = now()->toDateString();

        return SupplierContract::query()
            ->with(['items.ingredient:id,sku,name,base_uom', 'branch:id,name'])
            ->where('supplier_id', $supplierId)
            ->where('status', SupplierContractStatus::ACTIVE)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->when($branchId !== null, function ($query) use ($branchId) {
                $query->where(function ($sub) use ($branchId) {
                    $sub->where('branch_id', $branchId)->orWhereNull('branch_id');
                })->orderByRaw('CASE WHEN branch_id IS NULL THEN 1 ELSE 0 END');
            })
            ->orderByDesc('start_date')
            ->get();
    }

    /**
     * @return Collection<int, SupplierContract>
     */
    public function getExpiringOrExpired(int $daysThreshold = 30): Collection
    {
        $limitDate = now()->addDays(max(1, $daysThreshold))->toDateString();

        return SupplierContract::query()
            ->with(['supplier:id,name,phone', 'branch:id,name'])
            ->where('status', SupplierContractStatus::ACTIVE)
            ->whereDate('end_date', '<=', $limitDate)
            ->orderBy('end_date')
            ->get();
    }

    public function hasPurchaseOrders(int $contractId): bool
    {
        return SupplierContract::query()
            ->whereKey($contractId)
            ->whereHas('purchaseOrders')
            ->exists();
    }
}
