<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipantSymbol extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'participant_id' => 'integer',
            'allocation_bs_year' => 'integer',
            'current_guard' => 'integer',
            'allocated_by' => 'integer',
            'is_current' => 'boolean',
            'allocated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ExamParticipant::class, 'participant_id');
    }

    public function allocatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }
}
