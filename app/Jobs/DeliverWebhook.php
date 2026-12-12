<?php

namespace App\Jobs;

use App\Models\Delivery;
use App\Services\QueueControlService;
use App\Services\WebhookDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public Delivery $delivery)
    {
        $this->onQueue($delivery->queueName());
    }

    public function handle(WebhookDeliveryService $deliveries, QueueControlService $queues): void
    {
        $queues->heartbeat($this->delivery->queueName());

        $deliveries->attempt($this->delivery);
    }
}
