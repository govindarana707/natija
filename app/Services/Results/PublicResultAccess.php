<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\StudentResult;
use Illuminate\Support\Facades\DB;

class PublicResultAccess
{
    public const ERROR = 'Unable to access a published result. Check your details or search again.';

    public function __construct(private LookupIndex $index) {}

    private function guard(StudentResult $result, ?object $grant = null, string $sessionId = ''): array
    {
        $participant = $result->participant;
        $student = Student::whereKey($participant->student_id)->lockForUpdate()->firstOrFail();
        $class = ExamClass::whereKey($result->exam_class_id)->lockForUpdate()->firstOrFail();
        abort_unless($class->isPublished() && $class->published_at && $class->verified_at && $class->verified_source_revision === $class->source_revision &&
           $result->lookup_identity_revision === $student->identity_revision && $result->student_id === $student->id &&
           $participant->exam_id === $class->exam_id && $participant->exam_class_id === $class->id && $participant->roster_status === 'Included'
           && $participant->symbol && $result->document()['identity']['symbol'] === $participant->symbol, 404, self::ERROR);
        $fields = $this->index->fields($result);
        abort_unless($fields['lookup_version'] === $result->lookup_version && hash_equals($fields['lookup_digest'], $result->lookup_digest), 404, self::ERROR);
        if ($grant) {
            abort_unless(hash_equals($grant->id, $sessionId)
                && $grant->grant_identity_revision === $student->identity_revision
                && $grant->grant_epoch === $class->grant_epoch, 404, self::ERROR);
        }

        return [$student, $class];
    }

    public function issue(string $sessionId, array $tuple): string
    {
        return DB::transaction(function () use ($sessionId, $tuple): string {
            abort_if(SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail()->lookup_maintenance, 404, self::ERROR);
            $keys = $this->index->keys();
            $exam = Examination::where('code', $tuple['code'])->first();
            abort_unless($exam, 404, self::ERROR);
            $version = array_key_first($keys);
            $result = StudentResult::where('lookup_version', $version)->where('lookup_digest', $this->index->digest($version, $keys[$version], $exam->id, $tuple['symbol'], $tuple['dob']))->first();
            abort_unless($result, 404, self::ERROR);
            [$student,$class] = $this->guard($result);
            abort_unless($class->exam_id === $exam->id && $result->participant->symbol === $tuple['symbol'] && $student->dob->toDateString() === $tuple['dob'], 404, self::ERROR);
            $token = bin2hex(random_bytes(32));
            $issued = now();
            $updated = DB::table('sessions')->where('id', $sessionId)
                ->where('last_activity', '>', $issued->copy()->subMinutes(config('session.lifetime'))->timestamp)
                ->update([
                    'grant_token_digest' => hash('sha256', $token, true),
                    'grant_result_id' => $result->id,
                    'grant_identity_revision' => $student->identity_revision,
                    'grant_epoch' => $class->grant_epoch,
                    'grant_issued_at' => $issued->format('Y-m-d H:i:s.u'),
                    'grant_expires_at' => $issued->copy()->addMinutes(15)->format('Y-m-d H:i:s.u'),
                ]);
            abort_unless($updated === 1, 404, self::ERROR);
            // The web session and its dedicated columns commit together on the same connection.
            if (session()->getId() === $sessionId) {
                abort_unless(session()->isStarted() && config('session.driver') === 'database'
                    && config('session.table') === 'sessions' && config('session.block') && config('session.encrypt')
                    && DB::connection(config('session.connection')) === DB::connection(), 503);
                session()->put('result_access_token', $token);
                session()->save();
            }

            return $token;
        }, 3);
    }

    public function view(string $sessionId, string $token): array
    {
        abort_unless(preg_match('/\A[0-9a-f]{64}\z/D', $token), 404, self::ERROR);

        return DB::transaction(function () use ($sessionId, $token): array {
            abort_if(SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail()->lookup_maintenance, 404, self::ERROR);
            $time = now();
            $grant = DB::table('sessions')->where('id', $sessionId)
                ->where('last_activity', '>', $time->copy()->subMinutes(config('session.lifetime'))->timestamp)
                ->where('grant_token_digest', hash('sha256', $token, true))
                ->where('grant_issued_at', '<=', $time->format('Y-m-d H:i:s.u'))
                ->where('grant_expires_at', '>', $time->format('Y-m-d H:i:s.u'))
                ->lockForUpdate()->first();
            abort_unless($grant, 404, self::ERROR);
            $result = StudentResult::find($grant->grant_result_id);
            abort_unless($result, 404, self::ERROR);
            $this->guard($result, $grant, $sessionId);

            return app(ResultDocument::class)->project($result);
        }, 3);
    }
}
