<?php

namespace App\Enums;

enum QueuePriority: string
{
    case High = 'high';
    case Normal = 'normal';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => 'High',
            self::Normal => 'Normal',
            self::Low => 'Low',
        };
    }

    public function queueName(): string
    {
        return 'webhooks.'.$this->value;
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::High => 'bg-rose-500/10 text-rose-300 ring-rose-500/30',
            self::Normal => 'bg-indigo-500/10 text-indigo-300 ring-indigo-500/30',
            self::Low => 'bg-slate-500/10 text-slate-300 ring-slate-500/30',
        };
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::High => 'bg-rose-400',
            self::Normal => 'bg-indigo-400',
            self::Low => 'bg-slate-400',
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
