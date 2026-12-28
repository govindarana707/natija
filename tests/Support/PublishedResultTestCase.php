<?php

namespace Tests\Support;

use App\Models\ExamClass;
use App\Models\ResultRun;

abstract class PublishedResultTestCase extends ResultWorkflowTestCase
{
    protected function verifiedRun(): ResultRun
    {
        config(['result_lookup.keys' => ['v1' => base64_encode(str_repeat('a', 32)), 'v2' => base64_encode(str_repeat('b', 32))], 'result_lookup.active_version' => 'v2']);
        $this->prepareResultSource();
        $this->openProcessing();
        $this->post('/admin/results/process', $this->resultPayload())->assertRedirect();
        $run = ResultRun::sole();
        $data = $this->resultPayload();
        unset($data['request_key']);
        $this->post('/admin/results/'.$run->id.'/verify', $data + ['reason' => 'Synthetic separate review'])->assertRedirect();

        return $run->fresh();
    }

    protected function publicationPayload(ResultRun $run, array $changes = []): array
    {
        $class = ExamClass::findOrFail($this->f['class']);
        $data = $this->resultPayload();
        unset($data['request_key']);

        return array_replace($data + ['run_id' => $run->id, 'current_publication_id' => $class->current_publication_id ?? 0, 'grant_epoch' => $class->grant_epoch, 'action' => 'publish', 'reason' => 'Synthetic publication review', 'backup_confirmed' => 1, 'backup_reference' => 'TEST-BACKUP-001'], $changes);
    }
}
