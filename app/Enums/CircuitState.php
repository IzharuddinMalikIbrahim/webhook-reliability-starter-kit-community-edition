<?php

namespace App\Enums;

enum CircuitState: string
{
    case Closed = 'closed';
    case Open = 'open';
    case HalfOpen = 'half_open';

    public function label(): string
    {
        return match ($this) {
            self::Closed => 'Closed',
            self::Open => 'Open',
            self::HalfOpen => 'Half-open',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Closed => 'bg-emerald-500/10 text-emerald-300 ring-emerald-500/30',
            self::Open => 'bg-rose-500/10 text-rose-300 ring-rose-500/30',
            self::HalfOpen => 'bg-amber-500/10 text-amber-300 ring-amber-500/30',
        };
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Closed => 'bg-emerald-400',
            self::Open => 'bg-rose-400',
            self::HalfOpen => 'bg-amber-400 animate-pulse',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
