<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;

abstract class Ds04DatabaseTestCase extends AcademicDatabaseTestCase
{
    protected function initializeFoundation(): void
    {
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'academic_testing', '--force' => true]), Artisan::output());
        $this->withoutVite();
    }
}
