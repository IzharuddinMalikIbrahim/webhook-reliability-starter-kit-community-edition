<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Delivering = 'delivering';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Delivering => 'Delivering',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-500/10 text-amber-300 ring-amber-500/30',
            self::Delivering => 'bg-sky-500/10 text-sky-300 ring-sky-500/30',
            self::Succeeded => 'bg-emerald-500/10 text-emerald-300 ring-emerald-500/30',
            self::Failed => 'bg-rose-500/10 text-rose-300 ring-rose-500/30',
        };
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-400',
            self::Delivering => 'bg-sky-400 animate-pulse',
            self::Succeeded => 'bg-emerald-400',
            self::Failed => 'bg-rose-400',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed], true);
    }

    public function canBeReplayed(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed], true);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
