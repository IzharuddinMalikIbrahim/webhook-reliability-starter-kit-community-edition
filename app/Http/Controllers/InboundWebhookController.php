<?php

namespace App\Http\Controllers;

use App\Models\Source;
use App\Services\SignatureService;
use App\Services\WebhookIngestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class InboundWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        Source $source,
        SignatureService $signatures,
        WebhookIngestService $ingest,
    ): JsonResponse {
        if (! $source->is_active) {
            return response()->json([
                'message' => 'This webhook source is disabled.',
            ], 403);
        }

        $rawPayload = $request->getContent();
        $signature = $request->header($source->signatureHeaderName());

        if (! $signatures->verify($rawPayload, $source->secret, is_string($signature) ? $signature : null)) {
            Log::warning('Webhook signature verification failed', [
                'source' => $source->slug,
                'ip' => $request->ip(),
                'signature_header' => $source->signatureHeaderName(),
            ]);

            return response()->json([
                'message' => 'Invalid webhook signature.',
            ], 401);
        }

        try {
            $result = $ingest->ingest(
                $source,
                $rawPayload,
                $request->headers->all(),
                $signature,
                $request->ip(),
            );
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => 'The webhook payload is invalid.',
                'errors' => $exception->errors(),
            ], 422);
        }

        $event = $result['event'];

        return response()->json([
            'received' => true,
            'duplicate' => $result['duplicate'],
            'event' => [
                'id' => $event->uuid,
                'type' => $event->event_type,
                'status' => $event->status->value,
            ],
            'deliveries_queued' => $result['deliveries'],
        ], $result['duplicate'] ? 200 : 202);
    }
}
