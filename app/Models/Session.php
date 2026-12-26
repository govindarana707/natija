<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Session extends Model
{
    protected $table = 'sessions';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected $hidden = ['id', 'payload', 'ip_address', 'user_agent'];

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'auth_version' => 'integer',
            'last_activity' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resultAccessGrants(): HasMany
    {
        return $this->hasMany(ResultAccessGrant::class, 'session_id');
    }
}
