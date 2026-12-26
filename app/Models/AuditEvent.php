<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditEvent extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['before_data', 'after_data'];

    protected function casts(): array
    {
        return ['actor_id' => 'integer', 'entity_id' => 'integer', 'before_data' => 'array', 'after_data' => 'array', 'occurred_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
