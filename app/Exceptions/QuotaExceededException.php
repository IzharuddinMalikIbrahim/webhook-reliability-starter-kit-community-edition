<?php

namespace App\Exceptions;

use RuntimeException;

class QuotaExceededException extends RuntimeException
{
    public function __construct(public readonly string $quotaType, string $message)
    {
        parent::__construct($message);
    }

    public static function events(): self
    {
        return new self('events', 'Monthly event quota reached for this organization.');
    }

    public static function deliveries(): self
    {
        return new self('deliveries', 'Monthly delivery quota reached for this organization.');
    }
}
