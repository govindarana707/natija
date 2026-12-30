<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\AcademicDatabaseTestCase;

class MarksImportsFoundationTest extends AcademicDatabaseTestCase
{
    public function test_import_receipt_is_unique_and_immutable_across_requests(): void
    {
        $this->assertFalse(Schema::hasTable('marks_imports'));
        $event = [
            'actor_kind' => 'Staff', 'actor_id' => $this->actor(), 'entity_type' => 'ExamSubject',
            'entity_id' => 1, 'correlation_id' => (string) Str::uuid(), 'action' => 'marks.import_previewed',
            'after_data' => json_encode(['checksum' => str_repeat('a', 64)], JSON_THROW_ON_ERROR),
        ];
        DB::table('audit_events')->insert($event);
        $event['action'] = 'marks.import_applied';
        $receipt = DB::table('audit_events')->insertGetId($event);
        $this->rejected(fn () => DB::table('audit_events')->insert($event), 1062, 'uq_import_receipt');
        $this->rejected(fn () => DB::table('audit_events')->where('id', $receipt)->update(['action' => 'marks.import_cancelled']), 1644, 'append-only');
        $this->rejected(fn () => DB::table('audit_events')->where('id', $receipt)->delete(), 1644, 'append-only');
    }
}
