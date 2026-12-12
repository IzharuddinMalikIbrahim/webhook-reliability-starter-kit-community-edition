<?php

namespace App\Http\Controllers;

use App\Models\WebhookEvent;
use App\Services\WebhookReplayService;
use Illuminate\Http\RedirectResponse;

class WebhookReplayController extends Controller
{
    public function __invoke(WebhookEvent $event, WebhookReplayService $replay): RedirectResponse
    {
        $dispatched = $replay->replayEvent($event);

        return back()->with('status', $dispatched > 0
            ? "Replay queued for {$dispatched} endpoint(s)."
            : 'No active endpoints subscribe to this event type.');
    }
}
