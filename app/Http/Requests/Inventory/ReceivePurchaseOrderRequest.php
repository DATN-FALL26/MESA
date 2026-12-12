<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Helpers\ConstantHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReceivePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'items' => ['nullable', 'array'],
            'items.*.ingredient_id' => ['required_with:items', 'integer', Rule::exists(ConstantHelper::TABLE_INGREDIENTS, 'id')],
            'items.*.received_qty' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.loss_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.loss_note' => ['nullable', 'string', 'max:255'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.batch_no' => ['nullable', 'string', 'max:100'],
            'items.*.expiry_date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.received_qty.min' => 'Số lượng thực nhận không được âm.',
            'items.*.loss_qty.numeric' => 'Số lượng hao hụt phải là số.',
            'items.*.loss_qty.min' => 'Số lượng hao hụt không được âm.',
            'items.*.loss_note.max' => 'Ghi chú hao hụt tối đa 255 ký tự.',
        ];
    }
}
