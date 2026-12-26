<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StaffLoginRequest extends FormRequest
{
    public static function normalizeIdentifier(mixed $value): string
    {
        return is_string($value) ? Str::lower(trim($value)) : '';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['identifier' => self::normalizeIdentifier($this->input('identifier'))]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => str_contains($this->input('identifier'), '@')
                ? ['required', 'string', 'max:254', 'email:rfc']
                : ['required', 'string', 'regex:/\A[!-?A-~]{3,50}\z/'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }
}
