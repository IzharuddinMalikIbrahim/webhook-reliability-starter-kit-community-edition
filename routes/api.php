<?php

use App\Http\Controllers\InboundWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/{source}', InboundWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.inbound');
