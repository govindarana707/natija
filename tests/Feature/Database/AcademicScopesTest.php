<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;

class AcademicScopesTest extends AcademicDatabaseTestCase
{
    public function test_names_are_unique_per_session_and_referenced_class_mode_is_locked(): void
    {
        $session = $this->academicSession();
        [$class, $label] = $this->scope($session);
        $this->assertSame('', $label);
        $this->rejected(fn () => $this->scope($session), 1062, 'uq_classes_session_name');
        [$later] = $this->scope($this->academicSession('2084'));
        $this->assertNotSame($class, $later);
        $actor = $this->actor();
        $record = $this->enrollmentRow($session, $class, '', $this->student(), $actor);
        $this->rejected(fn () => DB::table('enrollments')->insert(array_replace($record, ['section_label' => 'A'])), 1644, 'Section label');
        DB::table('enrollments')->insert($record);
        $this->rejected(fn () => DB::table('classes')->where('id', $class)->update(['section_mode' => 'Sectioned', 'revision' => 2]), 1644, 'immutable');
        $this->populatedRollbackRefused();
        $this->assertDatabaseHas('enrollments', ['class_id' => $class, 'section_label' => '']);
    }

    public function test_compulsory_subject_codes_are_global_and_restricted_after_assignment(): void
    {
        [$class] = $this->scope($this->academicSession());
        $subject = $this->subject($class);
        $this->rejected(fn () => $this->subject($class), 1062, 'uq_subjects_1');
        $this->rejected(fn () => DB::table('subjects')->where('id', $subject)->update(['is_active' => 2]), 3819, 'ck_subjects_is_active');
        $this->rejected(fn () => DB::table('subjects')->where('id', $subject)->update(['code' => ' math ']), 3819, 'ck_subjects_canonical');
        $this->assertFalse(Schema::hasTable('subject_offerings'));
        $this->assertFalse(Schema::hasTable('cohorts'));
    }
}
