<?php

namespace App\Services\Examinations;

use App\Models\Examination;
use RuntimeException;

/** Provisioning pause, not a new scheduling or roster business rule. */
class OperationalPreparationGate
{
    public function check(?Examination $examination): void
    {
        if (! $examination || $examination->examClasses()->whereNull('roster_confirmed_at')->exists()) {
            throw new RuntimeException('Examination provisioning paused: pre-finalization scheduling and scoped EXM000001 recovery require explicit contract approval. Existing scheduling requires finalized applicability. No configuration or roster writes attempted.');
        }
    }
}
