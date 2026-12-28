<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgressionPolicy extends Model
{
    public $timestamps = false;

    protected $table = 'progression_policies';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['approved_by' => 'integer', 'approved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(ClassProgressionRule::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
