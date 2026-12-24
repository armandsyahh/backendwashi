<?php

namespace App\Http\Requests;

use App\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.service_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'payment_method' => ['required', Rule::exists('payment_methods', 'code')],
            'cash_received' => [Rule::requiredIf($this->input('payment_method') === PaymentMethod::CASH), 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'plate_number' => ['nullable', 'string', 'max:15'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->withoutTrashed()],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }
}
