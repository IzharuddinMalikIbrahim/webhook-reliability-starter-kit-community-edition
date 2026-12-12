<?php

namespace App\Console\Commands;

use App\Services\QueueControlService;
use Illuminate\Console\Command;

class RecoverStaleWebhookDeliveries extends Command
{
    /**
     * @var string
     */
    protected $signature = 'webhooks:recover-stale {--limit=100 : Maximum number of stale deliveries to recover}';

    /**
     * @var string
     */
    protected $description = 'Recover deliveries stuck in progress after a worker crash';

    public function handle(QueueControlService $queues): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $recovered = $queues->recoverStaleDeliveries($limit);

        $this->info("Recovered {$recovered} stale webhook deliveries.");

        return self::SUCCESS;
    }
}
