<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AdminPreviewDataTest extends TestCase
{
    public function test_preview_source_separators_are_valid_utf8(): void
    {
        foreach (['admin/academic-sessions.blade.php', 'layouts/admin.blade.php'] as $file) {
            $source = file_get_contents(__DIR__.'/../../resources/views/'.$file);
            $this->assertSame(1, preg_match('//u', $source), $file);
            $this->assertStringContainsString(' · ', $source);
        }
    }

    public function test_mock_progress_and_pending_tasks_match_their_examination_states(): void
    {
        $preview = require __DIR__.'/../../resources/data/admin-preview.php';

        foreach ($preview['examinations'] as $examination) {
            $this->assertSame((int) round($examination['completed'] / $examination['total'] * 100), $examination['percentage']);
            $this->assertLessThanOrEqual($examination['total'], $examination['completed']);

            if (in_array($examination['status'], ['published', 'verification-pending'], true)) {
                $this->assertSame($examination['total'], $examination['completed']);
            }
        }

        foreach ($preview['pendingWork'] as $task) {
            $examination = $preview['examinations'][$task['examination']];
            $this->assertSame($task['action'] === 'marks' ? 'marks-pending' : 'verification-pending', $examination['status']);
        }

        $this->assertSame(count($preview['examinations']), $preview['statistics'][3]['value']);
        $this->assertSame('marks-pending', $preview['examinations'][$preview['activeExamination']]['status']);
        $this->assertSame('final', $preview['activeExamination']);
        $this->assertSame('published', $preview['examinations']['first-terminal']['status']);
        $this->assertSame('verification-pending', $preview['examinations']['second-terminal']['status']);
    }
}
