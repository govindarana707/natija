<?php

namespace App\Services\Results;

use App\Models\StudentResult;
use Illuminate\Support\Facades\Storage;

class ResultDocument
{
    public function project(StudentResult $result, string $label = 'Published'): array
    {
        $run = $result->resultRun;
        $publication = $run->publication;
        abort_if($publication && $publication->template_version !== 'NATIJA-A4-v1', 503, 'This historical document template is unsupported.');
        $school = array_intersect_key($run->school_snapshot, array_flip(['name', 'address', 'phone', 'email', 'principal_name']));
        $identity = array_intersect_key($result->identity_snapshot, array_flip(['student_code', 'full_name', 'class', 'section', 'session', 'symbol', 'roll_number', 'dob']));
        $subjects = $result->subjectResults()->orderBy('id')->get()->map(fn ($s) => ['code' => $s->configuration_snapshot['code_snapshot'], 'name' => $s->configuration_snapshot['name_snapshot'], 'full_marks' => $s->subject_max, 'obtained' => $s->subject_obtained, 'grade' => $s->grade_code])->all();

        return ['school' => $school, 'logo' => $this->logo($run->school_snapshot['logo_path'] ?? null), 'identity' => $identity, 'exam' => $run->examClass->examination->name, 'subjects' => $subjects, 'totals' => $result->only(['obtained_total', 'applicable_max_total', 'percentage_display', 'gpa_display', 'result_status', 'rank_number']), 'label' => $label, 'revision' => 'Run '.$run->run_no.' / Source '.$run->source_revision];
    }

    private function logo(?string $path): ?string
    {
        // Never feed database paths/URLs or SVG into the PDF renderer.
        if (! $path || ! preg_match('~\Aschool-logos/[A-Za-z0-9._-]+\.(?:png|jpe?g)\z~D', $path)) {
            return null;
        }
        $candidate = realpath(Storage::disk('local')->path($path));
        $root = realpath(Storage::disk('local')->path('school-logos'));
        if (! $candidate || ! $root || ! str_starts_with(strtolower(str_replace('\\', '/', $candidate)), strtolower(str_replace('\\', '/', $root)).'/') || filesize($candidate) > 2000000) {
            return null;
        }
        $bytes = file_get_contents($candidate);
        try {
            $info = getimagesizefromstring($bytes);
        } catch (\Throwable) {
            return null;
        }
        if (! $info || $info[0] > 2000 || $info[1] > 2000 || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            return null;
        }

        return 'data:'.image_type_to_mime_type($info[2]).';base64,'.base64_encode($bytes);
    }
}
