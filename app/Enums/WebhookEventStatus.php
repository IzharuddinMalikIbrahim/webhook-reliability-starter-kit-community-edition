<?php

namespace App\Enums;

enum WebhookEventStatus: string
{
    case Received = 'received';
    case Processing = 'processing';
    case Delivered = 'delivered';
    case PartiallyFailed = 'partially_failed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Processing => 'Processing',
            self::Delivered => 'Delivered',
            self::PartiallyFailed => 'Partially failed',
            self::Failed => 'Failed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Received => 'bg-slate-500/10 text-slate-300 ring-slate-500/30',
            self::Processing => 'bg-sky-500/10 text-sky-300 ring-sky-500/30',
            self::Delivered => 'bg-emerald-500/10 text-emerald-300 ring-emerald-500/30',
            self::PartiallyFailed => 'bg-amber-500/10 text-amber-300 ring-amber-500/30',
            self::Failed => 'bg-rose-500/10 text-rose-300 ring-rose-500/30',
        };
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Received => 'bg-slate-400',
            self::Processing => 'bg-sky-400 animate-pulse',
            self::Delivered => 'bg-emerald-400',
            self::PartiallyFailed => 'bg-amber-400',
            self::Failed => 'bg-rose-400',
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
