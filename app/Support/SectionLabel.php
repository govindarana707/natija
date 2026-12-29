<?php

namespace App\Support;

use App\Models\SchoolClass;
use Illuminate\Validation\ValidationException;
use Normalizer;

final class SectionLabel
{
    public static function normalize(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (! is_string($value) || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
            throw ValidationException::withMessages(['section_label' => 'Supply a valid section label.']);
        }
        $label = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', Normalizer::normalize($value, Normalizer::FORM_C))));
        if (mb_strlen($label) > 40) {
            throw ValidationException::withMessages(['section_label' => 'Section labels must not exceed 40 characters.']);
        }

        return $label;
    }

    public static function forClass(SchoolClass $class, mixed $value): string
    {
        $label = self::normalize($value);
        if (($class->section_mode === 'Sectionless') !== ($label === '')) {
            throw ValidationException::withMessages(['section_label' => 'Use an empty section for Sectionless classes and a named section for Sectioned classes.']);
        }

        return $label;
    }
}
