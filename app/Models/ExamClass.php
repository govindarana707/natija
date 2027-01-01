<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamClass extends Model
{
    protected $table = 'exam_classes';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['exam_id', 'session_id', 'class_id', 'grading_version'];

    protected function casts(): array
    {
        return [
            'exam_id' => 'integer',
            'session_id' => 'integer',
            'class_id' => 'integer',
            'configuration_revision' => 'integer',
            'roster_revision' => 'integer',
            'source_revision' => 'integer',
            'roster_confirmed_by' => 'integer',
            'revision' => 'integer',
            'result_generation' => 'integer',
            'processed_source_revision' => 'integer',
            'verified_source_revision' => 'integer',
            'processed_by' => 'integer',
            'verified_by' => 'integer',
            'published_by' => 'integer',
            'withdrawn_by' => 'integer',
            'processed_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
            'grant_epoch' => 'integer',
            'roster_confirmed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function examination(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function rosterConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'roster_confirmed_by');
    }

    public function examSubjects(): HasMany
    {
        return $this->hasMany(ExamSubject::class, 'exam_class_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ExamParticipant::class, 'exam_class_id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(Mark::class, 'exam_class_id');
    }

    public function studentResults(): HasMany
    {
        return $this->hasMany(StudentResult::class);
    }

    public function hasOutput(): bool
    {
        return $this->result_state !== 'Pending';
    }

    public function allowsPublishedCorrection(): bool
    {
        return $this->isPublished() && in_array($this->examination->status, ['Processing', 'Completed'], true)
            && in_array($this->session->status, ['Planned', 'Active'], true);
    }

    public function isPublished(): bool
    {
        return $this->result_state === 'Published';
    }
}
