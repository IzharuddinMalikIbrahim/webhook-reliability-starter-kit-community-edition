<?php

namespace App\Console;

use App\Models\Source;
use App\Models\WebhookEvent;
use App\Services\SensitiveDataMasker;
use App\Services\SignatureService;
use App\Services\WebhookReplayService;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class WebhookCli
{
    public const SUCCESS = 0;

    public const FAILURE = 1;

    /** @var list<string> */
    private array $args = [];

    /** @var array<string, string|bool> */
    private array $options = [];

    public function __construct(private readonly Application $app) {}

    /**
     * @param  list<string>  $argv
     */
    public function run(array $argv): int
    {
        $command = $argv[1] ?? 'help';
        $this->parseArguments(array_slice($argv, 2));

        try {
            return match ($command) {
                'init' => $this->init(),
                'listen' => $this->listen(),
                'test' => $this->test(),
                'replay' => $this->replay(),
                'logs' => $this->logs(),
                'inspect' => $this->inspect(),
                'help', '--help', '-h' => $this->help(),
                default => $this->unknownCommand($command),
            };
        } catch (Throwable $throwable) {
            $this->error($throwable->getMessage());

            return self::FAILURE;
        }
    }

    private function init(): int
    {
        $source = $this->resolveSource(required: false, allowFirst: true);

        if ($source === null) {
            $this->error('No sources exist yet. Create one in the HookRelay UI, then run `webhook init` again.');

            return self::FAILURE;
        }

        $path = $this->configPath();

        if (file_exists($path) && ! $this->flag('force')) {
            $this->error("A CLI config already exists at {$path}. Re-run with --force to overwrite it.");

            return self::FAILURE;
        }

        $config = [
            'base_url' => rtrim($this->option('base-url') ?: (string) config('app.url'), '/'),
            'source' => $source->slug,
            'source_name' => $source->name,
            'inbound_url' => url('/api/webhooks/'.$source->slug),
            'generated_at' => now()->toIso8601String(),
        ];

        file_put_contents($path, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        $this->success('CLI initialized.');
        $this->line("Config: {$path}");
        $this->line("Source: {$source->name} ({$source->slug})");
        $this->line("Inbound URL: {$config['inbound_url']}");
        $this->line('');
        $this->line('Try:');
        $this->line('  webhook test --event=order.created');
        $this->line('  webhook logs --limit=10');
        $this->line('  webhook inspect evt_123');
        $this->line('  webhook listen');

        return self::SUCCESS;
    }

    private function listen(): int
    {
        $source = $this->resolveSource(required: false, allowFirst: true);
        $limit = $this->flag('once') ? max(1, $this->intOption('limit', 10)) : null;

        if ($limit !== null) {
            $events = $this->eventQuery($source)->latest('id')->limit($limit)->get()->reverse();

            if ($events->isEmpty()) {
                $this->line('No events found.');

                return self::SUCCESS;
            }

            foreach ($events as $event) {
                $this->printEventLine($event);
            }

            return self::SUCCESS;
        }

        $lastId = (int) WebhookEvent::query()->max('id');
        $interval = max(1, $this->intOption('interval', 2));

        $this->success('Listening for webhook events... (Ctrl+C to stop)');

        while (true) {
            $events = $this->eventQuery($source)
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->get();

            foreach ($events as $event) {
                $lastId = max($lastId, $event->id);
                $this->printEventLine($event);
            }

            sleep($interval);
        }
    }

    private function test(): int
    {
        $source = $this->resolveSource(required: true, allowFirst: true);
        $eventType = (string) ($this->option('event') ?: $this->positional(0) ?: 'order.created');
        $payload = $this->payloadForTest($eventType);

        $idempotencyKey = (string) ($payload['id'] ?? 'evt_cli_'.Str::lower(Str::random(16)));

        $body = $payload;
        $body['id'] = $idempotencyKey;
        $body['type'] = $eventType;
        $raw = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signature = $this->app->make(SignatureService::class)->sign($raw, $source->secret);

        if ($this->flag('dry-run')) {
            $this->line('POST /api/webhooks/'.$source->slug);
            $this->line('Idempotency-Key: '.$idempotencyKey);
            $this->line('X-Webhook-Signature: '.$signature);
            $this->line('');
            $this->line($raw);

            return self::SUCCESS;
        }

        $request = Request::create(
            '/api/webhooks/'.$source->slug,
            'POST',
            [], [], [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
                'HTTP_X_EVENT_TYPE' => $eventType,
                'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
                'HTTP_USER_AGENT' => 'HookRelay CLI/1.0',
                'REMOTE_ADDR' => '127.0.0.1',
            ],
            $raw,
        );

        /** @var HttpKernel $kernel */
        $kernel = $this->app->make(HttpKernel::class);
        $response = $kernel->handle($request);
        $status = $response->getStatusCode();
        $content = (string) $response->getContent();

        $decoded = json_decode($content, true);
        $uuid = is_array($decoded) ? ($decoded['event']['uuid'] ?? $decoded['event_uuid'] ?? null) : null;
        $duplicate = is_array($decoded) ? (bool) ($decoded['duplicate'] ?? false) : false;

        if ($status >= 200 && $status < 300) {
            $this->success('Signed event accepted (HTTP '.$status.').');
        } else {
            $this->error('Request failed (HTTP '.$status.').');
        }

        $this->line('Event type: '.$eventType);
        $this->line('Idempotency key: '.$idempotencyKey);
        $this->line('Duplicate: '.($duplicate ? 'yes' : 'no'));

        if (is_string($uuid) && $uuid !== '') {
            $this->line('Event UUID: '.$uuid);
            $this->line('Inspect with: webhook inspect '.$uuid);
        }

        $this->line('Response: '.Str::limit($content, 600));

        return $status >= 200 && $status < 300 ? self::SUCCESS : self::FAILURE;
    }

    private function replay(): int
    {
        $identifier = $this->positional(0);

        if ($identifier === null) {
            $this->error('Usage: webhook replay <event-uuid|idempotency-key>');

            return self::FAILURE;
        }

        $event = $this->resolveEvent($identifier);
        $queued = $this->app->make(WebhookReplayService::class)->replayEvent($event);

        $this->success("Replay queued for {$queued} endpoint(s).");
        $this->line('Event: '.$event->event_type.' ('.$event->uuid.')');
        $this->line('Replay count: '.$event->fresh()->replay_count);

        return self::SUCCESS;
    }

    private function logs(): int
    {
        $source = $this->resolveSource(required: false, allowFirst: true);
        $query = $this->eventQuery($source)
            ->withCount('deliveries')
            ->latest('id')
            ->limit(max(1, $this->intOption('limit', 20)));

        if ($status = $this->option('status')) {
            $query->where('status', $status);
        }

        if ($type = $this->option('type')) {
            $query->where('event_type', $type);
        }

        if ($this->flag('simulated')) {
            $query->where('is_simulated', true);
        }

        $events = $query->get();

        if ($this->flag('json')) {
            $masker = $this->app->make(SensitiveDataMasker::class);
            $rows = $events->map(fn (WebhookEvent $event): array => [
                'uuid' => $event->uuid,
                'event_type' => $event->event_type,
                'status' => $event->status->value,
                'idempotency_key' => $event->idempotency_key,
                'is_simulated' => (bool) $event->is_simulated,
                'created_at' => $event->created_at?->toIso8601String(),
                'deliveries_count' => (int) ($event->deliveries_count ?? 0),
                'payload' => $this->flag('reveal') ? $event->payload : $masker->maskPayload($event->payload),
                'headers' => $this->flag('reveal') ? $event->headers : $masker->maskHeaders($event->headers ?? []),
            ]);

            $this->line((string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if ($events->isEmpty()) {
            $this->line('No events match these filters.');

            return self::SUCCESS;
        }

        $this->line(sprintf(
            '%-19s %-26s %-10s %-14s %s',
            'RECEIVED',
            'EVENT TYPE',
            'STATUS',
            'DELIVERIES',
            'IDEMPOTENCY KEY',
        ));
        $this->line(str_repeat('-', 100));

        foreach ($events as $event) {
            $this->line(sprintf(
                '%-19s %-26s %-10s %-14s %s%s',
                $event->created_at?->format('Y-m-d H:i:s') ?? '—',
                Str::limit($event->event_type, 25),
                $event->status->value,
                (string) $event->deliveries_count,
                Str::limit($event->idempotency_key, 32),
                $event->is_simulated ? ' [simulated]' : '',
            ));
        }

        return self::SUCCESS;
    }

    private function inspect(): int
    {
        $identifier = $this->positional(0);

        if ($identifier === null) {
            $this->error('Usage: webhook inspect <event-uuid|idempotency-key> [--reveal]');

            return self::FAILURE;
        }

        $event = $this->resolveEvent($identifier);
        $event->load(['source', 'deliveries.endpoint', 'deliveries.attempts']);
        $masker = $this->app->make(SensitiveDataMasker::class);
        $reveal = $this->flag('reveal');

        if ($this->flag('json')) {
            $eventData = $event->attributesToArray();
            $eventData['payload'] = $reveal ? $event->payload : $masker->maskPayload($event->payload);
            $eventData['headers'] = $reveal ? $event->headers : $masker->maskHeaders($event->headers ?? []);

            if (! $reveal && ! empty($eventData['signature'])) {
                $eventData['signature'] = SensitiveDataMasker::MASK;
            }

            $eventData['deliveries'] = $event->deliveries->map(fn ($delivery): array => [
                'uuid' => $delivery->uuid,
                'endpoint' => $delivery->endpoint?->name,
                'status' => $delivery->status->value,
                'attempt_count' => $delivery->attempt_count,
                'max_attempts' => $delivery->max_attempts,
                'attempts' => $delivery->attempts
                    ->sortByDesc('attempt_number')
                    ->values()
                    ->map(fn ($attempt): array => [
                        'attempt_number' => $attempt->attempt_number,
                        'response_status' => $attempt->response_status,
                        'duration_ms' => $attempt->duration_ms,
                        'successful' => (bool) $attempt->successful,
                        'exception_class' => $attempt->exception_class,
                        'error_message' => $reveal ? $attempt->error_message : $masker->maskText($attempt->error_message),
                        'response_body' => $reveal ? $attempt->response_body : $masker->maskRawPayload($attempt->response_body),
                    ])
                    ->all(),
            ])->values()->all();

            $this->line((string) json_encode($eventData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->line('Event: '.$event->event_type);
        $this->line('UUID: '.$event->uuid);
        $this->line('Status: '.$event->status->value.($event->is_simulated ? ' (simulated)' : ''));
        $this->line('Source: '.($event->source?->name ?? '—'));
        $this->line('Idempotency key: '.$event->idempotency_key);
        $this->line('Received: '.$event->created_at?->toDayDateTimeString());
        $this->line('Sensitive values: '.($reveal ? 'VISIBLE (--reveal)' : 'masked (use --reveal to show)'));
        $this->line('');
        $this->line('Request headers:');
        $headers = $reveal ? ($event->headers ?? []) : $masker->maskHeaders($event->headers ?? []);
        $this->line($masker->pretty($headers));
        $this->line('');
        $this->line('Request payload:');
        $this->line($reveal
            ? $event->prettyPayload()
            : (string) $masker->maskRawPayload((string) $event->getRawOriginal('payload')));
        $this->line('');

        if ($event->deliveries->isEmpty()) {
            $this->line('Deliveries: none (no active endpoint matched this event type).');

            return self::SUCCESS;
        }

        $this->line('Deliveries:');

        foreach ($event->deliveries as $delivery) {
            $attempt = $delivery->attempts->sortByDesc('attempt_number')->first();
            $this->line(sprintf(
                '  - %s [%s] attempts=%d/%d response=%s duration=%s',
                $delivery->endpoint?->name ?? 'Missing endpoint',
                $delivery->status->value,
                $delivery->attempt_count,
                $delivery->max_attempts,
                $attempt?->response_status ? 'HTTP '.$attempt->response_status : ($attempt ? 'network error' : 'not attempted'),
                $attempt?->duration_ms !== null ? $attempt->duration_ms.'ms' : '—',
            ));

            if ($attempt?->error_message) {
                $this->line('    error: '.($reveal ? $attempt->error_message : $masker->maskText($attempt->error_message)));
            }

            $this->line('    delivery: '.$delivery->uuid);
        }

        return self::SUCCESS;
    }

    private function help(): int
    {
        $this->line('HookRelay CLI');
        $this->line('');
        $this->line('Usage: webhook <command> [arguments] [options]');
        $this->line('');
        $this->line('Commands:');
        $this->line('  init                       Write .webhook.json with the default source and inbound URL');
        $this->line('  listen                     Tail incoming events (use --once for the latest events)');
        $this->line('  test [event]               Send a signed test event through the inbound HTTP endpoint');
        $this->line('  replay <event>             Replay an event to every matching active endpoint');
        $this->line('  logs                       List recent events');
        $this->line('  inspect <event>            Inspect an event, payload, headers, deliveries, and attempts');
        $this->line('  help                       Show this help');
        $this->line('');
        $this->line('Examples:');
        $this->line('  webhook init --source=stripe');
        $this->line('  webhook test --event=order.created --payload=\'{"data":{"order_id":"ord_1"}}\'');
        $this->line('  webhook replay evt_123');
        $this->line('  webhook logs --limit=20 --status=failed');
        $this->line('  webhook inspect evt_123 --reveal');
        $this->line('  webhook listen --source=stripe --interval=2');
        $this->line('');
        $this->line('Global options:');
        $this->line('  --source=<slug>            Choose a source instead of the config file');
        $this->line('  --json                     Machine-readable output (logs, inspect)');
        $this->line('  --reveal                   Show unmasked secrets in inspect output');

        return self::SUCCESS;
    }

    private function unknownCommand(string $command): int
    {
        $this->error("Unknown command: {$command}");
        $this->line('Run `webhook help` for available commands.');

        return self::FAILURE;
    }

    private function resolveSource(bool $required, bool $allowFirst): ?Source
    {
        $slug = $this->option('source');

        if ($slug === null) {
            $config = $this->readConfig();
            $slug = is_array($config) ? ($config['source'] ?? null) : null;
        }

        if (is_string($slug) && $slug !== '') {
            $source = Source::query()->where('slug', $slug)->first();

            if ($source === null) {
                throw new \RuntimeException("Source not found: {$slug}");
            }

            return $source;
        }

        if ($allowFirst) {
            $source = Source::query()->orderBy('id')->first();

            if ($source !== null) {
                return $source;
            }
        }

        if ($required) {
            throw new \RuntimeException('No source selected. Run `webhook init` or pass --source=<slug>.');
        }

        return null;
    }

    private function resolveEvent(string $identifier): WebhookEvent
    {
        $event = WebhookEvent::query()
            ->where('uuid', $identifier)
            ->orWhere('idempotency_key', $identifier)
            ->orWhere('uuid', 'like', $identifier.'%')
            ->first();

        if ($event === null) {
            throw new \RuntimeException("Event not found: {$identifier}");
        }

        return $event;
    }

    /**
     * @return Builder<WebhookEvent>
     */
    private function eventQuery(?Source $source)
    {
        return WebhookEvent::query()
            ->with('source')
            ->when($source !== null, fn ($query) => $query->where('source_id', $source->id));
    }

    private function printEventLine(WebhookEvent $event): void
    {
        $this->line(sprintf(
            '[%s] %-26s %-10s deliveries=%s%s  %s',
            $event->created_at?->format('H:i:s') ?? '—',
            Str::limit($event->event_type, 25),
            $event->status->value,
            (string) ($event->deliveries_count ?? $event->deliveries()->count()),
            $event->is_simulated ? ' [simulated]' : '',
            $event->uuid,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadForTest(string $eventType): array
    {
        $file = $this->option('file');

        if (is_string($file) && $file !== '') {
            if (! is_file($file)) {
                throw new \RuntimeException("Payload file not found: {$file}");
            }

            $decoded = json_decode((string) file_get_contents($file), true);

            if (! is_array($decoded)) {
                throw new \RuntimeException('Payload file must contain a JSON object.');
            }

            return $decoded;
        }

        $payload = $this->option('payload');

        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);

            if (! is_array($decoded)) {
                throw new \RuntimeException('--payload must be a JSON object.');
            }

            return $decoded;
        }

        return [
            'id' => 'evt_cli_'.Str::lower(Str::random(16)),
            'type' => $eventType,
            'created_at' => now()->toIso8601String(),
            'data' => [
                'order_id' => 'ord_cli_'.Str::lower(Str::random(6)),
                'amount' => 150000,
                'currency' => 'IDR',
            ],
        ];
    }

    /**
     * @param  array<int, string>  $arguments
     */
    private function parseArguments(array $arguments): void
    {
        foreach ($arguments as $argument) {
            if (str_starts_with($argument, '--')) {
                $option = substr($argument, 2);

                if (str_contains($option, '=')) {
                    [$name, $value] = explode('=', $option, 2);
                    $this->options[$name] = $value;
                } else {
                    $this->options[$option] = true;
                }

                continue;
            }

            $this->args[] = $argument;
        }
    }

    private function option(string $name): ?string
    {
        $value = $this->options[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    private function flag(string $name): bool
    {
        return ($this->options[$name] ?? false) === true;
    }

    private function intOption(string $name, int $default): int
    {
        $value = $this->option($name);

        return is_numeric($value) ? (int) $value : $default;
    }

    private function positional(int $index): ?string
    {
        return $this->args[$index] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readConfig(): ?array
    {
        $path = $this->configPath();

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function configPath(): string
    {
        return $this->app->basePath('.webhook.json');
    }

    private function line(string $message = ''): void
    {
        echo $message.PHP_EOL;
    }

    private function success(string $message): void
    {
        $this->line('✔ '.$message);
    }

    private function error(string $message): void
    {
        fwrite(STDERR, '✖ '.$message.PHP_EOL);
    }
}
