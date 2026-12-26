<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Publication extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'exam_class_id' => 'integer', 'result_run_id' => 'integer', 'supersedes_publication_id' => 'integer',
            'published_by' => 'integer', 'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    public function examClass(): BelongsTo
    {
        return $this->belongsTo(ExamClass::class);
    }

    public function resultRun(): BelongsTo
    {
        return $this->belongsTo(ResultRun::class);
    }

    public function supersedesPublication(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_publication_id');
    }

    public function replacements(): HasMany
    {
        return $this->hasMany(self::class, 'supersedes_publication_id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function lookupKeys(): HasMany
    {
        return $this->hasMany(ResultLookupKey::class, 'publication_id');
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(ResultAccessGrant::class, 'publication_id');
    }
}
