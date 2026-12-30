<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Session extends Model
{
    protected $table = 'sessions';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['id', 'payload', 'ip_address', 'user_agent', 'grant_token_digest'];

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'auth_version' => 'integer',
            'last_activity' => 'integer',
            'grant_issued_at' => 'immutable_datetime',
            'grant_expires_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
