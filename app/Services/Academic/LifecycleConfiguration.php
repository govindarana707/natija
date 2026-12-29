<?php

namespace App\Services\Academic;

use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\SchoolClass;
use App\Services\Results\PublishedReadiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LifecycleConfiguration
{
    public function approve(int $actorId, int $version, array $data): void
    {
        DB::transaction(function () use ($actorId, $version, $data) {
            $actor = SessionWriteGuard::actor($actorId, $version);
            $class = SchoolClass::whereKey($data['class_id'])->lockForUpdate()->firstOrFail();
            abort_unless($class->status === 'Active' && in_array($class->session->status, ['Planned', 'Active'], true), 409);
            abort_unless($class->revision === (int) $data['expected_revision'], 409, 'Class configuration changed.');
            abort_if(AuditEvent::where('action', 'enrollment.lifecycle_applied')->where('after_data->source_class_id', $class->id)->where('after_data->configuration_used', 1)->exists(), 409, 'Progression configuration has already been used.');
            $examId = $data['progression_exam_class_id'] ?? null;
            if ($examId) {
                $source = ExamClass::whereKey($examId)->where('class_id', $class->id)->where('session_id', $class->session_id)->lockForUpdate()->firstOrFail();
                app(PublishedReadiness::class)->classResult($source);
            }
            $before = $class->only(['is_final_class', 'progression_exam_class_id']);
            $class->forceFill(['is_final_class' => (bool) $data['is_final_class'], 'progression_exam_class_id' => $examId]);
            if (! $class->isDirty()) {
                return;
            }
            $class->revision++;
            $class->save();
            AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'academic.progression_configured', 'entity_type' => 'SchoolClass', 'entity_id' => $class->id, 'correlation_id' => (string) Str::uuid(), 'reason' => $data['reason'], 'before_data' => $before, 'after_data' => $class->only(['is_final_class', 'progression_exam_class_id'])]);
        }, 3);
    }
}
