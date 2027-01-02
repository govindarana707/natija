<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Examination extends Model
{
    public const RESULT_SYSTEMS = ['GPA', 'Percentage'];

    public function canSelectResultSystem(): bool
    {
        return in_array($this->status, ['Draft', 'Scheduled', 'In Progress', 'Marks Entry'], true)
            && ! $this->examClasses()->where('result_state', '<>', 'Pending')->exists()
            && ! $this->examClasses()->join('marks', 'marks.exam_class_id', '=', 'exam_classes.id')
                ->where(fn ($q) => $q->where('marks.revision', '>', 1)->orWhere('marks.status', '<>', 'Pending')
                    ->orWhereNotNull('author_id')->orWhereNotNull('theory_mark')->orWhereNotNull('practical_mark')
                    ->orWhere('theory_absent', 1)->orWhere('practical_absent', 1))->exists();
    }

    protected $table = 'examinations';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['session_id', 'type_code', 'name', 'name_normalized', 'starts_on', 'ends_on', 'symbol_bs_year'];

    protected function casts(): array
    {
        return [
            'session_id' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'symbol_bs_year' => 'integer',
            'revision' => 'integer',
            'configuration_locked_at' => 'immutable_datetime',
            'symbol_year_locked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function examClasses(): HasMany
    {
        return $this->hasMany(ExamClass::class, 'exam_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ExamParticipant::class, 'exam_id');
    }
}
