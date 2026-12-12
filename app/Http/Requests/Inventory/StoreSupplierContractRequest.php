<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Enums\ContractPricePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierContractRequest extends FormRequest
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
        return [
            'contract_no' => ['nullable', 'string', 'max:60', 'unique:supplier_contracts,contract_no'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'title' => ['required', 'string', 'max:255'],
            'signed_date' => ['nullable', 'date'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'auto_renew' => ['nullable', 'boolean'],
            'renewal_notice_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'price_lock_policy' => ['required', 'string', Rule::in(ContractPricePolicy::values())],
            'default_price_tolerance_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'delivery_schedule' => ['nullable', 'string', 'max:255'],
            'delivery_lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'quality_terms' => ['nullable', 'string', 'max:5000'],
            'quantity_terms' => ['nullable', 'string', 'max:5000'],
            'penalty_terms' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id', 'distinct'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Vui lòng chọn nhà cung cấp.',
            'title.required' => 'Vui lòng nhập tiêu đề hợp đồng.',
            'start_date.required' => 'Vui lòng chọn ngày bắt đầu hiệu lực.',
            'end_date.required' => 'Vui lòng chọn ngày kết thúc hiệu lực.',
            'end_date.after_or_equal' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.',
            'items.required' => 'Hợp đồng cần ít nhất 1 nguyên vật liệu cam kết.',
            'items.min' => 'Hợp đồng cần ít nhất 1 nguyên vật liệu cam kết.',
            'items.*.ingredient_id.distinct' => 'Nguyên vật liệu không được trùng lặp trong cùng hợp đồng.',
            'items.*.unit_price.required' => 'Vui lòng nhập đơn giá cam kết.',
            'file.mimes' => 'File hợp đồng chỉ hỗ trợ PDF, JPG, PNG, DOC, DOCX.',
            'file.max' => 'Dung lượng file hợp đồng tối đa 10MB.',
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
