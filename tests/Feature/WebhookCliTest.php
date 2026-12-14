<?php

namespace Tests\Feature;

use App\Console\WebhookCli;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebhookCliTest extends TestCase
{
    use RefreshDatabase;

    public function test_help_lists_every_documented_command(): void
    {
        $output = $this->runCli(['webhook', 'help']);

        $this->assertStringContainsString('ReliaHook CLI', $output);

        foreach (['init', 'listen', 'test', 'replay', 'logs', 'inspect'] as $command) {
            $this->assertStringContainsString($command, $output);
        }
    }

    public function test_logs_lists_recent_events_and_marks_simulated_ones(): void
    {
        $source = Source::factory()->create();
        WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'event_type' => 'order.created',
            'is_simulated' => true,
        ]);

        $output = $this->runCli(['webhook', 'logs', '--source='.$source->slug]);

        $this->assertStringContainsString('EVENT TYPE', $output);
        $this->assertStringContainsString('order.created', $output);
        $this->assertStringContainsString('[simulated]', $output);
    }

    public function test_inspect_masks_sensitive_data_until_reveal_is_passed(): void
    {
        [$event, $delivery] = $this->makeEventWithAttempt();

        $masked = $this->runCli(['webhook', 'inspect', $event->idempotency_key]);
        $this->assertStringContainsString('masked', $masked);
        $this->assertStringContainsString('[masked]', $masked);
        $this->assertStringNotContainsString('Bearer cli-secret-token', $masked);
        $this->assertStringContainsString($delivery->uuid, $masked);

        $revealed = $this->runCli(['webhook', 'inspect', $event->idempotency_key, '--reveal']);
        $this->assertStringContainsString('VISIBLE', $revealed);
        $this->assertStringContainsString('Bearer cli-secret-token', $revealed);
    }

    public function test_json_output_masks_sensitive_values_unless_revealed(): void
    {
        [$event, $delivery] = $this->makeEventWithAttempt();

        $masked = $this->runCli(['webhook', 'inspect', $event->idempotency_key, '--json']);
        $this->assertStringContainsString('[masked]', $masked);
        $this->assertStringNotContainsString('Bearer cli-secret-token', $masked);
        $this->assertStringNotContainsString('super-secret', $masked);
        $this->assertStringContainsString($delivery->uuid, $masked);

        $revealed = $this->runCli(['webhook', 'inspect', $event->idempotency_key, '--json', '--reveal']);
        $this->assertStringContainsString('Bearer cli-secret-token', $revealed);
        $this->assertStringContainsString('super-secret', $revealed);

        $logs = $this->runCli(['webhook', 'logs', '--source='.$event->source->slug, '--json']);
        $this->assertStringContainsString('[masked]', $logs);
        $this->assertStringNotContainsString('Bearer cli-secret-token', $logs);
    }

    public function test_test_command_sends_a_signed_event_through_the_inbound_route(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $source = Source::factory()->create();
        Endpoint::factory()->create(['event_types' => null]);

        $output = $this->runCli([
            'webhook', 'test',
            '--source='.$source->slug,
            '--event=payment.success',
            '--payload={"data":{"transaction_id":"TRX-2002","amount":150000}}',
        ]);

        $this->assertStringContainsString('Signed event accepted', $output);
        $this->assertStringContainsString('payment.success', $output);

        $event = WebhookEvent::query()->latest('id')->firstOrFail();
        $this->assertSame('payment.success', $event->event_type);
        $this->assertSame('TRX-2002', $event->payload['data']['transaction_id']);
        $this->assertGreaterThanOrEqual(1, $event->deliveries()->count());
    }

    /**
     * @return array{0: WebhookEvent, 1: Delivery}
     */
    private function makeEventWithAttempt(): array
    {
        $source = Source::factory()->create();
        $event = WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'idempotency_key' => 'evt_cli_inspect',
            'headers' => [
                'authorization' => 'Bearer cli-secret-token',
                'content-type' => 'application/json',
            ],
            'payload' => ['event' => 'payment.success', 'data' => ['token' => 'super-secret']],
        ]);

        $delivery = Delivery::factory()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => Endpoint::factory()->create()->id,
        ]);

        DeliveryAttempt::factory()->create([
            'delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'response_status' => 500,
            'successful' => false,
            'error_message' => 'Endpoint responded with HTTP 500.',
        ]);

        return [$event, $delivery];
    }

    /**
     * @param  list<string>  $argv
     */
    private function runCli(array $argv): string
    {
        ob_start();

        try {
            $exitCode = (new WebhookCli($this->app))->run($argv);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertSame(0, $exitCode, $output);

        return $output;
    }
}
