<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class OperationalProvisioningGuardTest extends TestCase
{
    public function test_explicit_execution_and_nonlocal_rejection(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['provision-academic.php', 'provision-operational.php', 'provision-staff-accounts.php'] as $script) {
            $preview = new Process([PHP_BINARY, $root.'/scripts/'.$script], $root);
            $preview->setTimeout(15);
            $preview->run();
            $this->assertTrue($preview->isSuccessful());
            $this->assertStringContainsString('requires --execute', $preview->getOutput());
            $denied = new Process([PHP_BINARY, $root.'/scripts/'.$script, '--execute'], $root, ['APP_ENV' => 'testing']);
            $denied->setTimeout(15);
            $denied->run();
            $this->assertFalse($denied->isSuccessful());
            $this->assertMatchesRegularExpression('/Local target required|Refusing unverified target/', $denied->getOutput().$denied->getErrorOutput());
        }
    }
}
