<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Services\OrderingService;
use Illuminate\Http\RedirectResponse;

class DeliveryReleaseController extends Controller
{
    public function __invoke(Delivery $delivery, OrderingService $ordering): RedirectResponse
    {
        if (! $ordering->forceRelease($delivery)) {
            return back()->withErrors([
                'delivery' => 'This delivery is not waiting on an earlier event.',
            ]);
        }

        return back()->with('status', 'Delivery released from its ordering chain and queued.');
    }
}
