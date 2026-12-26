<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProvisionStaffAccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $username = $this->input('username');
        $email = $this->input('email');
        $this->merge([
            'username' => is_string($username) ? Str::lower($username) : $username,
            'email' => is_string($email) ? (trim($email) !== '' ? Str::lower(trim($email)) : null) : $email,
        ]);
    }

    public function authorize(): bool
    {
        return Gate::allows('create', User::class);
    }

    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(['Admin', 'Teacher'])],
            'name' => ['nullable', 'required_if:role,Admin', 'string', 'max:255'],
            'username' => ['required', 'string', 'regex:/\A[!-?A-~]{3,50}\z/', Rule::unique('users', 'username')],
            'email' => ['nullable', 'string', 'max:254', 'email:rfc', Rule::unique('users', 'email')],
            'teacher_id' => ['nullable', 'prohibited_unless:role,Teacher', 'required_if:role,Teacher', 'integer', Rule::exists('teachers', 'id')->whereNull('user_id')],
        ];
    }
}
