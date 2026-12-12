<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Services\SensitiveDataMasker;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeliveryInspectorController extends Controller
{
    public function __invoke(Request $request, Delivery $delivery, SensitiveDataMasker $masker): View
    {
        $delivery->load(['event.source', 'endpoint', 'attempts']);

        $attemptNumber = $request->integer('attempt');
        $attempt = $attemptNumber > 0
            ? $delivery->attempts->firstWhere('attempt_number', $attemptNumber)
            : $delivery->attempts->sortByDesc('attempt_number')->first();

        $attempt ??= $delivery->attempts->sortByDesc('attempt_number')->first();

        $reveal = $request->boolean('reveal');

        $requestHeaders = $attempt?->request_headers ?? [];
        $requestBody = $attempt?->request_body ?: (string) $delivery->event->getRawOriginal('payload');
        $responseHeaders = $attempt?->response_headers ?? [];
        $responseBody = $attempt?->response_body;
        $errorMessage = $attempt?->error_message ?? $delivery->error_message;
        $errorTrace = $attempt?->error_trace;

        if (! $reveal) {
            $requestHeaders = $masker->maskHeaders($requestHeaders);
            $requestBody = (string) $masker->maskRawPayload($requestBody);
            $responseHeaders = $masker->maskHeaders($responseHeaders);
            $responseBody = $masker->maskRawPayload($responseBody);
            $errorMessage = $masker->maskText($errorMessage);
            $errorTrace = $masker->maskText($errorTrace);
        }

        return view('deliveries.inspect', [
            'delivery' => $delivery,
            'attempt' => $attempt,
            'attempts' => $delivery->attempts->sortByDesc('attempt_number'),
            'requestHeaders' => $requestHeaders,
            'requestBody' => $requestBody,
            'responseHeaders' => $responseHeaders,
            'responseBody' => $responseBody,
            'errorMessage' => $errorMessage,
            'errorTrace' => $errorTrace,
            'reveal' => $reveal,
            'masker' => $masker,
        ]);
    }
}
