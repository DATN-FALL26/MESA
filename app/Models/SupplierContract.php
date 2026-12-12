<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContractPricePolicy;
use App\Enums\SupplierContractStatus;
use App\Helpers\ConstantHelper;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $contract_no
 * @property int $supplier_id
 * @property int|null $branch_id
 * @property string $title
 * @property SupplierContractStatus $status
 * @property CarbonInterface|null $signed_date
 * @property CarbonInterface $start_date
 * @property CarbonInterface $end_date
 * @property bool $auto_renew
 * @property int $renewal_notice_days
 * @property ContractPricePolicy $price_lock_policy
 * @property string $default_price_tolerance_pct
 * @property string|null $payment_terms
 * @property string|null $delivery_schedule
 * @property int $delivery_lead_time_days
 * @property string|null $quality_terms
 * @property string|null $quantity_terms
 * @property string|null $penalty_terms
 * @property string|null $notes
 * @property string|null $file_path
 * @property string|null $file_name
 * @property int|null $file_size
 * @property string|null $mime_type
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Supplier $supplier
 * @property-read Branch|null $branch
 * @property-read User|null $creator
 * @property-read User|null $approver
 * @property-read Collection<int, SupplierContractItem> $items
 * @property-read Collection<int, PurchaseOrder> $purchaseOrders
 * @property-read bool $is_expired
 * @property-read bool $is_expiring_soon
 * @property-read bool $is_currently_valid
 * @property-read int|null $days_until_expiration
 * @property-read string|null $file_url
 */
class SupplierContract extends Model
{
    protected $table = ConstantHelper::TABLE_SUPPLIER_CONTRACTS;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => SupplierContractStatus::class,
            'price_lock_policy' => ContractPricePolicy::class,
            'signed_date' => 'date',
            'start_date' => 'date',
            'end_date' => 'date',
            'auto_renew' => 'boolean',
            'renewal_notice_days' => 'integer',
            'default_price_tolerance_pct' => 'decimal:2',
            'delivery_lead_time_days' => 'integer',
            'file_size' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierContractItem::class, 'supplier_contract_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'supplier_contract_id');
    }

    public function getIsExpiredAttribute(): bool
    {
        if ($this->end_date === null) {
            return false;
        }

        return $this->end_date->endOfDay()->isPast();
    }

    public function getIsExpiringSoonAttribute(): bool
    {
        if ($this->end_date === null || $this->is_expired) {
            return false;
        }

        if ($this->status !== SupplierContractStatus::ACTIVE) {
            return false;
        }

        $noticeDays = max(1, (int) ($this->renewal_notice_days ?: 30));

        return Carbon::now()->diffInDays($this->end_date, false) <= $noticeDays;
    }

    public function getIsCurrentlyValidAttribute(): bool
    {
        if ($this->status !== SupplierContractStatus::ACTIVE) {
            return false;
        }

        $today = now()->toDateString();

        return $this->start_date->toDateString() <= $today
            && $this->end_date->toDateString() >= $today;
    }

    public function getDaysUntilExpirationAttribute(): ?int
    {
        if ($this->end_date === null) {
            return null;
        }

        return (int) Carbon::now()->startOfDay()->diffInDays($this->end_date->copy()->startOfDay(), false);
    }

    public function getFileUrlAttribute(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        return Storage::disk('public')->url($this->file_path);
    }
}
