<?php

namespace App\Models;

use App\Services\Results\ExactArithmetic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentResult extends Model
{
    protected $table = 'student_results';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['comparability_signature', 'lookup_digest', 'document_digest', 'document_snapshot'];

    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'exam_class_id' => 'integer',
            'participant_id' => 'integer',
            'rank_number' => 'integer',
            'applicable_max_total' => 'decimal:2',
            'obtained_total' => 'decimal:2',
            'percentage_display' => 'decimal:2',
            'credit_sum' => 'decimal:2',
            'gpa_display' => 'decimal:2',
            'weighted_grade_sum' => 'decimal:4',
            'document_snapshot' => 'array',
            'lookup_identity_revision' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class, 'exam_class_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ExamParticipant::class, 'participant_id');
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(ResultAccessGrant::class, 'student_result_id');
    }

    public function document(): array
    {
        $document = $this->document_snapshot;
        abort_unless(is_array($document) && hash_equals($this->document_digest, self::digest($document)), 409, 'Sealed result evidence mismatch.');

        return $document;
    }

    public static function digest(array $document): string
    {
        return hash('sha256', ExactArithmetic::canonical($document), true);
    }
}
