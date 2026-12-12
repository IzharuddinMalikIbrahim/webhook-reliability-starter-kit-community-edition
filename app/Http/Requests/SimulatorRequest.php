<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimulatorRequest extends FormRequest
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
            'source_id' => ['required', 'integer', Rule::exists('sources', 'id')],
            'event_type' => ['required', 'string', 'max:150'],
            'idempotency_key' => ['nullable', 'string', 'max:250'],
            'payload' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $decoded = json_decode((string) $value, true);

                    if (! is_array($decoded)) {
                        $fail('The payload must be a valid JSON object.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'source_id.exists' => 'Choose a source to simulate an event for.',
        ];
    }
}
