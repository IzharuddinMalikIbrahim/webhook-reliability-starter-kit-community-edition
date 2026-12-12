<?php

use App\Http\Controllers\BulkReplayController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeadLetterController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryInspectorController;
use App\Http\Controllers\DeliveryReleaseController;
use App\Http\Controllers\DeliveryRetryController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\EndpointController;
use App\Http\Controllers\EndpointTestController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\SourceTestEventController;
use App\Http\Controllers\WebhookEventController;
use App\Http\Controllers\WebhookReplayController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::post('/logout', [SessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/health', HealthController::class)->name('health.index');

    Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
    Route::post('/monitoring/retry-all', [MonitoringController::class, 'retryAll'])->name('monitoring.retry-all');

    Route::get('/dead-letters', [DeadLetterController::class, 'index'])->name('dead-letters.index');
    Route::get('/dead-letters/export', [DeadLetterController::class, 'export'])->name('dead-letters.export');
    Route::get('/dead-letters/{deadLetter}', [DeadLetterController::class, 'show'])->name('dead-letters.show');
    Route::post('/dead-letters/bulk-retry', [DeadLetterController::class, 'bulkRetry'])->name('dead-letters.bulk-retry');
    Route::post('/dead-letters/{deadLetter}/retry', [DeadLetterController::class, 'retry'])->name('dead-letters.retry');
    Route::post('/dead-letters/{deadLetter}/resolve', [DeadLetterController::class, 'resolve'])->name('dead-letters.resolve');

    Route::get('/queue', [QueueController::class, 'index'])->name('queue.index');
    Route::post('/queue/pause', [QueueController::class, 'pause'])->name('queue.pause');
    Route::post('/queue/resume', [QueueController::class, 'resume'])->name('queue.resume');
    Route::post('/queue/concurrency', [QueueController::class, 'concurrency'])->name('queue.concurrency');
    Route::post('/queue/recover', [QueueController::class, 'recover'])->name('queue.recover');

    Route::resource('sources', SourceController::class);
    Route::post('/sources/{source}/test', SourceTestEventController::class)->name('sources.test');

    Route::resource('endpoints', EndpointController::class);
    Route::post('/endpoints/{endpoint}/test', EndpointTestController::class)->name('endpoints.test');

    Route::get('/events', [WebhookEventController::class, 'index'])->name('events.index');
    Route::get('/events/bulk-replay', [BulkReplayController::class, 'create'])->name('events.bulk-replay');
    Route::post('/events/bulk-replay', [BulkReplayController::class, 'store'])->name('events.bulk-replay.store');
    Route::get('/events/{event}', [WebhookEventController::class, 'show'])->name('events.show');
    Route::post('/events/{event}/replay', WebhookReplayController::class)->name('events.replay');

    Route::get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');
    Route::get('/deliveries/{delivery}/inspect', DeliveryInspectorController::class)->name('deliveries.inspect');
    Route::post('/deliveries/{delivery}/retry', DeliveryRetryController::class)->name('deliveries.retry');
    Route::post('/deliveries/{delivery}/release', DeliveryReleaseController::class)->name('deliveries.release');

    Route::get('/simulator', [SimulatorController::class, 'index'])->name('simulator.index');
    Route::post('/simulator', [SimulatorController::class, 'store'])->name('simulator.store');

    Route::get('/docs', DocsController::class)->name('docs');
});
