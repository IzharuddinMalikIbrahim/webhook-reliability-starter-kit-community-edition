<?php

namespace App\Services;

use App\Exceptions\QuotaExceededException;
use App\Models\Organization;
use App\Models\Project;
use App\Models\UsageCounter;

class UsageQuotaService
{
    public function recordEvent(Project $project): void
    {
        $this->counter($project)->bump('events_count');
    }

    public function recordDeliveries(Project $project, int $count): void
    {
        if ($count > 0) {
            $this->counter($project)->bump('deliveries_count', $count);
        }
    }

    public function recordDeadLetter(Project $project): void
    {
        $this->counter($project)->bump('dlq_count');
    }

    public function recordReplays(Project $project, int $count = 1): void
    {
        if ($count > 0) {
            $this->counter($project)->bump('replay_count', $count);
        }
    }

    public function eventQuotaExceeded(Project $project): bool
    {
        $organization = $project->organization;

        if ($organization === null || $organization->monthly_event_quota === null) {
            return false;
        }

        return $this->organizationUsage($organization)['events_count'] >= $organization->monthly_event_quota;
    }

    public function deliveryQuotaExceeded(Project $project): bool
    {
        $organization = $project->organization;

        if ($organization === null || $organization->monthly_delivery_quota === null) {
            return false;
        }

        return $this->organizationUsage($organization)['deliveries_count'] >= $organization->monthly_delivery_quota;
    }

    /**
     * @throws QuotaExceededException
     */
    public function ensureCanIngest(Project $project): void
    {
        if ($this->eventQuotaExceeded($project)) {
            throw QuotaExceededException::events();
        }
    }

    /**
     * @return array<string, int>
     */
    public function organizationUsage(Organization $organization): array
    {
        $counters = UsageCounter::query()
            ->where('organization_id', $organization->id)
            ->where('period', UsageCounter::currentPeriod())
            ->get();

        return [
            'events_count' => (int) $counters->sum('events_count'),
            'deliveries_count' => (int) $counters->sum('deliveries_count'),
            'dlq_count' => (int) $counters->sum('dlq_count'),
            'replay_count' => (int) $counters->sum('replay_count'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Organization $organization): array
    {
        $usage = $this->organizationUsage($organization);
        $warningPercent = (int) config('webhooks.quotas.warning_percent', 80);

        $metric = function (int $used, ?int $quota) use ($warningPercent): array {
            $percent = $quota !== null && $quota > 0 ? round(($used / $quota) * 100, 1) : null;

            return [
                'used' => $used,
                'quota' => $quota,
                'percent' => $percent,
                'remaining' => $quota !== null ? max(0, $quota - $used) : null,
                'state' => match (true) {
                    $quota !== null && $used >= $quota => 'exceeded',
                    $percent !== null && $percent >= $warningPercent => 'warning',
                    default => 'ok',
                },
            ];
        };

        return [
            'period' => UsageCounter::currentPeriod(),
            'events' => $metric($usage['events_count'], $organization->monthly_event_quota),
            'deliveries' => $metric($usage['deliveries_count'], $organization->monthly_delivery_quota),
            'projects' => $metric($organization->projects()->count(), $organization->max_projects),
            'members' => $metric($organization->members()->count(), $organization->max_members),
            'endpoints' => $metric(
                $organization->projects()->withCount('endpoints')->get()->sum('endpoints_count'),
                $organization->max_endpoints,
            ),
            'counters' => $usage,
        ];
    }

    private function counter(Project $project): UsageCounter
    {
        return UsageCounter::forProject($project->organization_id, $project->id);
    }
}
