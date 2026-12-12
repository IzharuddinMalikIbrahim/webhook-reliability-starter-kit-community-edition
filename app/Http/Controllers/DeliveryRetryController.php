<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Services\WebhookReplayService;
use Illuminate\Http\RedirectResponse;

class DeliveryRetryController extends Controller
{
    public function __invoke(Delivery $delivery, WebhookReplayService $replay): RedirectResponse
    {
        if (! $replay->retryDelivery($delivery)) {
            return back()->withErrors([
                'delivery' => 'This delivery is already queued or in progress.',
            ]);
        }

        return back()->with('status', 'Delivery queued for another attempt.');
    }
}
