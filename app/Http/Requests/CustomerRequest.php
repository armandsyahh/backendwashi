<?php

namespace App\Http\Requests;

use App\Support\PlateNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['plate_number' => PlateNumber::normalize($this->input('plate_number'))]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s]+$/'],
            'plate_number' => ['nullable', 'string', 'max:15', Rule::unique('customers')->withoutTrashed()->ignore($this->route('customer'))],
        ];
    }
}
