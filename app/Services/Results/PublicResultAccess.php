<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\Publication;
use App\Models\ResultAccessGrant;
use App\Models\ResultLookupKey;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\StudentResult;
use Illuminate\Support\Facades\DB;

class PublicResultAccess
{
    public const ERROR = 'Unable to access a published result. Check your details or search again.';

    public function __construct(private LookupIndex $index) {}

    private function guard(ResultAccessGrant|ResultLookupKey $access, string $sessionId = ''): array
    {
        $result = StudentResult::find($access->student_result_id);
        abort_unless($result, 404, self::ERROR);
        $participant = $result->participant;
        $student = Student::whereKey($participant->student_id)->lockForUpdate()->firstOrFail();
        $class = ExamClass::whereKey($result->exam_class_id)->lockForUpdate()->firstOrFail();
        $publication = Publication::whereKey($access->publication_id)->lockForUpdate()->first();
        abort_unless($publication && $class->current_publication_id === $publication->id && $publication->exam_class_id === $class->id && $publication->result_run_id === $result->result_run_id && $participant->roster_status === 'Included' && $participant->exam_class_id === $class->id && $student->identity_revision === $access->identity_revision, 404, self::ERROR);
        if ($access instanceof ResultAccessGrant) {
            abort_unless($access->session_id === $sessionId && $access->student_id === $student->id && $access->grant_epoch === $class->grant_epoch && $access->revoked_at === null && $access->issued_at <= now() && $access->expires_at > now(), 404, self::ERROR);
        }
        $run = $publication->resultRun;
        abort_unless($run->status === 'Complete' && $run->rank_ready && $run->verified_at !== null && $run->verified_source_revision === $run->source_revision && $run->exam_class_id === $class->id, 404, self::ERROR);
        abort_unless($participant->currentSymbol && $result->identity_snapshot['symbol'] === $participant->currentSymbol->symbol, 404, self::ERROR);

        return [$result, $student, $class, $publication];
    }

    public function issue(string $sessionId, array $tuple): string
    {
        $keys = $this->index->keys();

        return DB::transaction(function () use ($sessionId, $tuple, $keys): string {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $exam = Examination::where('code', $tuple['code'])->first();
            abort_unless($exam, 404, self::ERROR);
            $matches = collect();
            foreach ($keys as $version => $key) {
                $row = ResultLookupKey::where('key_version', $version)->where('lookup_digest', $this->index->digest($version, $key, $exam->id, $tuple['symbol'], $tuple['dob']))->first();
                if ($row) {
                    $matches->push($row);
                }
            }
            abort_unless($matches->isNotEmpty() && $matches->pluck('student_result_id')->unique()->count() === 1 && $matches->pluck('publication_id')->unique()->count() === 1, 404, self::ERROR);
            [$result, $student, $class, $publication] = $this->guard($matches->first());
            abort_unless($class->exam_id === $exam->id && $result->participant->currentSymbol->symbol === $tuple['symbol'] && $student->dob->toDateString() === $tuple['dob'], 404, self::ERROR);
            // The database session must already be persisted by Laravel's session handler.
            abort_unless(DB::table('sessions')->where('id', $sessionId)->exists(), 503, 'Result access requires a server-side database session.');
            $token = bin2hex(random_bytes(32));
            $issued = now();
            ResultAccessGrant::forceCreate(['session_id' => $sessionId, 'token_digest' => hash('sha256', $token, true), 'publication_id' => $publication->id, 'student_result_id' => $result->id, 'student_id' => $student->id, 'identity_revision' => $student->identity_revision, 'grant_epoch' => $class->grant_epoch, 'issued_at' => $issued, 'expires_at' => $issued->copy()->addMinutes(15)]);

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
            [$result, , , $publication] = $this->guard($grant, $sessionId);
            // Deliberate public projection: no guardian/contact fields, IDs or private asset paths.
            $identity = array_intersect_key($result->identity_snapshot, array_flip(['student_code', 'full_name', 'class', 'section', 'session', 'symbol', 'roll_number', 'dob']));
            $school = array_intersect_key($publication->resultRun->school_snapshot, array_flip(['name', 'address', 'phone', 'email', 'principal_name']));
            $subjects = $result->subjectResults()->orderBy('id')->get()->map(fn ($s) => ['code' => $s->configuration_snapshot['code_snapshot'], 'name' => $s->configuration_snapshot['name_snapshot'], 'full_marks' => $s->subject_max, 'obtained' => $s->subject_obtained, 'grade' => $s->grade_code])->all();

            return ['school' => $school, 'identity' => $identity, 'exam' => $publication->examClass->examination->name, 'subjects' => $subjects, 'totals' => $result->only(['obtained_total', 'applicable_max_total', 'percentage_display', 'gpa_display', 'result_status', 'rank_number'])];
        }, 3);
    }
}
