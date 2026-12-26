<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultAccessGrant extends Model
{
    protected $table = 'result_access_grants';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['token_digest', 'session_id'];

    protected function casts(): array
    {
        return [
            'publication_id' => 'integer',
            'student_result_id' => 'integer',
            'student_id' => 'integer',
            'identity_revision' => 'integer',
            'grant_epoch' => 'integer',
            'issued_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class, 'publication_id');
    }

    public function studentResult(): BelongsTo
    {
        return $this->belongsTo(StudentResult::class, 'student_result_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
