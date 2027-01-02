<?php

namespace App\Services\Results;

use App\Models\Examination;
use App\Support\MarksDecimal;

final class ResultSystem
{
    // Old sealed snapshots have no format key. They must remain byte-for-byte reproducible.
    public static function seal(array $evidence, string $system): array
    {
        if ($system !== 'Legacy') {
            abort_unless(in_array($system, Examination::RESULT_SYSTEMS, true), 409, 'Unknown result system.');
            $evidence['result_system'] = $system;
        }

        return $evidence;
    }

    public static function format(array $document): string
    {
        if (! array_key_exists('result_system', $document)) {
            return 'Legacy';
        }
        abort_unless(in_array($document['result_system'], Examination::RESULT_SYSTEMS, true), 409, 'Unsupported sealed result system.');

        return $document['result_system'];
    }

    public static function presentationFormat(array $document, ?string $configured): string
    {
        $sealed = self::format($document);
        if ($configured !== null && $configured !== 'Legacy') {
            abort_unless(in_array($configured, Examination::RESULT_SYSTEMS, true), 409, 'Unknown result system.');

            return $configured;
        }

        // Older snapshots and examinations have no selected format. GPA is the
        // presentation default, without changing the sealed evidence.
        return $sealed === 'Legacy' ? 'GPA' : $sealed;
    }

    public static function sheetSubject(array $line, string $system): array
    {
        $subject = ['code' => $line['configuration']['code_snapshot'], 'name' => $line['configuration']['name_snapshot']];

        return $subject + ($system === 'GPA'
            ? ['credit' => self::displayDecimal($line['configuration']['credit_hours'] ?? null, '-'),
                'grade' => $line['grade_code'], 'point' => self::displayDecimal($line['grade_point'] ?? null, 'NG')]
            : ['full_marks' => $line['subject_max'], 'obtained' => $line['subject_obtained']]);
    }

    private static function displayDecimal(mixed $value, string $missing): string
    {
        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : $missing;
    }

    public static function sheetSummary(array $totals, string $system): array
    {
        return ($system === 'GPA'
            ? ['GPA' => $totals['gpa_display'] ?? 'NG']
            : ['Total Marks' => $totals['obtained_total'].' / '.$totals['applicable_max_total'],
                'Percentage' => $totals['percentage_display'].'%'])
            + ['Result Status' => $totals['result_status']];
    }

    public static function columns(string $system): array
    {
        return match ($system) {
            'GPA' => ['credit' => 'Credit hours', 'grade' => 'Grade', 'point' => 'Grade point'],
            'Percentage' => ['full_marks' => 'Full marks', 'pass_marks' => 'Pass marks', 'obtained' => 'Obtained marks'],
            'Legacy' => ['full_marks' => 'Full marks', 'obtained' => 'Marks obtained', 'grade' => 'Grade'],
        };
    }

    public static function subject(array $line, string $system): array
    {
        $config = $line['configuration'];
        $values = match ($system) {
            'GPA' => ['credit' => $config['credit_hours'], 'grade' => $line['grade_code'], 'point' => $line['grade_point'] ?? 'NG'],
            'Percentage' => [
                'full_marks' => $line['subject_max'],
                'pass_marks' => MarksDecimal::format(MarksDecimal::cents($config['theory_pass']) + MarksDecimal::cents($config['practical_pass'])),
                'obtained' => $line['subject_obtained'],
            ],
            'Legacy' => ['full_marks' => $line['subject_max'], 'obtained' => $line['subject_obtained'], 'grade' => $line['grade_code']],
        };

        return ['code' => $config['code_snapshot'], 'name' => $config['name_snapshot']] + $values;
    }

    public static function metrics(string $system): array
    {
        return match ($system) {
            'GPA' => ['gpa_display' => 'GPA'],
            'Percentage' => ['obtained_total' => 'Total marks', 'percentage_display' => 'Percentage'],
            'Legacy' => ['obtained_total' => 'Total marks', 'percentage_display' => 'Percentage', 'gpa_display' => 'GPA'],
        };
    }

    public static function values(array $document, string $system): array
    {
        abort_unless(self::format($document) === $system, 409, 'Result format mismatch.');

        return array_map(fn ($key) => $document['totals'][$key], array_keys(self::metrics($system)));
    }

    public static function summary(array $totals, string $system): array
    {
        $values = [];
        foreach (self::metrics($system) as $field => $title) {
            $values[$title] = match ($field) {
                'obtained_total' => $totals[$field].' / '.$totals['applicable_max_total'],
                'percentage_display' => $totals[$field].'%',
                'gpa_display' => $totals[$field] ?? 'NG',
            };
        }

        return $values + ['Result' => $totals['result_status']];
    }
}
