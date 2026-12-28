<?php

namespace App\Services\Results;

use App\Models\Publication;
use App\Models\ResultLookupKey;
use Carbon\CarbonImmutable;

class LookupIndex
{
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

        return [$active => $keys[$active]] + $keys;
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

    public function populate(Publication $publication): void
    {
        $keys = $this->keys();
        $exam = $publication->examClass->examination;
        foreach ($publication->resultRun->studentResults()->with('participant.student', 'participant.currentSymbol')->orderBy('id')->get() as $result) {
            $participant = $result->participant;
            $student = $participant->student;
            abort_unless($participant->roster_status === 'Included' && $participant->exam_id === $exam->id && $participant->currentSymbol && $result->identity_snapshot['symbol'] === $participant->currentSymbol->symbol, 409, 'Publication source identity mismatch.');
            foreach ($keys as $version => $key) {
                ResultLookupKey::forceCreate(['publication_id' => $publication->id, 'student_result_id' => $result->id, 'key_version' => $version, 'lookup_digest' => $this->digest($version, $key, $exam->id, $participant->currentSymbol->symbol, $student->dob->toDateString()), 'identity_revision' => $student->identity_revision]);
            }
        }
    }
}
