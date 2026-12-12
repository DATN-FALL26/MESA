<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Enums\ContractPricePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contract = $this->route('contract');
        $contractId = is_object($contract) ? $contract->id : $contract;

        return [
            'contract_no' => ['sometimes', 'string', 'max:60', Rule::unique('supplier_contracts', 'contract_no')->ignore($contractId)],
            'supplier_id' => ['sometimes', 'integer', 'exists:suppliers,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'title' => ['sometimes', 'string', 'max:255'],
            'signed_date' => ['nullable', 'date'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
            'auto_renew' => ['nullable', 'boolean'],
            'renewal_notice_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'price_lock_policy' => ['sometimes', 'string', Rule::in(ContractPricePolicy::values())],
            'default_price_tolerance_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'delivery_schedule' => ['nullable', 'string', 'max:255'],
            'delivery_lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'quality_terms' => ['nullable', 'string', 'max:5000'],
            'quantity_terms' => ['nullable', 'string', 'max:5000'],
            'penalty_terms' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required_with:items', 'integer', 'exists:ingredients,id', 'distinct'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.min_unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.max_unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.price_tolerance_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.min_order_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.max_order_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.committed_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.quality_standard' => ['nullable', 'string', 'max:500'],
            'items.*.max_defect_rate_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.origin_requirement' => ['nullable', 'string', 'max:255'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('items'))) {
            $decoded = json_decode($this->input('items'), true);
            if (is_array($decoded)) {
                $this->merge(['items' => $decoded]);
            }
        }
    }
}
