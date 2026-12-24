<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmployeeRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::exists('roles', 'name')],
            'phone' => ['nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s]+$/'],
            'position' => ['nullable', 'string', 'max:100'],
            'joined_at' => ['nullable', 'date_format:Y-m-d'],
            // Password hanya diisi saat membuat akun; perubahan lewat menu reset password.
            ...($user ? [] : ['password' => ['required', Password::min(8)->letters()->numbers()]]),
        ];
    }
}
