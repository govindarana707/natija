<?php

namespace App\Services\Examinations;

use App\Models\Examination;
use RuntimeException;

/** Provisioning preflight; ordinary services still enforce all mutation rules. */
class OperationalPreparationGate
{
    public function check(?Examination $examination): void
    {
        if (! $examination || ! $examination->examClasses()->exists() || $examination->examClasses()->whereDoesntHave('examSubjects')->exists()) {
            throw new RuntimeException('Complete all examination class subject configuration before roster preparation.');
        }
        app(ExaminationScheduling::class)->configurationComplete($examination);
    }
}
