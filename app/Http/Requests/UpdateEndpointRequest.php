<?php

namespace App\Http\Requests;

use App\Enums\QueuePriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'description' => ['nullable', 'string', 'max:500'],
            'secret' => ['nullable', 'string', 'min:16', 'max:255'],
            'event_types' => ['nullable', 'string', 'max:1000'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'timeout_seconds' => ['required', 'integer', 'min:2', 'max:60'],
            'queue_name' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'queue_priority' => ['required', Rule::enum(QueuePriority::class)],
            'max_requests_per_second' => ['required', 'integer', 'min:1', 'max:1000'],
            'max_concurrent_requests' => ['required', 'integer', 'min:1', 'max:100'],
            'circuit_failure_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'circuit_cooldown_seconds' => ['required', 'integer', 'min:5', 'max:86400'],
            'ordering_enabled' => ['boolean'],
            'ordering_key_path' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.]+$/'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $priority = (string) $this->input('queue_priority');

        $this->merge([
            'event_types' => filled($this->input('event_types')) ? $this->input('event_types') : null,
            'description' => filled($this->input('description')) ? $this->input('description') : null,
            'queue_name' => filled($this->input('queue_name')) ? trim((string) $this->input('queue_name')) : null,
            'queue_priority' => in_array($priority, QueuePriority::values(), true)
                ? $priority
                : QueuePriority::Normal->value,
            'max_requests_per_second' => $this->input('max_requests_per_second') ?: config('webhooks.rate_limit.max_requests_per_second', 10),
            'max_concurrent_requests' => $this->input('max_concurrent_requests') ?: config('webhooks.rate_limit.max_concurrent_requests', 10),
            'circuit_failure_threshold' => $this->input('circuit_failure_threshold') ?: config('webhooks.circuit_breaker.failure_threshold', 5),
            'circuit_cooldown_seconds' => $this->input('circuit_cooldown_seconds') ?: config('webhooks.circuit_breaker.cooldown_seconds', 60),
            'ordering_enabled' => $this->boolean('ordering_enabled'),
            'ordering_key_path' => filled($this->input('ordering_key_path'))
                ? trim((string) $this->input('ordering_key_path'))
                : config('webhooks.ordering.default_key_path', 'data.order_id'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
