<?php

namespace App\Http\Requests;

use App\Rules\StaffPassword;
use Illuminate\Foundation\Http\FormRequest;

class ChangeStaffPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'different:current_password', ...StaffPassword::rules()],
        ];
    }
}
