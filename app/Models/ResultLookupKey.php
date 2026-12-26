<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultLookupKey extends Model
{
    protected $table = 'result_lookup_keys';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['lookup_digest'];

    protected function casts(): array
    {
        return [
            'publication_id' => 'integer',
            'student_result_id' => 'integer',
            'identity_revision' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class, 'publication_id');
    }

    public function studentResult(): BelongsTo
    {
        return $this->belongsTo(StudentResult::class, 'student_result_id');
    }
}
