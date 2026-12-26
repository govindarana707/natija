<?php

namespace App\Http\Requests;

use App\Rules\StaffPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ChangeStaffPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && Gate::allows('updatePassword', $this->user());
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'different:current_password', ...StaffPassword::rules()],
        ];
    }
}
