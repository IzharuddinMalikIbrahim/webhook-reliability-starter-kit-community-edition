<?php

namespace App\Http\Controllers;

use App\Models\Source;
use App\Services\SignatureService;
use App\Services\WebhookIngestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SourceTestEventController extends Controller
{
    public function __invoke(
        Request $request,
        Source $source,
        SignatureService $signatures,
        WebhookIngestService $ingest,
    ): RedirectResponse {
        $validated = $request->validate([
            'event_type' => ['required', 'string', 'max:150'],
            'payload' => ['required', 'string', 'json'],
        ]);

        $decoded = json_decode($validated['payload'], true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'payload' => 'The payload must decode to a JSON object.',
            ]);
        }

        $decoded['type'] = $validated['event_type'];
        $payload = (string) json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signature = $signatures->sign($payload, $source->secret);

        if (! $signatures->verify($payload, $source->secret, $signature)) {
            throw ValidationException::withMessages([
                'payload' => 'The generated signature could not be verified.',
            ]);
        }

        $result = $ingest->ingest(
            $source,
            $payload,
            [
                'content-type' => 'application/json',
                'x-event-type' => $validated['event_type'],
                'user-agent' => 'ReliaHook Test Console',
            ],
            $signature,
            $request->ip(),
        );

        return redirect()
            ->route('events.show', $result['event'])
            ->with('status', $result['duplicate']
                ? 'Duplicate test event blocked by the idempotency key.'
                : 'Signed test event accepted and queued for delivery.');
    }
}
