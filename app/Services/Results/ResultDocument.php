<?php

namespace App\Services\Results;

use App\Models\SchoolProfile;
use App\Models\StudentResult;
use Illuminate\Support\Facades\Storage;

class ResultDocument
{
    public function project(StudentResult $result, string $label = 'Published'): array
    {
        $class = $result->examClass;
        $document = $result->document();
        abort_if($class->published_at && $class->template_version !== 'NATIJA-A4-v1', 503, 'Unsupported document template.');

        $sheet = $this->fromDocument($document, $label, $class->examination->result_system);
        if ($sheet['system'] === 'GPA' && ! filled($sheet['logo'])) {
            $path = $document['school']['logo_path'] ?? SchoolProfile::find(1)?->logo_path;
            $sheet['logo'] = $this->logo($path);
        }

        return $sheet;
    }

    public function fromDocument(array $document, string $label = 'Published', ?string $configuredSystem = null): array
    {
        $system = ResultSystem::presentationFormat($document, $configuredSystem);
        $subjects = collect($document['subjects'])->map(fn ($line) => ResultSystem::sheetSubject($line, $system))->all();
        $missingCredits = $system === 'GPA' ? collect($subjects)->where('credit', '-')->count() : 0;
        $logo = $document['school']['logo'] ?? null;

        return ['school' => array_intersect_key($document['school'], array_flip(['name', 'address', 'phone', 'email', 'principal_name'])),
            'logo' => $logo, 'missing_credit_hours' => $missingCredits, 'identity' => array_intersect_key($document['identity'], array_flip(['student_code', 'full_name', 'class', 'section', 'session', 'symbol', 'roll_number', 'dob'])),
            'exam' => $document['exam'], 'subjects' => $subjects, 'totals' => $document['totals'], 'label' => $label,
            'system' => $system, 'summary' => ResultSystem::sheetSummary($document['totals'], $system)];
    }

    public function logo(?string $path): ?string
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
