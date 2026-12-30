<?php

namespace App\Services\Results;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SessionGrants
{
    public const EMPTY_FIELDS = [
        'grant_result_id' => null,
        'grant_token_digest' => null,
        'grant_identity_revision' => null,
        'grant_epoch' => null,
        'grant_issued_at' => null,
        'grant_expires_at' => null,
    ];

    public static function revokeResults(string $column, int $id): void
    {
        DB::table('sessions')->whereIn('grant_result_id', function (Builder $query) use ($column, $id) {
            $query->select('id')->from('student_results')->where($column, $id);
        })->update(self::EMPTY_FIELDS);
    }

    public static function expire(): int
    {
        return DB::table('sessions')->where('grant_expires_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->update(self::EMPTY_FIELDS);
    }
}
