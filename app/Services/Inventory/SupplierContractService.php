<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\PurchaseOrderStatus;
use App\Enums\SupplierContractStatus;
use App\Models\Ingredient;
use App\Models\PurchaseOrderItem;
use App\Models\SupplierContract;
use App\Repositories\Contracts\SupplierContractRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierContractService
{
    public function __construct(
        protected SupplierContractRepositoryInterface $contractRepository
    ) {}

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $items
     */
    public function create(array $data, array $items, int $userId, ?UploadedFile $file = null): SupplierContract
    {
        $data['contract_no'] = ! empty($data['contract_no'])
            ? trim((string) $data['contract_no'])
            : $this->generateContractNo();
        $data['created_by'] = $userId;
        $data['status'] = $data['status'] ?? SupplierContractStatus::DRAFT->value;

        if ($file !== null) {
            $data = array_merge($data, $this->storeFile($file));
        }

        $normalizedItems = $this->normalizeItems($items);

        return $this->contractRepository->create($data, $normalizedItems);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>>|null $items
     */
    public function update(
        SupplierContract $contract,
        array $data,
        ?array $items = null,
        ?UploadedFile $file = null
    ): SupplierContract {
        if ($contract->status === SupplierContractStatus::TERMINATED) {
            throw ValidationException::withMessages([
                'status' => 'Không thể chỉnh sửa hợp đồng đã thanh lý / hủy.',
            ]);
        }

        if ($file !== null) {
            if ($contract->file_path) {
                Storage::disk('public')->delete($contract->file_path);
            }
            $data = array_merge($data, $this->storeFile($file));
        }

        $normalizedItems = $items !== null ? $this->normalizeItems($items) : null;

        return $this->contractRepository->update($contract, $data, $normalizedItems);
    }

    public function activate(SupplierContract $contract, int $userId): SupplierContract
    {
        if (! in_array($contract->status, [SupplierContractStatus::DRAFT, SupplierContractStatus::SUSPENDED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Chỉ có thể kích hoạt hợp đồng ở trạng thái Bản nháp hoặc Tạm ngưng.',
            ]);
        }

        if ($contract->items()->count() === 0) {
            throw ValidationException::withMessages([
                'items' => 'Hợp đồng phải có ít nhất 1 nguyên vật liệu cam kết giá/chất lượng/số lượng trước khi kích hoạt.',
            ]);
        }

        if ($contract->end_date->endOfDay()->isPast()) {
            throw ValidationException::withMessages([
                'end_date' => 'Không thể kích hoạt hợp đồng đã quá ngày kết thúc hiệu lực.',
            ]);
        }

        return $this->contractRepository->update($contract, [
            'status' => SupplierContractStatus::ACTIVE->value,
            'approved_by' => $userId,
            'approved_at' => now(),
            'signed_date' => $contract->signed_date ?? now()->toDateString(),
        ]);
    }

    public function suspend(SupplierContract $contract): SupplierContract
    {
        if ($contract->status !== SupplierContractStatus::ACTIVE) {
            throw ValidationException::withMessages([
                'status' => 'Chỉ có thể tạm ngưng hợp đồng đang có hiệu lực.',
            ]);
        }

        return $this->contractRepository->update($contract, [
            'status' => SupplierContractStatus::SUSPENDED->value,
        ]);
    }

    public function terminate(SupplierContract $contract, ?string $reason = null): SupplierContract
    {
        if ($contract->status === SupplierContractStatus::TERMINATED) {
            throw ValidationException::withMessages([
                'status' => 'Hợp đồng đã được thanh lý / hủy trước đó.',
            ]);
        }

        $notes = $contract->notes;
        if ($reason !== null && trim($reason) !== '') {
            $prefix = '['.now()->format('d/m/Y H:i').' Thanh lý/Hủy] '.trim($reason);
            $notes = $notes ? $notes."\n".$prefix : $prefix;
        }

        return $this->contractRepository->update($contract, [
            'status' => SupplierContractStatus::TERMINATED->value,
            'notes' => $notes,
        ]);
    }

    public function delete(SupplierContract $contract): bool
    {
        if ($this->contractRepository->hasPurchaseOrders($contract->id)) {
            throw ValidationException::withMessages([
                'contract' => 'Không thể xóa hợp đồng đã phát sinh đơn mua hàng (PO). Vui lòng chuyển sang Thanh lý / Hủy.',
            ]);
        }

        if ($contract->file_path) {
            Storage::disk('public')->delete($contract->file_path);
        }

        return $this->contractRepository->delete($contract);
    }

    /**
     * Đối chiếu danh sách mặt hàng trong PO với cam kết bình ổn giá & số lượng của hợp đồng.
     *
     * @param array<int, array<string, mixed>> $poItems
     * @return array{
     *   compliant: bool,
     *   violations: array<int, array<string, mixed>>,
     *   warnings: array<int, array<string, mixed>>
     * }
     */
    public function checkPurchaseOrderCompliance(SupplierContract $contract, array $poItems): array
    {
        $contract->loadMissing('items.ingredient');
        $contractItemsByIngredient = $contract->items->keyBy('ingredient_id');

        $violations = [];
        $warnings = [];

        foreach ($poItems as $index => $poItem) {
            $ingredientId = (int) ($poItem['ingredient_id'] ?? 0);
            $qty = (float) ($poItem['quantity'] ?? 0);
            $unitPrice = (float) ($poItem['unit_price'] ?? 0);

            $contractItem = $contractItemsByIngredient->get($ingredientId);
            if ($contractItem === null) {
                $warnings[] = [
                    'index' => $index,
                    'ingredient_id' => $ingredientId,
                    'type' => 'not_in_contract',
                    'message' => 'Nguyên vật liệu này không nằm trong danh mục cam kết của hợp đồng.',
                ];

                continue;
            }

            $ingredientName = $contractItem->ingredient?->name ?? ('#'.$ingredientId);
            $range = $contractItem->allowedPriceRange($contract);

            if ($range['max'] !== null && $unitPrice > $range['max']) {
                $violations[] = [
                    'index' => $index,
                    'ingredient_id' => $ingredientId,
                    'ingredient_name' => $ingredientName,
                    'type' => 'price_above_limit',
                    'message' => sprintf(
                        'Đơn giá %s (%s đ) vượt mức cam kết tối đa %s đ theo hợp đồng %s.',
                        $ingredientName,
                        number_format($unitPrice, 0, ',', '.'),
                        number_format($range['max'], 0, ',', '.'),
                        $contract->contract_no
                    ),
                ];
            }

            if ($range['min'] !== null && $unitPrice < $range['min']) {
                $warnings[] = [
                    'index' => $index,
                    'ingredient_id' => $ingredientId,
                    'ingredient_name' => $ingredientName,
                    'type' => 'price_below_floor',
                    'message' => sprintf(
                        'Đơn giá %s (%s đ) thấp hơn giá sàn %s đ theo hợp đồng %s.',
                        $ingredientName,
                        number_format($unitPrice, 0, ',', '.'),
                        number_format($range['min'], 0, ',', '.'),
                        $contract->contract_no
                    ),
                ];
            }

            if ($contractItem->min_order_qty !== null && $qty < (float) $contractItem->min_order_qty) {
                $warnings[] = [
                    'index' => $index,
                    'ingredient_id' => $ingredientId,
                    'ingredient_name' => $ingredientName,
                    'type' => 'qty_below_min',
                    'message' => sprintf(
                        'Số lượng đặt %s (%s) thấp hơn mức tối thiểu mỗi đơn (%s).',
                        $ingredientName,
                        rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.'),
                        rtrim(rtrim((string) $contractItem->min_order_qty, '0'), '.')
                    ),
                ];
            }

            if ($contractItem->max_order_qty !== null && $qty > (float) $contractItem->max_order_qty) {
                $warnings[] = [
                    'index' => $index,
                    'ingredient_id' => $ingredientId,
                    'ingredient_name' => $ingredientName,
                    'type' => 'qty_above_max',
                    'message' => sprintf(
                        'Số lượng đặt %s (%s) vượt mức tối đa mỗi đơn (%s).',
                        $ingredientName,
                        rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.'),
                        rtrim(rtrim((string) $contractItem->max_order_qty, '0'), '.')
                    ),
                ];
            }
        }

        return [
            'compliant' => count($violations) === 0,
            'violations' => $violations,
            'warnings' => $warnings,
        ];
    }

    /**
     * Tổng hợp tiến độ thực hiện hợp đồng (số lượng đã đặt/nhận, giá trung bình, số lần lệch giá).
     *
     * @return array{
     *   total_pos: int,
     *   total_po_amount: float,
     *   price_violation_count: int,
     *   items: array<int, array<string, mixed>>
     * }
     */
    public function buildComplianceSummary(SupplierContract $contract): array
    {
        $contract->loadMissing(['items.ingredient']);

        $poItems = PurchaseOrderItem::query()
            ->whereHas('purchaseOrder', function ($query) use ($contract) {
                $query->where('supplier_contract_id', $contract->id)
                    ->whereNotIn('status', [PurchaseOrderStatus::CANCELLED->value, PurchaseOrderStatus::REJECTED->value]);
            })
            ->get();

        $totalPos = $contract->purchaseOrders()
            ->whereNotIn('status', [PurchaseOrderStatus::CANCELLED->value, PurchaseOrderStatus::REJECTED->value])
            ->count();

        $totalPoAmount = (float) $poItems->sum(fn ($item) => (float) $item->quantity * (float) $item->unit_price);
        $grouped = $poItems->groupBy('ingredient_id');
        $priceViolationCount = 0;

        $itemSummaries = [];
        foreach ($contract->items as $item) {
            $related = $grouped->get($item->ingredient_id, collect());
            $orderedQty = (float) $related->sum(fn ($r) => (float) $r->quantity);
            $receivedQty = (float) $related->sum(fn ($r) => (float) $r->received_qty);
            $avgPrice = $orderedQty > 0
                ? (float) $related->sum(fn ($r) => (float) $r->quantity * (float) $r->unit_price) / $orderedQty
                : null;

            $range = $item->allowedPriceRange($contract);
            $violations = $related->filter(function ($r) use ($range) {
                $price = (float) $r->unit_price;

                return $range['max'] !== null && $price > $range['max'];
            })->count();
            $priceViolationCount += $violations;

            $committed = $item->committed_qty !== null ? (float) $item->committed_qty : null;
            $fulfillmentPct = ($committed !== null && $committed > 0)
                ? round(min(999.9, ($receivedQty / $committed) * 100), 1)
                : null;

            $itemSummaries[] = [
                'ingredient_id' => $item->ingredient_id,
                'ingredient_name' => $item->ingredient?->name,
                'unit' => $item->unit ?? $item->ingredient?->base_uom,
                'agreed_price' => (float) $item->unit_price,
                'allowed_min_price' => $range['min'],
                'allowed_max_price' => $range['max'],
                'avg_po_price' => $avgPrice !== null ? round($avgPrice, 2) : null,
                'committed_qty' => $committed,
                'ordered_qty' => round($orderedQty, 3),
                'received_qty' => round($receivedQty, 3),
                'fulfillment_pct' => $fulfillmentPct,
                'price_violations' => $violations,
            ];
        }

        return [
            'total_pos' => $totalPos,
            'total_po_amount' => round($totalPoAmount, 2),
            'price_violation_count' => $priceViolationCount,
            'items' => $itemSummaries,
        ];
    }

    /**
     * Sinh số hợp đồng tự động theo định dạng HD-YYYY-XXXX.
     */
    protected function generateContractNo(): string
    {
        $year = now()->format('Y');
        $prefix = "HD-{$year}-";

        $latest = SupplierContract::query()
            ->where('contract_no', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('contract_no');

        $nextSeq = 1;
        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $matches)) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeItems(array $items): array
    {
        $ingredientIds = array_filter(array_map(fn ($i) => (int) ($i['ingredient_id'] ?? 0), $items));
        $ingredients = Ingredient::query()->whereIn('id', $ingredientIds)->get()->keyBy('id');

        $normalized = [];
        foreach ($items as $item) {
            $ingredientId = (int) $item['ingredient_id'];
            $ingredient = $ingredients->get($ingredientId);

            $normalized[] = [
                'ingredient_id' => $ingredientId,
                'unit' => ! empty($item['unit']) ? (string) $item['unit'] : ($ingredient?->base_uom ?? null),
                'unit_price' => (float) $item['unit_price'],
                'min_unit_price' => isset($item['min_unit_price']) && $item['min_unit_price'] !== '' ? (float) $item['min_unit_price'] : null,
                'max_unit_price' => isset($item['max_unit_price']) && $item['max_unit_price'] !== '' ? (float) $item['max_unit_price'] : null,
                'price_tolerance_pct' => isset($item['price_tolerance_pct']) && $item['price_tolerance_pct'] !== '' ? (float) $item['price_tolerance_pct'] : 0,
                'min_order_qty' => isset($item['min_order_qty']) && $item['min_order_qty'] !== '' ? (float) $item['min_order_qty'] : null,
                'max_order_qty' => isset($item['max_order_qty']) && $item['max_order_qty'] !== '' ? (float) $item['max_order_qty'] : null,
                'committed_qty' => isset($item['committed_qty']) && $item['committed_qty'] !== '' ? (float) $item['committed_qty'] : null,
                'quality_standard' => $item['quality_standard'] ?? null,
                'max_defect_rate_pct' => isset($item['max_defect_rate_pct']) && $item['max_defect_rate_pct'] !== '' ? (float) $item['max_defect_rate_pct'] : null,
                'origin_requirement' => $item['origin_requirement'] ?? null,
                'notes' => $item['notes'] ?? null,
            ];
        }

        return $normalized;
    }

    /**
     * @return array{file_path: string, file_name: string, file_size: int|false, mime_type: string|null}
     */
    protected function storeFile(UploadedFile $file): array
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs('supplier_contracts', $filename, 'public');

        return [
            'file_path' => (string) $path,
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ];
    }
}
