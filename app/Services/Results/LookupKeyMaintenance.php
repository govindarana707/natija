<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\Publication;
use App\Models\ResultAccessGrant;
use App\Models\ResultLookupKey;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\User;
use App\Services\Examinations\ExaminationMutation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LookupKeyMaintenance
{
    public function __construct(private LookupIndex $index) {}

    private function fields(Publication $publication, StudentResult $result, string $version, string $key): array
    {
        $participant = $result->participant;
        $student = $participant->student;
        $run = $publication->resultRun;
        abort_unless($run->status === 'Complete' && $run->rank_ready && $run->verified_at && $run->verified_source_revision === $run->source_revision && $result->result_run_id === $run->id && $result->exam_class_id === $publication->exam_class_id && $participant->roster_status === 'Included' && $participant->currentSymbol && ($result->identity_snapshot['symbol'] ?? null) === $participant->currentSymbol->symbol, 409, 'Published lookup source is inconsistent.');

        return ['publication_id' => $publication->id, 'student_result_id' => $result->id, 'key_version' => $version, 'lookup_digest' => $this->index->digest($version, $key, $participant->exam_id, $participant->currentSymbol->symbol, $student->dob->toDateString()), 'identity_revision' => $student->identity_revision];
    }

    // Caller holds school, actor, student and affected class locks in the established order.
    public function rekeyStudent(Student $student): int
    {
        $keys = $this->index->keys();
        $results = StudentResult::whereHas('participant', fn ($p) => $p->where('student_id', $student->id))->orderBy('id')->get();
        $current = Publication::whereIn('id', ExamClass::whereIn('id', $results->pluck('exam_class_id'))->whereNotNull('current_publication_id')->select('current_publication_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('result_run_id');
        ResultLookupKey::whereIn('student_result_id', $results->pluck('id'))->delete();
        $count = 0;
        foreach ($results as $result) {
            $publication = $current->get($result->result_run_id);
            if (! $publication) {
                continue;
            }
            foreach ($keys as $version => $key) {
                ResultLookupKey::forceCreate($this->fields($publication, $result, $version, $key));
                $count++;
            }
        }
        ResultAccessGrant::where('student_id', $student->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'identity_corrected']);

        return $count;
    }

    public function apply(int $actorId, int $authVersion, array $data): array
    {
        abort_unless(in_array($data['mode'] ?? null, ['stage', 'verify', 'prune'], true) && trim($data['reason'] ?? '') !== '', 422);
        $keys = $this->index->keys();
        $versions = array_keys($keys);
        $expected = $data['key_versions'];
        sort($versions);
        sort($expected);
        abort_unless($versions === $expected && config('result_lookup.active_version') === $data['active_version'], 409, 'Key-ring configuration changed.');

        return DB::transaction(function () use ($actorId, $authVersion, $data, $keys, $versions) {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($actorId)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $authVersion, 403);
            Gate::forUser($actor)->authorize('access-admin-portal');
            Student::whereIn('id', DB::table('student_results as r')->join('exam_participants as p', 'p.id', '=', 'r.participant_id')->join('exam_classes as c', 'c.id', '=', 'r.exam_class_id')->join('publications as pub', 'pub.id', '=', 'c.current_publication_id')->whereColumn('pub.result_run_id', 'r.result_run_id')->select('p.student_id'))->orderBy('id')->lockForUpdate()->get(['id']);
            $classes = ExamClass::whereNotNull('current_publication_id')->orderBy('id')->lockForUpdate()->get();
            $created = 0;
            $removed = 0;
            $coverage = 0;
            foreach ($classes as $class) {
                $pub = Publication::whereKey($class->current_publication_id)->where('exam_class_id', $class->id)->lockForUpdate()->firstOrFail();
                $results = $pub->resultRun->studentResults()->with('participant.student', 'participant.currentSymbol')->orderBy('id')->get();
                $changed = false;
                foreach ($keys as $version => $key) {
                    foreach ($results as $result) {
                        $fields = $this->fields($pub, $result, $version, $key);
                        $row = ResultLookupKey::where('publication_id', $pub->id)->where('student_result_id', $result->id)->where('key_version', $version)->lockForUpdate()->first();
                        if ($row) {
                            abort_unless($row->identity_revision === $fields['identity_revision'] && hash_equals($row->lookup_digest, $fields['lookup_digest']), 409, 'Existing key version/index differs. Restore its original secret or reconcile identity evidence; never overwrite a version secret.');
                        } elseif ($data['mode'] === 'stage') {
                            ResultLookupKey::forceCreate($fields);
                            $created++;
                            $changed = true;
                        } else {
                            abort(409, 'Current-publication key coverage is incomplete. Stage before activation/retirement.');
                        }
                        $coverage++;
                    }
                    abort_unless(ResultLookupKey::where('publication_id', $pub->id)->where('key_version', $version)->count() === $results->count(), 409, 'Unexpected lookup rows require reconciliation.');
                }
                if ($data['mode'] === 'prune') {
                    $deleted = ResultLookupKey::where('publication_id', $pub->id)->whereNotIn('key_version', $versions)->delete();
                    $removed += $deleted;
                    $changed = $changed || $deleted > 0;
                }
                if ($changed) {
                    ResultAccessGrant::where('publication_id', $pub->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoke_reason' => 'lookup_key_rotation']);
                    $class->forceFill(['grant_epoch' => $class->grant_epoch + 1])->save();
                }
            }
            $outcome = ['mode' => $data['mode'], 'versions' => $versions, 'active_version' => $data['active_version'], 'publications' => $classes->count(), 'coverage' => $coverage, 'created' => $created, 'removed' => $removed];
            app(ExaminationMutation::class)->audit($actor, 'lookup.keys_'.$data['mode'], 'SchoolProfile', 1, $outcome + ['reason' => $data['reason']]);

            return $outcome;
        }, 3);
    }
}
