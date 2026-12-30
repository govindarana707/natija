<?php

namespace App\Services\Results;

use App\Models\ExamClass;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\Examinations\ExaminationMutation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LookupKeyMaintenance
{
    public function __construct(private LookupIndex $index) {}

    // Student correction holds the school and student locks before taking class locks.
    public function rekeyStudent(Student $student): int
    {
        abort_if(SchoolProfile::findOrFail(1)->lookup_maintenance, 409);
        $classes = ExamClass::where('result_state', 'Published')->whereHas('studentResults', fn ($q) => $q->where('student_id', $student->id))->orderBy('id')->lockForUpdate()->get();
        foreach ($classes as $class) {
            $record = $class->studentResults()->where('student_id', $student->id)->lockForUpdate()->sole();
            $record->forceFill($this->index->fields($record))->save();
        }
        SessionGrants::revokeResults('student_id', $student->id);

        return $classes->count();
    }

    public function apply(int $actorId, int $authVersion, array $data): array
    {
        abort_unless(in_array($data['mode'] ?? null, ['pause', 'rekey', 'verify', 'resume'], true) && trim($data['reason'] ?? '') !== '', 422);
        $keys = $this->index->keys();
        $versions = array_keys($keys);
        $expected = $data['key_versions'];
        sort($versions);
        sort($expected);
        abort_unless($versions === $expected && config('result_lookup.active_version') === $data['active_version'], 409, 'Key-ring configuration changed.');

        return DB::transaction(function () use ($actorId, $authVersion, $data, $versions) {
            $school = SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($actorId)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $authVersion, 403);
            Gate::forUser($actor)->authorize('access-admin-portal');
            if ($data['mode'] === 'pause') {
                $school->lookup_maintenance = true;
                $school->save();
            }
            if (in_array($data['mode'], ['rekey', 'resume'], true)) {
                abort_unless($school->lookup_maintenance, 409, 'Pause public access first.');
            }
            $classes = ExamClass::where('result_state', 'Published')->orderBy('id')->lockForUpdate()->get();
            $coverage = $created = $removed = 0;
            foreach ($classes as $class) {
                if ($data['mode'] === 'pause') {
                    break;
                }
                $results = $class->studentResults()->with('participant.student')->orderBy('id')->lockForUpdate()->get();
                abort_unless($results->isNotEmpty() && $results->count() === $class->participants()->where('roster_status', 'Included')->count(), 409, 'Incomplete lookup coverage.');
                $changed = false;
                foreach ($results as $record) {
                    $fields = $this->index->fields($record);
                    if ($record->lookup_version === $fields['lookup_version']) {
                        abort_unless($record->lookup_identity_revision === $fields['lookup_identity_revision'] && hash_equals($record->lookup_digest, $fields['lookup_digest']), 409, 'Lookup mismatch. Restore the original version secret.');
                    } else {
                        abort_unless($data['mode'] === 'rekey', 409, 'Full rekey requires maintenance and a new active version.');
                        $record->forceFill($fields)->save();
                        $changed = true;
                        $created++;
                        $removed++;
                    }
                    $coverage++;
                }
                if ($changed) {
                    SessionGrants::revokeResults('exam_class_id', $class->id);
                    $class->forceFill(['grant_epoch' => $class->grant_epoch + 1])->save();
                }
            }
            if ($data['mode'] === 'resume') {
                $school->lookup_maintenance = false;
                $school->save();
            }
            $outcome = ['mode' => $data['mode'], 'versions' => $versions, 'active_version' => $data['active_version'], 'publications' => $classes->count(), 'coverage' => $coverage, 'created' => $created, 'removed' => $removed];
            app(ExaminationMutation::class)->audit($actor, 'lookup.keys_'.$data['mode'], 'SchoolProfile', 1, $outcome + ['reason' => $data['reason']]);

            return $outcome;
        }, 3);
    }
}
