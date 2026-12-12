<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\OrganizationRole;
use App\Enums\Permission;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function roleIn(Organization $organization): ?OrganizationRole
    {
        $membership = $this->organizations()
            ->whereKey($organization->id)
            ->first();

        $role = $membership?->pivot?->role;

        return $role !== null ? OrganizationRole::tryFrom($role) : null;
    }

    public function belongsToOrganization(Organization $organization): bool
    {
        return $this->roleIn($organization) !== null;
    }

    public function hasPermissionIn(Organization $organization, Permission $permission): bool
    {
        return $this->roleIn($organization)?->can($permission) ?? false;
    }

    /**
     * All projects the user can reach through their organization memberships.
     *
     * @return Collection<int, Project>
     */
    public function accessibleProjects(): Collection
    {
        $organizationIds = $this->organizations()->pluck('organizations.id');

        return Project::query()
            ->whereIn('organization_id', $organizationIds)
            ->orderBy('name')
            ->get();
    }
}
