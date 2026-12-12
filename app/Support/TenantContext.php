<?php

namespace App\Support;

use App\Enums\OrganizationRole;
use App\Enums\Permission;
use App\Models\Organization;
use App\Models\Project;

class TenantContext
{
    private ?Organization $organization = null;

    private ?Project $project = null;

    private ?OrganizationRole $role = null;

    public function set(?Organization $organization, ?Project $project, ?OrganizationRole $role = null): void
    {
        $this->organization = $organization;
        $this->project = $project;
        $this->role = $role;
    }

    public function organization(): ?Organization
    {
        return $this->organization;
    }

    public function project(): ?Project
    {
        return $this->project;
    }

    public function role(): ?OrganizationRole
    {
        return $this->role;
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

    public function can(Permission $permission): bool
    {
        if ($this->role === null) {
            return false;
        }

        if ($permission === Permission::View) {
            return true;
        }

        return $this->role->can($permission);
    }

    public function flush(): void
    {
        $this->organization = null;
        $this->project = null;
        $this->role = null;
    }
}
