<?php

namespace App\Console\Commands;

use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Services\QueueControlService;
use Illuminate\Console\Command;

class ProcessDueWebhookDeliveries extends Command
{
    /**
     * @var string
     */
    protected $signature = 'webhooks:process-due {--limit=100 : Maximum number of deliveries to dispatch}';

    /**
     * @var string
     */
    protected $description = 'Dispatch pending webhook deliveries that are due for a retry';

    public function handle(QueueControlService $queues): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $deliveries = Delivery::query()
            ->pending()
            ->ready()
            ->where(function ($query): void {
                $query->whereNull('next_attempt_at')
                    ->orWhere('next_attempt_at', '<=', now());
            })
            ->where('updated_at', '<=', now()->subSeconds(15))
            ->orderBy('next_attempt_at')
            ->limit($limit)
            ->get();

        $dispatched = 0;
        $paused = 0;

        $deliveries->each(function (Delivery $delivery) use ($queues, &$dispatched, &$paused): void {
            if ($queues->isPaused($delivery->queueName())) {
                $paused++;

                return;
            }

            DeliverWebhook::dispatch($delivery);
            $dispatched++;
        });

        $this->info("Dispatched {$dispatched} due webhook deliveries.");

        if ($paused > 0) {
            $this->warn("Skipped {$paused} deliveries on paused queues.");
        }

        return self::SUCCESS;
    }
}
