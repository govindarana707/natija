<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\StudentResult;
use Carbon\CarbonImmutable;

class LookupIndex
{
    public const CLEARED = ['lookup_version' => null, 'lookup_digest' => null, 'lookup_identity_revision' => null];

    public function keys(): array
    {
        $configured = config('result_lookup.keys');
        abort_unless(is_array($configured) && count($configured) >= 1 && count($configured) <= 3 && isset($configured[config('result_lookup.active_version')]), 503, 'Result lookup is unavailable.');
        $keys = [];
        foreach ($configured as $version => $encoded) {
            $key = is_string($encoded) ? base64_decode($encoded, true) : false;
            abort_unless(is_string($version) && preg_match('/\A[A-Za-z0-9_-]{1,40}\z/D', $version) && $key !== false && strlen($key) >= 32 && $encoded !== preg_replace('/^base64:/', '', (string) config('app.key')), 503, 'Result lookup is unavailable.');
            $appKey = (string) config('app.key');
            $appKey = str_starts_with($appKey, 'base64:') ? base64_decode(substr($appKey, 7), true) : $appKey;
            abort_if($appKey !== false && hash_equals($appKey, $key), 503, 'Result lookup is unavailable.');
            $keys[$version] = $key;
        }

        $active = config('result_lookup.active_version');

        return [$active => $keys[$active]];
    }

    public function canonical(mixed $code, mixed $symbol, mixed $dob): ?array
    {
        if (! is_string($code) || ! is_string($symbol) || ! is_string($dob)) {
            return null;
        }
        $code = strtoupper(trim($code));
        $symbol = strtoupper(trim($symbol));
        $dob = trim($dob);
        if (! preg_match('/\AEXM[0-9]{6}\z/D', $code) || ! preg_match('/\A[A-Z0-9-]{1,30}\z/D', $symbol) || ! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $dob)) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $dob, 'Asia/Kathmandu');
            if ($date->format('Y-m-d') !== $dob || $date->year < 1 || $date->isFuture()) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return compact('code', 'symbol', 'dob');
    }

    public function digest(string $version, string $key, int $examId, string $symbol, string $dob): string
    {
        // JSON framing prevents tuple ambiguity; stable exam identity is independent of mutable display labels.
        return hash_hmac('sha256', json_encode(['NATIJA-result-lookup-v1', $version, (string) $examId, $symbol, $dob], JSON_THROW_ON_ERROR), $key, true);
    }

    public function fields(StudentResult $result): array
    {
        $keys = $this->keys();
        $version = array_key_first($keys);
        $participant = $result->participant;
        $student = $participant->student;
        abort_unless($participant->roster_status === 'Included' && $student->id === $result->student_id && $participant->symbol &&
           $participant->exam_class_id === $result->exam_class_id && $participant->symbol === $result->document()['identity']['symbol'], 409, 'Published identity mismatch.');

        return ['lookup_version' => $version, 'lookup_digest' => $this->digest($version, $keys[$version], $participant->exam_id, $participant->symbol, $student->dob->toDateString()),
            'lookup_identity_revision' => $student->identity_revision];
    }

    public function populate(ExamClass $class): void
    {
        $this->keys();
        foreach ($class->studentResults()->with('participant.student')->orderBy('id')->lockForUpdate()->get() as $result) {
            $result->forceFill($this->fields($result))->save();
        }
    }
}
