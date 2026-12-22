<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdentifierSequence extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['next_number' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
