# HookRelay PHP / Laravel SDK

## Install

```bash
composer require hookrelay/sdk-php
```

Or copy this folder into your project and add the `HookRelay\Sdk\` PSR-4 namespace.

## Standalone usage

```php
use HookRelay\Sdk\InMemoryIdempotencyStore;
use HookRelay\Sdk\WebhookHandler;

$handler = new WebhookHandler(
    secret: $_ENV['HOOKRELAY_SECRET'],
    store: new InMemoryIdempotencyStore(86400),
);

$handler
    ->on('order.created', fn ($event) => handleOrderCreated($event->payload))
    ->on('payment.success', fn ($event) => markPaid($event->payload));

$result = $handler->handle(
    file_get_contents('php://input'),
    getallheaders(),
);

http_response_code($result['status'] === 'duplicate' ? 200 : 202);
header('Content-Type: application/json');
echo json_encode([
    'received' => true,
    'duplicate' => $result['status'] === 'duplicate',
    'event_id' => $result['event']->idempotencyKey,
]);
```

`WebhookHandler::handle()` verifies the signature, rejects stale timestamps, parses JSON, checks idempotency, dispatches the matching event handlers, and returns `processed` or `duplicate`.

## Laravel

Bind the middleware dependencies (for example in `AppServiceProvider::register()`):

```php
use HookRelay\Sdk\IdempotencyStore;
use HookRelay\Sdk\InMemoryIdempotencyStore;
use HookRelay\Sdk\Laravel\VerifyHookRelaySignature;
use HookRelay\Sdk\SignatureVerifier;

$this->app->singleton(IdempotencyStore::class, fn () => new InMemoryIdempotencyStore());
$this->app->bind(VerifyHookRelaySignature::class, fn () => new VerifyHookRelaySignature(
    new SignatureVerifier(),
    config('services.hookrelay.secret'),
));
```

Register the aliases:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias([
        'hookrelay.signature' => \HookRelay\Sdk\Laravel\VerifyHookRelaySignature::class,
        'hookrelay.idempotency' => \HookRelay\Sdk\Laravel\EnsureHookRelayIdempotency::class,
    ]);
})
```

Then protect the route:

```php
Route::post('/webhooks/hookrelay', function (Request $request) {
    $handler = app(WebhookHandler::class);

    return $handler->handle($request->getContent(), $request->headers->all());
})->middleware(['hookrelay.signature', 'hookrelay.idempotency']);
```

Use a shared `IdempotencyStore` (Redis, database) in multi-instance deployments. The in-memory store is per-process.

> Laravel's default raw body is available through `$request->getContent()`. Do not rebuild the JSON before verification.
