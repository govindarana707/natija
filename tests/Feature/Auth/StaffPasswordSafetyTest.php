<?php

namespace Tests\Feature\Auth;

use App\Rules\StaffPassword;
use App\Validation\FailClosedPasswordVerifier;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StaffPasswordSafetyTest extends TestCase
{
    public function test_passphrases_use_only_a_padded_hash_prefix_and_common_passwords_are_rejected(): void
    {
        Http::preventStrayRequests();
        $phrase = 'an independent synthetic passphrase';
        $common = 'password123456';
        $commonHash = strtoupper(sha1($common));
        Http::fake(fn () => Http::response(substr($commonHash, 5).':12500'));
        $rules = ['password' => ['bail', 'required', 'string', ...StaffPassword::rules()]];
        $this->assertTrue(Validator::make(['password' => $phrase], $rules)->passes());
        $this->assertInstanceOf(FailClosedPasswordVerifier::class, app(UncompromisedVerifier::class));
        $this->assertFalse(Validator::make(['password' => $common], $rules)->passes());
        $this->assertFalse(Validator::make(['password' => 'short'], $rules)->passes());
        $this->assertFalse(Validator::make(['password' => str_repeat('x', 73)], $rules)->passes());
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.pwnedpasswords.com/range/'.substr(strtoupper(sha1($phrase)), 0, 5)
            && $request->hasHeader('Add-Padding', 'true') && $request->body() === '');
        foreach (Http::recorded() as [$request]) {
            $this->assertMatchesRegularExpression('~^https://api\.pwnedpasswords\.com/range/[A-F0-9]{5}$~', $request->url());
            $this->assertStringNotContainsString($phrase, $request->url().$request->body());
            $this->assertStringNotContainsString($common, $request->url().$request->body());
        }
    }

    public function test_unavailable_or_malformed_breach_responses_fail_closed_without_false_breach_claims(): void
    {
        Http::preventStrayRequests();
        $outcome = 503;
        Http::fake(function () use (&$outcome) {
            return $outcome === 'connection' ? throw new ConnectionException('Synthetic outage') : Http::response('malformed', $outcome);
        });
        foreach ([503, 200, 'connection'] as $outcome) {
            try {
                Validator::make(['password' => 'independent synthetic phrase'], ['password' => StaffPassword::rules()])->validate();
                $this->fail('An unverified password must not be accepted.');
            } catch (ValidationException $error) {
                $this->assertSame(['password' => ['Password safety verification is unavailable. Please try again later.']], $error->errors());
            }
        }
    }
}
