<?php

namespace App\Console\Commands;

use App\Services\AlertService;
use Illuminate\Console\Command;

class EvaluateAlerts extends Command
{
    protected $signature = 'webhooks:evaluate-alerts';

    protected $description = 'Evaluate alert rules and dispatch notifications for breaches';

    public function handle(AlertService $alerts): int
    {
        $triggered = $alerts->evaluateAll();

        $this->info($triggered > 0
            ? "Dispatched {$triggered} alert(s)."
            : 'No alert rules breached.');

        return self::SUCCESS;
    }
}
