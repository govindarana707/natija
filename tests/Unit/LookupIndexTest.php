<?php

namespace Tests\Unit;

use App\Services\Results\LookupIndex;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class LookupIndexTest extends TestCase
{
    public function test_canonicalization_preserves_zeroes_and_rejects_invalid_dates_and_non_ascii(): void
    {
        $index = new LookupIndex;
        $this->assertSame(['code' => 'EXM000001', 'symbol' => '0001-A', 'dob' => '2010-01-02'], $index->canonical(' exm000001 ', ' 0001-a ', '2010-01-02'));
        foreach (['2010-02-30', '2010/01/02', '0000-01-01', '2099-01-01'] as $date) {
            $this->assertNull($index->canonical('EXM000001', '0001-A', $date));
        }
        $this->assertNull($index->canonical('EXM1', 'A', '2010-01-02'));
        $this->assertNull($index->canonical('EXM000001', [], '2010-01-02'));
        $this->assertNull($index->canonical('EXM000001', "A\xC2\xA0B", '2010-01-02'));
        $key = str_repeat('a', 32);
        $this->assertNotSame($index->digest('v1', $key, 1, '001', '2010-01-02'), $index->digest('v1', $key, 1, '01', '2010-01-02'));
        $this->assertNotSame($index->digest('v1', $key, 1, '001', '2010-01-02'), $index->digest('v2', $key, 1, '001', '2010-01-02'));
    }

    public function test_missing_short_and_reused_application_secrets_fail_closed(): void
    {
        $key = str_repeat('a', 32);
        config(['app.key' => 'base64:'.base64_encode($key), 'result_lookup.active_version' => 'v1']);
        foreach ([[], ['v1' => base64_encode('short')], ['v1' => base64_encode($key)]] as $keys) {
            config(['result_lookup.keys' => $keys]);
            try {
                app(LookupIndex::class)->keys();
                $this->fail('Expected fail-closed key configuration');
            } catch (HttpExceptionInterface $e) {
                $this->assertSame(503, $e->getStatusCode());
            }
        }
    }
}
