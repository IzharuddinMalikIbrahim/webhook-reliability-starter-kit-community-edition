<?php

namespace App\Enums;

use App\Models\Delivery;
use Throwable;

enum DeadLetterErrorType: string
{
    case Timeout = 'timeout';
    case Connection = 'connection';
    case ClientError = 'http_4xx';
    case ServerError = 'http_5xx';
    case MissingTarget = 'missing_target';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Timeout => 'Timeout',
            self::Connection => 'Connection error',
            self::ClientError => 'HTTP 4xx',
            self::ServerError => 'HTTP 5xx',
            self::MissingTarget => 'Missing target',
            self::Other => 'Other',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Timeout => 'bg-amber-500/10 text-amber-300 ring-amber-500/30',
            self::Connection => 'bg-orange-500/10 text-orange-300 ring-orange-500/30',
            self::ClientError => 'bg-rose-500/10 text-rose-300 ring-rose-500/30',
            self::ServerError => 'bg-red-500/10 text-red-300 ring-red-500/30',
            self::MissingTarget => 'bg-slate-500/10 text-slate-300 ring-slate-500/30',
            self::Other => 'bg-sky-500/10 text-sky-300 ring-sky-500/30',
        };
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Timeout => 'bg-amber-400',
            self::Connection => 'bg-orange-400',
            self::ClientError => 'bg-rose-400',
            self::ServerError => 'bg-red-400',
            self::MissingTarget => 'bg-slate-400',
            self::Other => 'bg-sky-400',
        };
    }

    public static function fromFailure(?int $responseStatus, ?string $errorMessage, ?Throwable $exception = null): self
    {
        $message = strtolower((string) ($exception?->getMessage() ?? $errorMessage));

        if ($responseStatus !== null && $responseStatus >= 500) {
            return self::ServerError;
        }

        if ($responseStatus !== null && $responseStatus >= 400) {
            return self::ClientError;
        }

        if (str_contains($message, 'timed out') || str_contains($message, 'timeout')) {
            return self::Timeout;
        }

        if (str_contains($message, 'curl error') || str_contains($message, 'connection')) {
            return self::Connection;
        }

        return self::Other;
    }

    public static function fromDelivery(Delivery $delivery): self
    {
        if (str_contains((string) $delivery->error_message, 'no longer exists')) {
            return self::MissingTarget;
        }

        return self::fromFailure($delivery->response_status, $delivery->error_message);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
