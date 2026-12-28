<?php

namespace App\Services\Academic;

use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Examinations\ExaminationMutation;
use App\Services\Results\PublishedReadiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CloseAcademicSession
{
    public function apply(int $actorId, int $version, int $id, array $data): void
    {
        DB::transaction(function () use ($actorId, $version, $id, $data): void {
            $actor = SessionWriteGuard::actor($actorId, $version);
            Student::whereIn('id', Enrollment::where('session_id', $id)->select('student_id'))->orderBy('id')->lockForUpdate()->get(['id']);
            $session = AcademicSession::whereKey($id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('close', $session);
            abort_unless($session->getRawOriginal('updated_at') === $data['expected_updated_at'] && now('Asia/Kathmandu')->toDateString() > $session->ends_on->toDateString(), 409, 'Session changed or academic period has not ended.');
            abort_if($session->enrollments()->whereIn('status', ['Pending', 'Active'])->exists(), 409, 'Resolve every Pending/Active enrollment explicitly before closure.');
            $offerings = $session->classOfferings()->orderBy('id')->lockForUpdate()->get();
            foreach ($offerings as $offering) {
                $offering->cohorts()->orderBy('id')->lockForUpdate()->get();
            }
            $exams = $session->examinations()->orderBy('id')->lockForUpdate()->get();
            foreach ($exams as $exam) {
                abort_unless(in_array($exam->status, ['Completed', 'Archived'], true), 409, 'Every examination must be resolved.');
                app(PublishedReadiness::class)->examination($exam);
            }
            $session->status = 'Completed';
            $session->save();
            app(ExaminationMutation::class)->audit($actor, 'academic.session_closed', 'AcademicSession', $id, ['reason' => $data['reason'], 'from' => 'Active', 'to' => 'Completed', 'examination_ids' => $exams->pluck('id')->all()]);
        }, 3);
    }
}
