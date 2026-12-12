<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\Project;

class TenantContext
{
    private ?Organization $organization = null;

    private ?Project $project = null;

    public function set(?Organization $organization, ?Project $project): void
    {
        $this->organization = $organization;
        $this->project = $project;
    }

    public function organization(): ?Organization
    {
        return $this->organization;
    }

    public function project(): ?Project
    {
        return $this->project;
    }

    public function organizationId(): ?int
    {
        return $this->organization?->id;
    }

    public function projectId(): ?int
    {
        return $this->project?->id;
    }

    public function hasProject(): bool
    {
        return $this->projectId() !== null;
    }

    public function hasOrganization(): bool
    {
        return $this->organizationId() !== null;
    }

    public function flush(): void
    {
        $this->organization = null;
        $this->project = null;
    }
}
