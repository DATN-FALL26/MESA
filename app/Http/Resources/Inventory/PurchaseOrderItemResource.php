<?php

declare(strict_types=1);

namespace App\Http\Resources\Inventory;

use App\Models\PurchaseOrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PurchaseOrderItem
 */
class PurchaseOrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $receivedQty = (float) $this->received_qty;
        $lossQty = (float) ($this->loss_qty ?? 0);
        $netReceivedQty = $this->net_received_qty !== null && (float) $this->net_received_qty > 0
            ? (float) $this->net_received_qty
            : max(0.0, $receivedQty - $lossQty);
        $lossRate = $this->loss_rate !== null
            ? (float) $this->loss_rate
            : ($receivedQty > 0 ? round(($lossQty / $receivedQty) * 100, 2) : 0.0);
        $unitPrice = (float) $this->unit_price;
        $effectiveUnitCost = $netReceivedQty > 0
            ? round(($receivedQty * $unitPrice) / $netReceivedQty, 2)
            : $unitPrice;

        return [
            'id' => $this->id,
            'purchase_order_id' => $this->purchase_order_id,
            'ingredient_id' => $this->ingredient_id,
            'ingredient_sku' => $this->ingredient?->sku,
            'ingredient_name' => $this->ingredient?->name,
            'base_uom' => $this->ingredient?->base_uom,
            'quantity' => (float) $this->quantity,
            'unit_price' => $unitPrice,
            'received_qty' => $receivedQty,
            'loss_qty' => $lossQty,
            'net_received_qty' => $netReceivedQty,
            'loss_rate' => $lossRate,
            'loss_note' => $this->loss_note,
            'effective_unit_cost' => $effectiveUnitCost,
            'batch_no' => $this->batch_no,
            'expiry_date' => $this->expiry_date,
            'subtotal' => (float) ($this->quantity * $unitPrice),
            'received_subtotal' => (float) ($receivedQty * $unitPrice),
            'loss_value' => (float) round($lossQty * $unitPrice, 2),
        ];
    }
}
