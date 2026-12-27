<?php

namespace App\Support;

use App\Models\ExamSubject;
use Illuminate\Validation\ValidationException;

class MarksDecimal
{
    public static function cents(mixed $value, string $field = 'marks'): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', (string) $value)) {
            throw ValidationException::withMessages([$field => 'Use nonnegative plain decimal marks with at most two decimal places.']);
        }
        [$whole,$fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function format(?int $cents): ?string
    {
        return $cents === null ? null : intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function configuration(ExamSubject $subject): array
    {
        return self::configurationValues($subject->only(['theory_max', 'theory_pass', 'practical_max', 'practical_pass']));
    }

    public static function configurationValues(array $values): array
    {
        $out = [];
        foreach (['theory', 'practical'] as $component) {
            $max = self::cents($values[$component.'_max'] ?? null, 'configuration');
            $pass = self::cents($values[$component.'_pass'] ?? null, 'configuration');
            if (($max === null) !== ($pass === null) || ($max !== null && ($max <= 0 || $pass > $max))) {
                throw ValidationException::withMessages(['configuration' => 'Invalid component maximum/pass configuration.']);
            }
            $out[$component] = ['max' => $max, 'pass' => $pass];
        }
        if ($out['theory']['max'] === null && $out['practical']['max'] === null) {
            throw ValidationException::withMessages(['configuration' => 'At least one component must apply.']);
        }

        return $out;
    }
}
