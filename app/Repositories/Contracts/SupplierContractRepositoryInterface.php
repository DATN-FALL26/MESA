<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\SupplierContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SupplierContractRepositoryInterface
{
    /**
     * @param array<string, mixed> $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id): ?SupplierContract;

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $items
     */
    public function create(array $data, array $items = []): SupplierContract;

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>>|null $items
     */
    public function update(SupplierContract $contract, array $data, ?array $items = null): SupplierContract;

    public function delete(SupplierContract $contract): bool;

    /**
     * @return Collection<int, SupplierContract>
     */
    public function getActiveBySupplier(int $supplierId, ?int $branchId = null): Collection;

    /**
     * @return Collection<int, SupplierContract>
     */
    public function getExpiringOrExpired(int $daysThreshold = 30): Collection;

    public function hasPurchaseOrders(int $contractId): bool;
}
