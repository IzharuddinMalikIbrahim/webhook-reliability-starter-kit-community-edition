<?php

namespace Tests\Unit;

use App\Services\SignatureService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SignatureServiceTest extends TestCase
{
    private SignatureService $signatures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signatures = new SignatureService;
    }

    public function test_a_generated_signature_verifies(): void
    {
        $payload = '{"id":"evt_1","type":"order.created"}';
        $secret = 'whsec_test_secret';

        $signature = $this->signatures->sign($payload, $secret);

        $this->assertStringStartsWith('t=', $signature);
        $this->assertStringContainsString(',v1=', $signature);
        $this->assertTrue($this->signatures->verify($payload, $secret, $signature));
    }

    public function test_a_tampered_payload_fails_verification(): void
    {
        $secret = 'whsec_test_secret';
        $signature = $this->signatures->sign('{"amount":100}', $secret);

        $this->assertFalse($this->signatures->verify('{"amount":999}', $secret, $signature));
    }

    public function test_a_signature_from_another_secret_fails_verification(): void
    {
        $payload = '{"id":"evt_1"}';
        $signature = $this->signatures->sign($payload, 'whsec_one');

        $this->assertFalse($this->signatures->verify($payload, 'whsec_two', $signature));
    }

    public function test_a_stale_timestamp_is_rejected(): void
    {
        $payload = '{"id":"evt_1"}';
        $secret = 'whsec_test_secret';
        $timestamp = Carbon::now()->subMinutes(10)->getTimestamp();

        $signature = $this->signatures->sign($payload, $secret, $timestamp);

        $this->assertFalse($this->signatures->verify($payload, $secret, $signature));
    }

    public function test_the_tolerance_can_be_overridden(): void
    {
        $payload = '{"id":"evt_1"}';
        $secret = 'whsec_test_secret';
        $timestamp = Carbon::now()->subMinutes(10)->getTimestamp();

        $signature = $this->signatures->sign($payload, $secret, $timestamp);

        $this->assertTrue($this->signatures->verify($payload, $secret, $signature, toleranceSeconds: 3600));
    }

    public function test_a_plain_hex_digest_of_the_payload_is_accepted(): void
    {
        $payload = '{"id":"evt_1"}';
        $secret = 'whsec_test_secret';
        $digest = hash_hmac('sha256', $payload, $secret);

        $this->assertTrue($this->signatures->verify($payload, $secret, $digest));
    }

    public function test_a_github_style_sha256_signature_is_accepted(): void
    {
        $payload = '{"id":"evt_1"}';
        $secret = 'whsec_test_secret';
        $digest = hash_hmac('sha256', $payload, $secret);

        $this->assertTrue($this->signatures->verify($payload, $secret, 'sha256='.$digest));
    }

    public function test_empty_values_are_rejected(): void
    {
        $this->assertFalse($this->signatures->verify('{}', '', 't=1,v1='.str_repeat('0', 64)));
        $this->assertFalse($this->signatures->verify('{}', 'whsec_secret', null));
        $this->assertFalse($this->signatures->verify('{}', 'whsec_secret', ''));
    }
}
