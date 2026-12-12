<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\SignatureService;
use App\Services\WebhookDeliveryService;
use App\Support\Telemetry\Telemetry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TelemetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracing_is_a_no_op_by_default_but_identifiers_are_recorded(): void
    {
        Queue::fake();
        Http::fake();

        [$user, $project] = $this->owner();
        $source = Source::factory()->create(['project_id' => $project->id]);
        Endpoint::factory()->create(['project_id' => $project->id, 'event_types' => null]);

        $response = $this->sendSigned($source, ['id' => 'evt_trace_off', 'type' => 'order.created']);

        $response->assertStatus(202);
        $event = WebhookEvent::query()->firstOrFail();

        $this->assertNotNull($event->trace_id);
        $this->assertSame($event->trace_id, $response->json('trace_id'));

        $delivery = Delivery::query()->firstOrFail();
        $this->assertSame($event->trace_id, $delivery->trace_id);

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/v1/traces'));
        $this->assertSame($organizationId = $user->organizations()->first()->id, $project->organization_id);
        $this->assertNotNull($organizationId);
    }

    public function test_enabled_tracing_exports_otlp_spans_and_propagates_traceparent(): void
    {
        Queue::fake();

        config()->set('webhooks.telemetry.enabled', true);
        config()->set('webhooks.telemetry.endpoint', 'https://otel.test');
        app()->forgetInstance(Telemetry::class);

        Http::fake([
            'https://otel.test/*' => Http::response('', 200),
            'https://receiver.test/*' => Http::response(['ok' => true], 200),
        ]);

        [, $project] = $this->owner();
        $source = Source::factory()->create(['project_id' => $project->id]);
        $endpoint = Endpoint::factory()->create([
            'project_id' => $project->id,
            'event_types' => null,
            'url' => 'https://receiver.test/hook',
        ]);

        $this->sendSigned($source, ['id' => 'evt_trace_on', 'type' => 'order.created'])->assertStatus(202);

        $delivery = Delivery::query()->firstOrFail();
        app(WebhookDeliveryService::class)->attempt($delivery);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'https://otel.test/v1/traces')
            && $request['resourceSpans'][0]['scopeSpans'][0]['spans'][0]['name'] !== null);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://receiver.test/hook'
            && preg_match('/^00-[0-9a-f]{32}-[0-9a-f]{16}-01$/', (string) $request->header('traceparent')[0]) === 1);

        $this->assertNotNull($delivery->attempts()->first()?->trace_id);
        $this->assertSame($delivery->trace_id, $delivery->attempts()->first()?->trace_id);
        $this->assertNotNull($endpoint->id);
    }

    /**
     * @return array{0: User, 1: Project}
     */
    private function owner(): array
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => OrganizationRole::Owner->value]);

        return [$user, $project];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendSigned(Source $source, array $payload): TestResponse
    {
        $body = (string) json_encode($payload);
        $signature = app(SignatureService::class)->sign($body, $source->secret);

        return $this->call('POST', route('webhooks.inbound', $source), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $body);
    }
}
