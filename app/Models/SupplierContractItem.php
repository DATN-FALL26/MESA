<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\ConstantHelper;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $supplier_contract_id
 * @property int $ingredient_id
 * @property string|null $unit
 * @property string $unit_price
 * @property string|null $min_unit_price
 * @property string|null $max_unit_price
 * @property string $price_tolerance_pct
 * @property string|null $min_order_qty
 * @property string|null $max_order_qty
 * @property string|null $committed_qty
 * @property string|null $quality_standard
 * @property string|null $max_defect_rate_pct
 * @property string|null $origin_requirement
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read SupplierContract $contract
 * @property-read Ingredient $ingredient
 */
class SupplierContractItem extends Model
{
    protected $table = ConstantHelper::TABLE_SUPPLIER_CONTRACT_ITEMS;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'min_unit_price' => 'decimal:2',
            'max_unit_price' => 'decimal:2',
            'price_tolerance_pct' => 'decimal:2',
            'min_order_qty' => 'decimal:3',
            'max_order_qty' => 'decimal:3',
            'committed_qty' => 'decimal:3',
            'max_defect_rate_pct' => 'decimal:2',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(SupplierContract::class, 'supplier_contract_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'ingredient_id');
    }

    /**
     * Tính khoảng giá hợp lệ dựa trên chính sách bình ổn của hợp đồng.
     *
     * @return array{min: float|null, max: float|null, agreed: float}
     */
    public function allowedPriceRange(?SupplierContract $contract = null): array
    {
        $contract ??= $this->contract;
        $agreed = (float) $this->unit_price;
        $tolerancePct = (float) $this->price_tolerance_pct;
        if ($tolerancePct <= 0 && $contract !== null) {
            $tolerancePct = (float) $contract->default_price_tolerance_pct;
        }

        $policy = $contract?->price_lock_policy?->value ?? 'fixed';

        if ($policy === 'ceiling') {
            return [
                'agreed' => $agreed,
                'min' => $this->min_unit_price !== null ? (float) $this->min_unit_price : null,
                'max' => $this->max_unit_price !== null ? (float) $this->max_unit_price : $agreed,
            ];
        }

        if ($policy === 'tolerance' || $tolerancePct > 0) {
            $delta = $agreed * ($tolerancePct / 100);
            $min = $this->min_unit_price !== null ? (float) $this->min_unit_price : max(0, round($agreed - $delta, 2));
            $max = $this->max_unit_price !== null ? (float) $this->max_unit_price : round($agreed + $delta, 2);

            return [
                'agreed' => $agreed,
                'min' => $min,
                'max' => $max,
            ];
        }

        // Fixed price policy (default)
        return [
            'agreed' => $agreed,
            'min' => $this->min_unit_price !== null ? (float) $this->min_unit_price : $agreed,
            'max' => $this->max_unit_price !== null ? (float) $this->max_unit_price : $agreed,
        ];
    }
}
