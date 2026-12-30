<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Ds09InfrastructureTest extends TestCase
{
    public function test_sync_failure_is_reported_without_payload_and_propagates(): void
    {
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('null', config('queue.failed.driver'));
        $this->assertNull(config('auth.passwords'));
        Log::spy();
        try {
            Queue::push(new FailingWork);
            $this->fail('Caller must receive the failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('private payload', $error->getMessage());
        }
        Log::shouldHaveReceived('error')->once()->with('Synchronous work failed.', [
            'connection' => 'sync', 'failure_type' => \RuntimeException::class,
        ]);
    }
}

class FailingWork
{
    public function handle(): void
    {
        throw new \RuntimeException('private payload');
    }
}
