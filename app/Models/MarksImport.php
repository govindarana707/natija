<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarksImport extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['file_checksum', 'private_path', 'validation_report_path'];

    protected function casts(): array
    {
        return [
            'exam_subject_id' => 'integer', 'requested_by' => 'integer', 'cancelled_by' => 'integer',
            'expected_source_revision' => 'integer', 'expected_configuration_revision' => 'integer', 'expected_roster_revision' => 'integer',
            'size_bytes' => 'integer', 'row_count' => 'integer', 'metadata_snapshot' => 'array', 'outcome' => 'array',
            'applied_at' => 'immutable_datetime', 'delete_after' => 'immutable_datetime', 'cleaned_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class, 'exam_subject_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
