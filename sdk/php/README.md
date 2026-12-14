# ReliaHook PHP / Laravel SDK

## Install

```bash
composer require reliahook/sdk-php
```

Or copy this folder into your project and add the `ReliaHook\Sdk\` PSR-4 namespace.

## Standalone usage

```php
use ReliaHook\Sdk\InMemoryIdempotencyStore;
use ReliaHook\Sdk\WebhookHandler;

$handler = new WebhookHandler(
    secret: $_ENV['RELIAHOOK_SECRET'],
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
use ReliaHook\Sdk\IdempotencyStore;
use ReliaHook\Sdk\InMemoryIdempotencyStore;
use ReliaHook\Sdk\Laravel\VerifyReliaHookSignature;
use ReliaHook\Sdk\SignatureVerifier;

$this->app->singleton(IdempotencyStore::class, fn () => new InMemoryIdempotencyStore());
$this->app->bind(VerifyReliaHookSignature::class, fn () => new VerifyReliaHookSignature(
    new SignatureVerifier(),
    config('services.reliahook.secret'),
));
```

Register the aliases:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias([
        'reliahook.signature' => \ReliaHook\Sdk\Laravel\VerifyReliaHookSignature::class,
        'reliahook.idempotency' => \ReliaHook\Sdk\Laravel\EnsureReliaHookIdempotency::class,
    ]);
})
```

Then protect the route:

```php
Route::post('/webhooks/reliahook', function (Request $request) {
    $handler = app(WebhookHandler::class);

    return $handler->handle($request->getContent(), $request->headers->all());
})->middleware(['reliahook.signature', 'reliahook.idempotency']);
```

Use a shared `IdempotencyStore` (Redis, database) in multi-instance deployments. The in-memory store is per-process.

> Laravel's default raw body is available through `$request->getContent()`. Do not rebuild the JSON before verification.
