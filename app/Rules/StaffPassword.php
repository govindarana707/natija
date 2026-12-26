<?php

namespace App\Rules;

use Closure;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class StaffPassword
{
    public static function rules(): array
    {
        return [
            function (string $attribute, mixed $value, Closure $fail): void {
                // Bcrypt silently ignores bytes beyond its algorithm limit; never accept truncation.
                if (is_string($value) && Hash::getDefaultDriver() === 'bcrypt' && strlen($value) > 72) {
                    $fail('The current password hasher supports at most 72 bytes. Spaces and passphrases are welcome.');
                }
            },
            Password::min(12)->uncompromised(),
        ];
    }
}
