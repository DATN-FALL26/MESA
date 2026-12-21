<?php

declare(strict_types=1);

namespace App\Http\Resources\Inventory;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\SupplierContract
 */
class SupplierContractResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'contract_no' => $this->contract_no,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'contact' => $this->supplier->contact,
                'phone' => $this->supplier->phone,
            ]),
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? [
                'id' => $this->branch->id,
                'name' => $this->branch->name,
            ] : null),
            'title' => $this->title,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'status_badge_class' => $this->status?->badgeClass(),
            'signed_date' => $this->signed_date?->toDateString(),
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'auto_renew' => (bool) $this->auto_renew,
            'renewal_notice_days' => (int) $this->renewal_notice_days,
            'price_lock_policy' => $this->price_lock_policy?->value,
            'price_lock_policy_label' => $this->price_lock_policy?->label(),
            'default_price_tolerance_pct' => (float) $this->default_price_tolerance_pct,
            'payment_terms' => $this->payment_terms,
            'delivery_schedule' => $this->delivery_schedule,
            'delivery_lead_time_days' => (int) $this->delivery_lead_time_days,
            'quality_terms' => $this->quality_terms,
            'quantity_terms' => $this->quantity_terms,
            'penalty_terms' => $this->penalty_terms,
            'notes' => $this->notes,
            'file_path' => $this->file_path,
            'file_name' => $this->file_name,
            'file_size' => $this->file_size,
            'mime_type' => $this->mime_type,
            'file_url' => $this->file_url,
            'is_expired' => $this->is_expired,
            'is_expiring_soon' => $this->is_expiring_soon,
            'is_currently_valid' => $this->is_currently_valid,
            'days_until_expiration' => $this->days_until_expiration,
            'items_count' => $this->whenCounted('items'),
            'purchase_orders_count' => $this->whenCounted('purchaseOrders'),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->full_name,
            ] : null),
            'approver' => $this->whenLoaded('approver', fn () => $this->approver ? [
                'id' => $this->approver->id,
                'name' => $this->approver->full_name,
            ] : null),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(function ($item) {
                $range = $item->allowedPriceRange($this->resource);

                return [
                    'id' => $item->id,
                    'ingredient_id' => $item->ingredient_id,
                    'ingredient' => $item->relationLoaded('ingredient') && $item->ingredient ? [
                        'id' => $item->ingredient->id,
                        'sku' => $item->ingredient->sku,
                        'name' => $item->ingredient->name,
                        'base_uom' => $item->ingredient->base_uom,
                    ] : null,
                    'unit' => $item->unit ?? $item->ingredient?->base_uom,
                    'unit_price' => (float) $item->unit_price,
                    'min_unit_price' => $item->min_unit_price !== null ? (float) $item->min_unit_price : null,
                    'max_unit_price' => $item->max_unit_price !== null ? (float) $item->max_unit_price : null,
                    'price_tolerance_pct' => (float) $item->price_tolerance_pct,
                    'allowed_price_range' => $range,
                    'min_order_qty' => $item->min_order_qty !== null ? (float) $item->min_order_qty : null,
                    'max_order_qty' => $item->max_order_qty !== null ? (float) $item->max_order_qty : null,
                    'committed_qty' => $item->committed_qty !== null ? (float) $item->committed_qty : null,
                    'quality_standard' => $item->quality_standard,
                    'max_defect_rate_pct' => $item->max_defect_rate_pct !== null ? (float) $item->max_defect_rate_pct : null,
                    'origin_requirement' => $item->origin_requirement,
                    'notes' => $item->notes,
                ];
            })->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
