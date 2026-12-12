<?php

namespace App\Enums;

enum OrganizationRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Developer = 'developer';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Developer => 'Developer',
            self::Viewer => 'Viewer',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Full access, including organization settings and billing.',
            self::Admin => 'Manage projects, members, API keys, sources, endpoints, and events.',
            self::Developer => 'View everything and manage/replay events.',
            self::Viewer => 'Read-only access.',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Owner => 'bg-indigo-500/10 text-indigo-300 ring-indigo-500/30',
            self::Admin => 'bg-emerald-500/10 text-emerald-300 ring-emerald-500/30',
            self::Developer => 'bg-sky-500/10 text-sky-300 ring-sky-500/30',
            self::Viewer => 'bg-slate-500/10 text-slate-300 ring-slate-500/30',
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Admin => [
                Permission::View,
                Permission::ManageSources,
                Permission::ManageEndpoints,
                Permission::ManageEvents,
                Permission::ReplayEvents,
                Permission::ManageQueue,
                Permission::ManageMembers,
                Permission::ManageProjects,
                Permission::ManageApiKeys,
                Permission::ManageAlerts,
            ],
            self::Developer => [
                Permission::View,
                Permission::ManageEvents,
                Permission::ReplayEvents,
            ],
            self::Viewer => [
                Permission::View,
            ],
        };
    }

    public function can(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    public function isAtLeast(OrganizationRole $role): bool
    {
        $order = [self::Viewer, self::Developer, self::Admin, self::Owner];

        return array_search($this, $order, true) >= array_search($role, $order, true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
