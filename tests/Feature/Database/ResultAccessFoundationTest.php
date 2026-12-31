<?php

namespace Tests\Feature\Database;

use App\Models\StudentResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PublishedResultTestCase;

class ResultAccessFoundationTest extends PublishedResultTestCase
{
    public function test_session_keys_are_case_sensitive_and_grants_are_atomic_and_short_lived(): void
    {
        $sessions = DB::table('sessions');
        $row = ['payload' => 'synthetic', 'last_activity' => time()];
        $this->rejected(fn () => $sessions->insert($row + ['id' => 'unknown', 'user_id' => 99999]), 1452, 'sessions');
        foreach (['Grant', 'grant'] as $key) {
            $sessions->insert($row + ['id' => $key]);
        }
        $this->assertSame(2, $sessions->whereIn('id', ['Grant', 'grant'])->count());
        $this->rejected(fn () => DB::table('sessions')->where('id', 'Grant')->update(['grant_epoch' => 1]), 3819, 'ck_grant_fields');
        $this->populatedRollbackRefused();
        $this->assertSame('synthetic', DB::table('sessions')->where('id', 'Grant')->value('payload'));
    }

    public function test_binary_lookup_is_unique_versioned_scoped_and_private(): void
    {
        $class = $this->verifiedRun();
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $results = StudentResult::orderBy('id')->get();
        $this->assertCount(4, $results);
        $first = $results->first();
        $this->assertSame(32, strlen($first->lookup_digest));
        $this->assertSame('v2', $first->lookup_version);
        foreach (['comparability_signature', 'lookup_digest', 'document_digest', 'document_snapshot'] as $field) {
            $this->assertArrayNotHasKey($field, $first->toArray());
        }
        $this->assertJson($first->toJson());
        $this->assertSame($class->id, $first->examClass->id);
        $this->assertFalse(Schema::hasTable('result_lookup_keys'));
        $this->assertTrue(Schema::hasIndex('student_results', ['lookup_version', 'lookup_digest'], 'unique'));
        $this->rejected(fn () => DB::table('student_results')->where('id', $results[1]->id)->update(['lookup_digest' => $first->lookup_digest]), 1062, 'uq_lookup');
        $this->populatedRollbackRefused();
    }
}
