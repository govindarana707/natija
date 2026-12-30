<?php

namespace Tests\Support;

use App\Models\ExamClass;

abstract class PublishedResultTestCase extends ResultWorkflowTestCase
{
    protected function verifiedRun(): ExamClass
    {
        config(['result_lookup.keys' => ['v1' => base64_encode(str_repeat('a', 32)), 'v2' => base64_encode(str_repeat('b', 32))], 'result_lookup.active_version' => 'v2']);
        $this->prepareResultSource();
        $this->openProcessing();
        $this->post('/admin/results/process', $this->resultPayload())->assertRedirect();
        $class = ExamClass::findOrFail($this->f['class']);
        $data = $this->resultPayload();
        unset($data['request_key']);
        $this->post('/admin/results/'.$class->result_generation.'/verify', $data + ['reason' => 'Synthetic separate review'])->assertRedirect();

        return $class->fresh();
    }

    protected function publicationPayload(ExamClass $class, array $changes = []): array
    {
        $class = ExamClass::findOrFail($this->f['class']);
        $data = $this->resultPayload();
        unset($data['request_key']);

        return array_replace($data + ['result_generation' => $class->result_generation, 'class_revision' => $class->revision, 'grant_epoch' => $class->grant_epoch, 'action' => 'publish', 'reason' => 'Synthetic publication review', 'backup_confirmed' => 1, 'backup_reference' => 'TEST-BACKUP-001'], $changes);
    }
}
