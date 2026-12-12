<?php

namespace App\Console\Commands;

use App\Models\Endpoint;
use App\Services\EndpointHealthService;
use Illuminate\Console\Command;

class ScoreEndpointHealth extends Command
{
    protected $signature = 'webhooks:score-endpoints {--window= : Scoring window such as 1h, 24h, 7d, 30d}';

    protected $description = 'Recompute the health score for every delivery endpoint';

    public function handle(EndpointHealthService $health): int
    {
        $window = $this->option('window') ?: null;
        $scored = 0;

        Endpoint::query()->chunkById(100, function ($endpoints) use ($health, $window, &$scored): void {
            foreach ($endpoints as $endpoint) {
                $health->persist($endpoint, $window);
                $scored++;
            }
        });

        $this->info("Scored {$scored} endpoint(s).");

        return self::SUCCESS;
    }
}
