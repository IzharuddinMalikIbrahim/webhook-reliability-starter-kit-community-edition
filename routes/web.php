<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\BulkReplayController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeadLetterController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryInspectorController;
use App\Http\Controllers\DeliveryReleaseController;
use App\Http\Controllers\DeliveryRetryController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\EndpointCircuitController;
use App\Http\Controllers\EndpointController;
use App\Http\Controllers\EndpointTestController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\SourceTestEventController;
use App\Http\Controllers\TenantController;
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

    Route::post('/tenant', [TenantController::class, 'switch'])->name('tenant.switch');
    Route::get('/organization', [OrganizationController::class, 'show'])->name('organization.show');

    Route::middleware('permission:manage-projects')->group(function () {
        Route::post('/organization/projects', [OrganizationController::class, 'storeProject'])->name('organization.projects.store');
        Route::delete('/organization/projects/{project}', [OrganizationController::class, 'destroyProject'])->name('organization.projects.destroy');
    });

    Route::middleware('permission:manage-members')->group(function () {
        Route::post('/organization/members', [OrganizationController::class, 'storeMember'])->name('organization.members.store');
        Route::patch('/organization/members/{user}', [OrganizationController::class, 'updateMember'])->name('organization.members.update');
        Route::delete('/organization/members/{user}', [OrganizationController::class, 'destroyMember'])->name('organization.members.destroy');
    });

    Route::middleware('permission:manage-api-keys')->group(function () {
        Route::post('/organization/api-keys', [OrganizationController::class, 'storeApiKey'])->name('organization.api-keys.store');
        Route::delete('/organization/api-keys/{apiKey}', [OrganizationController::class, 'destroyApiKey'])->name('organization.api-keys.destroy');
    });

    Route::patch('/organization/quotas', [OrganizationController::class, 'updateQuotas'])
        ->middleware('permission:manage-organization')
        ->name('organization.quotas.update');

    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::middleware('permission:manage-alerts')->group(function () {
        Route::post('/alerts/rules', [AlertController::class, 'storeRule'])->name('alerts.rules.store');
        Route::patch('/alerts/rules/{rule}', [AlertController::class, 'updateRule'])->name('alerts.rules.update');
        Route::delete('/alerts/rules/{rule}', [AlertController::class, 'destroyRule'])->name('alerts.rules.destroy');
        Route::post('/alerts/channels', [AlertController::class, 'storeChannel'])->name('alerts.channels.store');
        Route::delete('/alerts/channels/{channel}', [AlertController::class, 'destroyChannel'])->name('alerts.channels.destroy');
        Route::post('/alerts/channels/{channel}/test', [AlertController::class, 'testChannel'])->name('alerts.channels.test');
        Route::post('/alerts/evaluate', [AlertController::class, 'evaluate'])->name('alerts.evaluate');
    });

    Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
    Route::post('/monitoring/retry-all', [MonitoringController::class, 'retryAll'])
        ->middleware('permission:manage-events')
        ->name('monitoring.retry-all');

    Route::get('/dead-letters', [DeadLetterController::class, 'index'])->name('dead-letters.index');
    Route::get('/dead-letters/export', [DeadLetterController::class, 'export'])->name('dead-letters.export');
    Route::get('/dead-letters/{deadLetter}', [DeadLetterController::class, 'show'])->name('dead-letters.show');
    Route::middleware('permission:manage-events')->group(function () {
        Route::post('/dead-letters/bulk-retry', [DeadLetterController::class, 'bulkRetry'])->name('dead-letters.bulk-retry');
        Route::post('/dead-letters/{deadLetter}/retry', [DeadLetterController::class, 'retry'])->name('dead-letters.retry');
        Route::post('/dead-letters/{deadLetter}/resolve', [DeadLetterController::class, 'resolve'])->name('dead-letters.resolve');
    });

    Route::get('/queue', [QueueController::class, 'index'])->name('queue.index');
    Route::middleware('permission:manage-queue')->group(function () {
        Route::post('/queue/pause', [QueueController::class, 'pause'])->name('queue.pause');
        Route::post('/queue/resume', [QueueController::class, 'resume'])->name('queue.resume');
        Route::post('/queue/concurrency', [QueueController::class, 'concurrency'])->name('queue.concurrency');
        Route::post('/queue/recover', [QueueController::class, 'recover'])->name('queue.recover');
    });

    Route::resource('sources', SourceController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->middleware('permission:manage-sources');
    Route::resource('sources', SourceController::class)->only(['index', 'show']);

    Route::post('/sources/{source}/test', SourceTestEventController::class)
        ->middleware('permission:manage-events')
        ->name('sources.test');

    Route::resource('endpoints', EndpointController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->middleware('permission:manage-endpoints');
    Route::resource('endpoints', EndpointController::class)->only(['index', 'show']);

    Route::post('/endpoints/{endpoint}/test', EndpointTestController::class)
        ->middleware('permission:manage-endpoints')
        ->name('endpoints.test');
    Route::post('/endpoints/{endpoint}/circuit/reset', EndpointCircuitController::class)
        ->middleware('permission:manage-endpoints')
        ->name('endpoints.circuit.reset');

    Route::get('/events', [WebhookEventController::class, 'index'])->name('events.index');
    Route::get('/events/bulk-replay', [BulkReplayController::class, 'create'])
        ->middleware('permission:replay-events')
        ->name('events.bulk-replay');
    Route::post('/events/bulk-replay', [BulkReplayController::class, 'store'])
        ->middleware('permission:replay-events')
        ->name('events.bulk-replay.store');
    Route::get('/events/{event}', [WebhookEventController::class, 'show'])->name('events.show');
    Route::post('/events/{event}/replay', WebhookReplayController::class)
        ->middleware('permission:replay-events')
        ->name('events.replay');

    Route::get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');
    Route::get('/deliveries/{delivery}/inspect', DeliveryInspectorController::class)->name('deliveries.inspect');
    Route::post('/deliveries/{delivery}/retry', DeliveryRetryController::class)
        ->middleware('permission:manage-events')
        ->name('deliveries.retry');
    Route::post('/deliveries/{delivery}/release', DeliveryReleaseController::class)
        ->middleware('permission:manage-events')
        ->name('deliveries.release');

    Route::get('/simulator', [SimulatorController::class, 'index'])->name('simulator.index');
    Route::post('/simulator', [SimulatorController::class, 'store'])
        ->middleware('permission:manage-events')
        ->name('simulator.store');

    Route::get('/docs', DocsController::class)->name('docs');
});
