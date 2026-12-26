<?php

namespace App\Services\Staff;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Str;

class StaffAudit
{
    private const FIELDS = ['role', 'status', 'must_change_password', 'auth_version'];

    public static function snapshot(User $user): array
    {
        return $user->only(self::FIELDS);
    }

    public static function record(User $actor, User $target, string $action, array $before = []): void
    {
        AuditEvent::forceCreate([
            'actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $action,
            'entity_type' => 'User', 'entity_id' => $target->id, 'correlation_id' => (string) Str::uuid(),
            'before_data' => array_intersect_key($before, array_flip(self::FIELDS)),
            'after_data' => $target->only(self::FIELDS), 'occurred_at' => now(),
        ]);
    }
}
