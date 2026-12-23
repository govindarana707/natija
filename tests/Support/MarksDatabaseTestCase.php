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
}
