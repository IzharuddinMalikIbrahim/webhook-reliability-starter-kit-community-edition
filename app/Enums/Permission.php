<?php

namespace App\Enums;

enum Permission: string
{
    case View = 'view';
    case ManageSources = 'manage-sources';
    case ManageEndpoints = 'manage-endpoints';
    case ManageEvents = 'manage-events';
    case ReplayEvents = 'replay-events';
    case ManageQueue = 'manage-queue';
    case ManageMembers = 'manage-members';
    case ManageProjects = 'manage-projects';
    case ManageApiKeys = 'manage-api-keys';
    case ManageAlerts = 'manage-alerts';
    case ManageOrganization = 'manage-organization';

    public function label(): string
    {
        return match ($this) {
            self::View => 'View',
            self::ManageSources => 'Manage sources',
            self::ManageEndpoints => 'Manage endpoints',
            self::ManageEvents => 'Manage events',
            self::ReplayEvents => 'Replay events',
            self::ManageQueue => 'Manage queues',
            self::ManageMembers => 'Manage members',
            self::ManageProjects => 'Manage projects',
            self::ManageApiKeys => 'Manage API keys',
            self::ManageAlerts => 'Manage alerts',
            self::ManageOrganization => 'Manage organization',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
