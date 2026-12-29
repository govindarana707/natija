<?php

namespace Database\Support;

use Illuminate\Database\Connection;
use RuntimeException;

/** Fixed DS03 mapping: query builder only, never credential casts or model events. */
final class TeacherIdentityConsolidation
{
    public const PROFILE = [
        'id' => 'legacy_teacher_id', 'teacher_code' => 'teacher_code', 'full_name' => 'full_name',
        'gender' => 'gender', 'dob' => 'dob', 'phone' => 'phone', 'email' => 'profile_email',
        'address' => 'address', 'qualification' => 'qualification', 'designation' => 'designation',
        'joining_date' => 'joining_date', 'photo_path' => 'photo_path', 'employment_status' => 'employment_status',
        'created_at' => 'teacher_created_at', 'updated_at' => 'teacher_updated_at',
    ];

    public static function preflight(Connection $db): void
    {
        if ($db->getDriverName() !== 'mysql' || ! $db->getSchemaBuilder()->hasTable('teachers')) {
            throw new RuntimeException('DS03 requires the original local MySQL teacher schema.');
        }
        if ($db->table('teachers as t')->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->where(fn ($q) => $q->whereNull('u.id')->orWhereRaw('BINARY u.role <> ?', ['Teacher']))->exists()
            || $db->table('users as u')->where('role', 'Teacher')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('teachers as t')->whereColumn('t.user_id', 'u.id'))->exists()) {
            throw new RuntimeException('DS03 refused: every Teacher needs exactly one existing account/profile pair.');
        }
        $foreign = $db->select("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.key_column_usage WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='teachers'");
        foreach ($foreign as $key) {
            if ($key->TABLE_NAME !== 'teacher_assignments' || $key->COLUMN_NAME !== 'teacher_id') {
                throw new RuntimeException('DS03 refused: unexpected Teacher foreign-key consumer.');
            }
        }
    }

    public static function verifyProfiles(Connection $db): void
    {
        foreach ($db->table('teachers')->orderBy('id')->get() as $teacher) {
            $account = $db->table('users')->where('id', $teacher->user_id)->first();
            if (! $account || $account->role !== 'Teacher') {
                throw new RuntimeException('DS03 account mapping mismatch.');
            }
            foreach (self::PROFILE as $old => $new) {
                if ($teacher->$old !== $account->$new && ! ($teacher->$old !== null && $account->$new !== null && (string) $teacher->$old === (string) $account->$new)) {
                    throw new RuntimeException('DS03 profile preservation mismatch: '.$old);
                }
            }
        }
        if ($db->table('users')->whereNotNull('legacy_teacher_id')->count() !== $db->table('teachers')->count()) {
            throw new RuntimeException('DS03 legacy mapping cardinality mismatch.');
        }
    }
}
