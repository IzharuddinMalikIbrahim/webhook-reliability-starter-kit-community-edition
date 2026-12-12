<?php

namespace Database\Seeders;

use App\Enums\CircuitState;
use App\Enums\DeliveryStatus;
use App\Enums\OrganizationRole;
use App\Enums\QueuePriority;
use App\Enums\WebhookEventStatus;
use App\Models\ApiKey;
use App\Models\DeadLetterEntry;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\Organization;
use App\Models\Project;
use App\Models\QueueControl;
use App\Models\QueueWorkerHeartbeat;
use App\Models\Source;
use App\Models\UsageCounter;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\DeadLetterService;
use App\Services\EndpointHealthService;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Acme Commerce',
            'slug' => 'acme',
            'description' => 'Primary demo organization with production webhook traffic.',
            'monthly_event_quota' => 5000,
            'monthly_delivery_quota' => 20000,
        ]);

        $project = Project::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Production',
            'slug' => 'production',
            'description' => 'Live payment and fulfillment integrations.',
        ]);

        app(TenantContext::class)->set($organization, $project, OrganizationRole::Owner);

        User::query()->each(function (User $user) use ($organization): void {
            $organization->members()->syncWithoutDetaching([
                $user->id => ['role' => OrganizationRole::Owner->value],
            ]);
        });

        ApiKey::generate($organization, $project, User::query()->first(), 'Production API key', ['events:read', 'events:write']);

        [$legacyKey] = ApiKey::generate($organization, $project, User::query()->first(), 'Legacy integration key');
        $legacyKey->revoke();

        $this->seedSecondOrganization();

        $sources = [
            Source::query()->create([
                'name' => 'Stripe Payments',
                'slug' => 'stripe',
                'provider' => 'stripe',
                'description' => 'Payment lifecycle events from Stripe.',
                'secret' => 'whsec_demo_stripe_4f9c2a7e1b6d8c3a',
                'signature_header' => 'X-Webhook-Signature',
                'is_active' => true,
                'last_event_at' => now()->subMinutes(6),
            ]),
            Source::query()->create([
                'name' => 'Shopify Orders',
                'slug' => 'shopify',
                'provider' => 'shopify',
                'description' => 'Order and fulfilment events from our storefront.',
                'secret' => 'whsec_demo_shopify_9a1b7d4f2c8e6a3b',
                'signature_header' => 'X-Webhook-Signature',
                'is_active' => true,
                'last_event_at' => now()->subMinutes(21),
            ]),
            Source::query()->create([
                'name' => 'Billing Service',
                'slug' => 'billing',
                'provider' => 'internal',
                'description' => 'Internal invoicing and subscription events.',
                'secret' => 'whsec_demo_billing_2f8e6c1a9d4b7e5c',
                'signature_header' => 'X-Webhook-Signature',
                'is_active' => true,
                'last_event_at' => now()->subHours(2),
            ]),
        ];

        $endpoints = [
            Endpoint::query()->create([
                'name' => 'CRM Sync',
                'url' => 'https://httpbin.org/post',
                'description' => 'Creates or updates customer records in the CRM.',
                'secret' => 'whsec_demo_crm_6c2a9f4e8b1d7a5f',
                'event_types' => ['order.created', 'payment.succeeded', 'customer.created'],
                'max_attempts' => 5,
                'timeout_seconds' => 10,
                'queue_priority' => QueuePriority::High,
                'max_requests_per_second' => 20,
                'max_concurrent_requests' => 8,
                'circuit_failure_threshold' => 4,
                'circuit_cooldown_seconds' => 45,
                'ordering_enabled' => true,
                'ordering_key_path' => 'data.order_id',
                'is_active' => true,
                'last_success_at' => now()->subMinutes(12),
            ]),
            Endpoint::query()->create([
                'name' => 'Analytics Pipeline',
                'url' => 'https://httpbin.org/status/503',
                'description' => 'Streams every event into the warehouse. Currently degraded.',
                'secret' => 'whsec_demo_analytics_1d7b5e9c3f6a2e4d',
                'event_types' => null,
                'max_attempts' => 4,
                'timeout_seconds' => 8,
                'queue_name' => 'webhooks.analytics',
                'queue_priority' => QueuePriority::Normal,
                'max_requests_per_second' => 5,
                'max_concurrent_requests' => 3,
                'circuit_failure_threshold' => 5,
                'circuit_cooldown_seconds' => 90,
                'circuit_state' => CircuitState::Open,
                'consecutive_failures' => 6,
                'circuit_opened_at' => now()->subMinutes(3),
                'cooldown_until' => now()->addMinutes(2),
                'ordering_enabled' => true,
                'ordering_key_path' => 'data.order_id',
                'is_active' => true,
                'last_failure_at' => now()->subMinutes(4),
            ]),
            Endpoint::query()->create([
                'name' => 'Local Dev Listener',
                'url' => 'http://localhost:9090/webhooks',
                'description' => 'Developer machine used for local webhook debugging.',
                'secret' => 'whsec_demo_local_f8a3c6e1b9d7a2c4',
                'event_types' => ['order.created'],
                'max_attempts' => 3,
                'timeout_seconds' => 5,
                'queue_priority' => QueuePriority::Low,
                'max_requests_per_second' => 3,
                'max_concurrent_requests' => 2,
                'circuit_failure_threshold' => 3,
                'circuit_cooldown_seconds' => 30,
                'is_active' => true,
                'last_failure_at' => now()->subHours(1),
            ]),
        ];

        $eventTypes = ['order.created', 'payment.succeeded', 'customer.created', 'invoice.paid', 'shipment.updated'];

        for ($index = 0; $index < 30; $index++) {
            $source = $sources[array_rand($sources)];
            $type = $eventTypes[array_rand($eventTypes)];
            $receivedAt = $this->randomTimestampWithinDays(6);
            $id = 'evt_'.Str::lower(Str::random(16));

            $event = WebhookEvent::query()->create([
                'uuid' => (string) Str::uuid(),
                'source_id' => $source->id,
                'event_type' => $type,
                'idempotency_key' => $id,
                'payload' => [
                    'id' => $id,
                    'type' => $type,
                    'created_at' => $receivedAt->toIso8601String(),
                    'data' => [
                        'order_id' => 'ord_'.fake()->numerify('#####'),
                        'amount' => fake()->numberBetween(15000, 950000),
                        'currency' => 'IDR',
                        'customer' => [
                            'email' => fake()->safeEmail(),
                            'name' => fake()->name(),
                        ],
                    ],
                ],
                'headers' => [
                    'content-type' => 'application/json',
                    'x-event-type' => $type,
                    'user-agent' => 'Stripe/1.0 HookRelay-Demo',
                ],
                'signature' => 't='.$receivedAt->timestamp.',v1='.hash('sha256', $id),
                'signature_valid' => true,
                'status' => WebhookEventStatus::Received,
                'duplicate_attempts' => 0,
                'replay_count' => 0,
                'ip_address' => fake()->ipv4(),
            ]);

            $event->forceFill([
                'created_at' => $receivedAt,
                'updated_at' => $receivedAt,
            ])->saveQuietly();

            $statuses = [];

            foreach ($endpoints as $endpoint) {
                if (! $endpoint->is_active || ! $endpoint->subscribesTo($type)) {
                    continue;
                }

                $delivery = Delivery::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'webhook_event_id' => $event->id,
                    'endpoint_id' => $endpoint->id,
                    'status' => DeliveryStatus::Pending,
                    'attempt_count' => 0,
                    'max_attempts' => $endpoint->max_attempts,
                    'order_key' => $endpoint->ordering_enabled
                        ? data_get($event->payload, $endpoint->ordering_key_path)
                        : null,
                    'next_attempt_at' => $receivedAt,
                ]);

                $delivery->forceFill([
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
                ])->saveQuietly();

                $roll = fake()->numberBetween(1, 100);

                if ($roll <= 64) {
                    $this->seedSuccessfulDelivery($delivery, $receivedAt);
                } elseif ($roll <= 85) {
                    $this->seedFailedDelivery($delivery, $receivedAt);
                } else {
                    $this->seedPendingDelivery($delivery, $receivedAt);
                }

                $statuses[] = $delivery->status;
            }

            $event->forceFill([
                'status' => $this->eventStatus($statuses),
                'updated_at' => $receivedAt,
            ])->saveQuietly();

            if (fake()->boolean(18)) {
                $event->forceFill([
                    'duplicate_attempts' => fake()->numberBetween(1, 4),
                    'last_duplicate_at' => $receivedAt->copy()->addMinutes(fake()->numberBetween(1, 25)),
                ])->saveQuietly();
            }
        }

        $this->seedOrderedChain($sources[1], $endpoints);
        $this->seedDeadLetters();
        $this->seedQueueState();
        $this->seedAlertsHealthAndUsage($organization);
    }

    /**
     * Seed alert rules/channels, endpoint health scores, and usage counters.
     */
    private function seedAlertsHealthAndUsage(Organization $organization): void
    {
        $organization->alertChannels()->create([
            'name' => 'Ops log',
            'type' => 'log',
            'config' => null,
            'is_active' => true,
        ]);

        $organization->alertRules()->create([
            'name' => 'Failed delivery rate above 40%',
            'metric' => 'failure_rate',
            'comparison' => 'gte',
            'threshold' => 40,
            'window' => '24h',
            'severity' => 'warning',
            'cooldown_minutes' => 30,
            'is_active' => true,
        ]);

        $organization->alertRules()->create([
            'name' => 'Quota usage above 80%',
            'metric' => 'quota_percent',
            'comparison' => 'gte',
            'threshold' => 80,
            'severity' => 'info',
            'cooldown_minutes' => 120,
            'is_active' => true,
        ]);

        foreach (Project::withoutGlobalScopes()->get() as $project) {
            $counter = UsageCounter::forProject($project->organization_id, $project->id);

            $counter->forceFill([
                'events_count' => WebhookEvent::withoutGlobalScope('project')->where('project_id', $project->id)->count(),
                'deliveries_count' => Delivery::withoutGlobalScope('project')->where('project_id', $project->id)->count(),
                'dlq_count' => DeadLetterEntry::withoutGlobalScope('project')->where('project_id', $project->id)->count(),
            ])->save();
        }

        Endpoint::withoutGlobalScope('project')->get()->each(function (Endpoint $endpoint): void {
            app(EndpointHealthService::class)->persist($endpoint);
        });
    }

    /**
     * Create a second organization and project so tenant isolation is visible in
     * the demo without mixing data into the primary project.
     */
    private function seedSecondOrganization(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Globex Labs',
            'slug' => 'globex',
            'description' => 'Secondary demo organization used to show tenant isolation.',
        ]);

        $project = Project::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Sandbox',
            'slug' => 'sandbox',
            'description' => 'Isolated sandbox project with its own sources and endpoints.',
        ]);

        $viewer = User::query()->firstOrCreate(
            ['email' => 'viewer@hookrelay.test'],
            [
                'name' => 'Globex Viewer',
                'password' => bcrypt('password'),
                'email_verified_at' => now(),
            ],
        );

        $organization->members()->syncWithoutDetaching([
            $viewer->id => ['role' => OrganizationRole::Viewer->value],
        ]);

        $source = Source::query()->create([
            'project_id' => $project->id,
            'name' => 'Globex Warehouse',
            'slug' => 'globex-warehouse',
            'provider' => 'internal',
            'description' => 'Sandbox inventory events for the secondary organization.',
            'secret' => 'whsec_demo_globex_7b3e1a9c5d2f8e6a',
            'signature_header' => 'X-Webhook-Signature',
            'is_active' => true,
        ]);

        $endpoint = Endpoint::query()->create([
            'project_id' => $project->id,
            'name' => 'Globex Listener',
            'url' => 'https://httpbin.org/post',
            'description' => 'Sandbox receiver for the secondary organization.',
            'secret' => 'whsec_demo_globex_endpoint_4e8a2c6b1d9f7a3e',
            'event_types' => null,
            'max_attempts' => 5,
            'timeout_seconds' => 10,
            'is_active' => true,
        ]);

        $event = WebhookEvent::query()->create([
            'project_id' => $project->id,
            'uuid' => (string) Str::uuid(),
            'source_id' => $source->id,
            'event_type' => 'inventory.updated',
            'idempotency_key' => 'evt_globex_'.Str::lower(Str::random(10)),
            'payload' => [
                'id' => 'evt_globex_demo',
                'type' => 'inventory.updated',
                'data' => ['sku' => 'SKU-1001', 'quantity' => 42],
            ],
            'headers' => ['content-type' => 'application/json'],
            'signature_valid' => true,
            'status' => WebhookEventStatus::Received,
            'ip_address' => '10.0.0.10',
        ]);

        Delivery::query()->create([
            'project_id' => $project->id,
            'uuid' => (string) Str::uuid(),
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'max_attempts' => $endpoint->max_attempts,
            'next_attempt_at' => now(),
        ]);
    }

    /**
     * Create a coherent ordered event chain so the ordering UI has real data.
     *
     * @param  array<int, Endpoint>  $endpoints
     */
    private function seedOrderedChain(Source $source, array $endpoints): void
    {
        $steps = [
            ['order.created', 'created'],
            ['payment.succeeded', 'paid'],
            ['shipment.updated', 'shipped'],
        ];

        $orderKey = 'ord_demo_9001';
        $previousByEndpoint = [];

        foreach ($steps as $index => [$type, $stage]) {
            $receivedAt = now()->subMinutes(25 - ($index * 5));
            $id = 'evt_chain_'.$orderKey.'_'.$stage;

            $event = WebhookEvent::query()->create([
                'uuid' => (string) Str::uuid(),
                'source_id' => $source->id,
                'event_type' => $type,
                'idempotency_key' => $id,
                'payload' => [
                    'id' => $id,
                    'type' => $type,
                    'created_at' => $receivedAt->toIso8601String(),
                    'data' => [
                        'order_id' => $orderKey,
                        'sequence' => $index + 1,
                        'amount' => 249000,
                        'currency' => 'IDR',
                        'customer' => [
                            'email' => 'buyer@example.com',
                            'name' => 'Ordering Demo',
                        ],
                    ],
                ],
                'headers' => [
                    'content-type' => 'application/json',
                    'x-event-type' => $type,
                    'user-agent' => 'Shopify/1.0 HookRelay-Demo',
                ],
                'signature' => 't='.$receivedAt->timestamp.',v1='.hash('sha256', $id),
                'signature_valid' => true,
                'status' => WebhookEventStatus::Processing,
                'duplicate_attempts' => 0,
                'replay_count' => 0,
                'ip_address' => fake()->ipv4(),
            ]);

            $event->forceFill([
                'created_at' => $receivedAt,
                'updated_at' => $receivedAt,
            ])->saveQuietly();

            foreach ($endpoints as $endpoint) {
                if (! $endpoint->subscribesTo($type)) {
                    continue;
                }

                $orderKeyForEndpoint = $endpoint->ordering_enabled ? $orderKey : null;

                $delivery = Delivery::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'webhook_event_id' => $event->id,
                    'endpoint_id' => $endpoint->id,
                    'status' => DeliveryStatus::Pending,
                    'attempt_count' => 0,
                    'max_attempts' => $endpoint->max_attempts,
                    'order_key' => $orderKeyForEndpoint,
                    'waiting_on_delivery_id' => $orderKeyForEndpoint !== null
                        ? ($previousByEndpoint[$endpoint->id] ?? null)
                        : null,
                    'next_attempt_at' => $orderKeyForEndpoint !== null && isset($previousByEndpoint[$endpoint->id])
                        ? null
                        : now()->addMinutes(8 + $index),
                ]);

                $delivery->forceFill([
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
                ])->saveQuietly();

                $previousByEndpoint[$endpoint->id] = $delivery->id;
            }
        }
    }

    private function seedDeadLetters(): void
    {
        $service = app(DeadLetterService::class);

        Delivery::query()
            ->failed()
            ->with(['event.source', 'endpoint'])
            ->get()
            ->each(static function (Delivery $delivery) use ($service): void {
                $service->capture($delivery);
            });

        DeadLetterEntry::query()
            ->orderBy('id')
            ->get()
            ->each(function (DeadLetterEntry $entry, int $index): void {
                if ($index % 5 === 1) {
                    $entry->forceFill([
                        'requeued_at' => now()->subMinutes(30 + $index),
                        'retry_count' => 1,
                    ])->save();
                }

                if ($index % 7 === 2) {
                    $entry->forceFill([
                        'resolved_at' => now()->subMinutes(15 + $index),
                    ])->save();
                }
            });
    }

    private function seedQueueState(): void
    {
        QueueControl::query()->create([
            'queue_name' => '*',
            'is_paused' => false,
            'max_concurrency' => 25,
        ]);

        foreach ([QueuePriority::High, QueuePriority::Normal, QueuePriority::Low, 'webhooks.analytics'] as $queue) {
            QueueControl::query()->create([
                'queue_name' => $queue instanceof QueuePriority ? $queue->queueName() : $queue,
                'is_paused' => false,
            ]);
        }

        foreach ([['worker-1', 'webhooks.high', 128], ['worker-2', 'webhooks.normal', 342], ['worker-3', 'webhooks.low', 57]] as [$worker, $queue, $jobs]) {
            QueueWorkerHeartbeat::query()->create([
                'worker_id' => $worker,
                'queue_name' => $queue,
                'jobs_processed' => $jobs,
                'started_at' => now()->subHours(4),
                'last_seen_at' => now()->subSeconds(fake()->numberBetween(2, 30)),
            ]);
        }
    }

    private function seedSuccessfulDelivery(Delivery $delivery, Carbon $receivedAt): void
    {
        $attemptedAt = $receivedAt->copy()->addSeconds(fake()->numberBetween(1, 20));
        $duration = fake()->numberBetween(60, 950);

        DeliveryAttempt::query()->create([
            'delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'request_headers' => $this->requestHeaders($delivery),
            'request_body' => $this->requestBody($delivery),
            'response_status' => 200,
            'response_headers' => [
                'content-type' => 'application/json',
                'x-request-id' => 'req_'.Str::lower(Str::random(10)),
            ],
            'response_body' => "{\"ok\":true,\"endpoint\":\"{$delivery->endpoint->name}\"}",
            'duration_ms' => $duration,
            'successful' => true,
            'error_message' => null,
            'exception_class' => null,
            'error_trace' => null,
            'attempted_at' => $attemptedAt,
        ]);

        $delivery->forceFill([
            'status' => DeliveryStatus::Succeeded,
            'attempt_count' => 1,
            'response_status' => 200,
            'response_body' => '{"ok":true}',
            'error_message' => null,
            'next_attempt_at' => null,
            'last_attempt_at' => $attemptedAt,
            'succeeded_at' => $attemptedAt,
            'exhausted_at' => null,
            'updated_at' => $attemptedAt,
        ])->saveQuietly();
    }

    private function seedFailedDelivery(Delivery $delivery, Carbon $receivedAt): void
    {
        $attemptCount = max(1, min($delivery->max_attempts, fake()->numberBetween(2, 4)));
        $attemptedAt = $receivedAt->copy();

        for ($attempt = 1; $attempt <= $attemptCount; $attempt++) {
            $attemptedAt = $attemptedAt->copy()->addMinutes($attempt * 2);

            DeliveryAttempt::query()->create([
                'delivery_id' => $delivery->id,
                'attempt_number' => $attempt,
                'request_headers' => $this->requestHeaders($delivery),
                'request_body' => $this->requestBody($delivery),
                'response_status' => 503,
                'response_headers' => [
                    'content-type' => 'text/plain',
                    'x-request-id' => 'req_'.Str::lower(Str::random(10)),
                ],
                'response_body' => 'Service Unavailable',
                'duration_ms' => fake()->numberBetween(80, 1400),
                'successful' => false,
                'error_message' => 'Endpoint responded with HTTP 503.',
                'exception_class' => null,
                'error_trace' => null,
                'attempted_at' => $attemptedAt,
            ]);
        }

        $delivery->forceFill([
            'status' => DeliveryStatus::Failed,
            'attempt_count' => $attemptCount,
            'response_status' => 503,
            'response_body' => 'Service Unavailable',
            'error_message' => 'Endpoint responded with HTTP 503.',
            'next_attempt_at' => null,
            'last_attempt_at' => $attemptedAt,
            'succeeded_at' => null,
            'exhausted_at' => $attemptedAt,
            'updated_at' => $attemptedAt,
        ])->saveQuietly();
    }

    private function seedPendingDelivery(Delivery $delivery, Carbon $receivedAt): void
    {
        $attemptedAt = $receivedAt->copy()->addSeconds(fake()->numberBetween(2, 30));
        $nextAttemptAt = now()->addMinutes(fake()->numberBetween(2, 40));

        DeliveryAttempt::query()->create([
            'delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'request_headers' => $this->requestHeaders($delivery),
            'request_body' => $this->requestBody($delivery),
            'response_status' => 503,
            'response_headers' => [
                'content-type' => 'text/plain',
                'x-request-id' => 'req_'.Str::lower(Str::random(10)),
            ],
            'response_body' => 'Service Unavailable',
            'duration_ms' => fake()->numberBetween(80, 1200),
            'successful' => false,
            'error_message' => 'Endpoint responded with HTTP 503.',
            'exception_class' => null,
            'error_trace' => null,
            'attempted_at' => $attemptedAt,
        ]);

        $delivery->forceFill([
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 1,
            'response_status' => 503,
            'response_body' => 'Service Unavailable',
            'error_message' => 'Endpoint responded with HTTP 503.',
            'next_attempt_at' => $nextAttemptAt,
            'last_attempt_at' => $attemptedAt,
            'updated_at' => $attemptedAt,
        ])->saveQuietly();
    }

    /**
     * @return array<string, string>
     */
    private function requestHeaders(Delivery $delivery): array
    {
        return [
            'content-type' => 'application/json',
            'x-webhook-event' => $delivery->event->event_type,
            'x-webhook-delivery' => $delivery->uuid,
            'x-webhook-signature' => 't='.now()->timestamp.',v1='.hash('sha256', $delivery->uuid),
        ];
    }

    private function requestBody(Delivery $delivery): string
    {
        return (string) json_encode(
            $delivery->event->payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  list<DeliveryStatus>  $statuses
     */
    private function eventStatus(array $statuses): WebhookEventStatus
    {
        if ($statuses === []) {
            return WebhookEventStatus::Received;
        }

        if (in_array(DeliveryStatus::Pending, $statuses, true) || in_array(DeliveryStatus::Delivering, $statuses, true)) {
            return WebhookEventStatus::Processing;
        }

        if (count(array_filter($statuses, static fn (DeliveryStatus $status): bool => $status === DeliveryStatus::Succeeded)) === count($statuses)) {
            return WebhookEventStatus::Delivered;
        }

        if (in_array(DeliveryStatus::Succeeded, $statuses, true)) {
            return WebhookEventStatus::PartiallyFailed;
        }

        return WebhookEventStatus::Failed;
    }

    private function randomTimestampWithinDays(int $days): Carbon
    {
        return now()->subMinutes(fake()->numberBetween(5, max(5, $days * 24 * 60)));
    }
}
