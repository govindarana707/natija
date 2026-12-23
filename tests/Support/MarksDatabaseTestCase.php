<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

abstract class MarksDatabaseTestCase extends ExaminationDatabaseTestCase
{
    protected const BANDS = '2026_12_22_000800_create_grading_bands.php';

    protected const DRAFTS = '2026_12_22_000900_create_marks_batches_and_entries.php';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000600_create_exam_configuration_and_schedules.php', '2026_12_22_000700_create_exam_roster_and_symbols.php', self::BANDS, self::DRAFTS] as $file) {
            $this->migrateFile($file);
        }
    }

    protected function marksFixture(): array
    {
        $f = $this->rosterFixture();
        $participantSubject = DB::table('participant_subjects')->insertGetId(['participant_id' => $f['participant'], 'exam_class_id' => $f['class'], 'class_offering_id' => $f['offering'], 'cohort_id' => $f['cohort'], 'exam_subject_id' => $f['examSubject']]);
        $batchRow = ['exam_subject_id' => $f['examSubject'], 'exam_class_id' => $f['class'], 'class_offering_id' => $f['offering'], 'cohort_id' => $f['cohort']];
        $batch = DB::table('marks_batches')->insertGetId($batchRow);
        $entryRow = ['batch_id' => $batch, 'participant_subject_id' => $participantSubject, 'exam_subject_id' => $f['examSubject'], 'cohort_id' => $f['cohort'], 'created_by' => $f['actor'], 'last_modified_by' => $f['actor']];

        return $f + compact('participantSubject', 'batchRow', 'batch', 'entryRow');
    }

    protected function secondMarksScope(array $f): array
    {
        $curriculum = $this->subjectOffering($f['offering'], 'SECOND-9', 'Compulsory');
        $examSubject = DB::table('exam_subjects')->insertGetId($this->examSubjectRow($f['class'], $f['offering'], $curriculum));
        $participantSubject = DB::table('participant_subjects')->insertGetId(['participant_id' => $f['participant'], 'exam_class_id' => $f['class'], 'class_offering_id' => $f['offering'], 'cohort_id' => $f['cohort'], 'exam_subject_id' => $examSubject]);
        $batch = DB::table('marks_batches')->insertGetId(array_replace($f['batchRow'], ['exam_subject_id' => $examSubject]));
        $entry = DB::table('marks_entries')->insertGetId(array_replace($f['entryRow'], ['batch_id' => $batch, 'participant_subject_id' => $participantSubject, 'exam_subject_id' => $examSubject]));

        return compact('examSubject', 'participantSubject', 'batch', 'entry');
    }

    protected function submissionRow(int $batch, int $actor, int $number = 1): array
    {
        return ['batch_id' => $batch, 'submission_no' => $number, 'draft_revision' => $number, 'submitted_by' => $actor, 'submitted_at' => '2026-07-16 01:00:00.123456'];
    }

    protected function snapshotRow(int $submission, int $entry): array
    {
        $draft = DB::table('marks_entries')->where('id', $entry)->first();

        return ['submission_id' => $submission, 'batch_id' => $draft->batch_id, 'marks_entry_id' => $entry, 'participant_subject_id' => $draft->participant_subject_id, 'theory_mark' => $draft->theory_mark, 'practical_mark' => $draft->practical_mark, 'theory_absent' => $draft->theory_absent, 'practical_absent' => $draft->practical_absent, 'author_id' => $draft->created_by, 'last_editor_id' => $draft->last_modified_by];
    }
}
