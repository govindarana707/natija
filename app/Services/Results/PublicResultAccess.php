<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ResultAccessGrant;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\StudentResult;
use Illuminate\Support\Facades\DB;

class PublicResultAccess
{
    public const ERROR = 'Unable to access a published result. Check your details or search again.';

    public function __construct(private LookupIndex $index) {}

    private function guard(StudentResult $result, ?ResultAccessGrant $grant = null, string $sessionId = ''): array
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
            abort_unless(hash_equals($grant->session_id, $sessionId) && $grant->student_id === $student->id && $grant->identity_revision === $student->identity_revision &&
              $grant->exam_class_id === $class->id && $grant->grant_epoch === $class->grant_epoch && ! $grant->revoked_at && $grant->issued_at <= now() && $grant->expires_at > now() &&
              DB::table('sessions')->where('id', $sessionId)->exists(), 404, self::ERROR);
        }

        return [$student, $class];
    }

    public function issue(string $sessionId, array $tuple): string
    {
        $keys = $this->index->keys();

        return DB::transaction(function () use ($sessionId, $tuple, $keys): string {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $exam = Examination::where('code', $tuple['code'])->first();
            abort_unless($exam, 404, self::ERROR);
            $version = array_key_first($keys);
            $result = StudentResult::where('lookup_version', $version)->where('lookup_digest', $this->index->digest($version, $keys[$version], $exam->id, $tuple['symbol'], $tuple['dob']))->first();
            abort_unless($result, 404, self::ERROR);
            [$student,$class] = $this->guard($result);
            abort_unless($class->exam_id === $exam->id && $result->participant->symbol === $tuple['symbol'] && $student->dob->toDateString() === $tuple['dob'], 404, self::ERROR);
            // The database session must already be persisted by Laravel's session handler.
            abort_unless(DB::table('sessions')->where('id', $sessionId)->exists(), 503, 'Result access requires a server-side database session.');
            ResultAccessGrant::where('session_id', $sessionId)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'lookup_replaced']);
            $token = bin2hex(random_bytes(32));
            $issued = now();
            ResultAccessGrant::forceCreate(['session_id' => $sessionId, 'token_digest' => hash('sha256', $token, true), 'exam_class_id' => $class->id, 'student_result_id' => $result->id, 'student_id' => $student->id, 'identity_revision' => $student->identity_revision, 'grant_epoch' => $class->grant_epoch, 'issued_at' => $issued, 'expires_at' => $issued->copy()->addMinutes(15)]);

            return $token;
        }, 3);
    }

    public function view(string $sessionId, string $token): array
    {
        abort_unless(preg_match('/\A[0-9a-f]{64}\z/D', $token), 404, self::ERROR);

        return DB::transaction(function () use ($sessionId, $token): array {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $grant = ResultAccessGrant::where('token_digest', hash('sha256', $token, true))->first();
            abort_unless($grant, 404, self::ERROR);
            $result = StudentResult::find($grant->student_result_id);
            abort_unless($result, 404, self::ERROR);
            $this->guard($result, $grant, $sessionId);

            return app(ResultDocument::class)->project($result);
        }, 3);
    }
}
