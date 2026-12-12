<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\Project;

/**
 * The single workspace used by the Community Edition.
 *
 * Used to resolve the active workspace and project for every request and as the
 * default project for model factories, so all data lives in the same workspace.
 */
class DefaultTenant
{
    public const ORGANIZATION_SLUG = 'default';

    public const PROJECT_SLUG = 'default';

    /**
     * @return array{0: Organization, 1: Project}
     */
    public static function ensure(): array
    {
        $organization = Organization::query()->firstOrCreate(
            ['slug' => self::ORGANIZATION_SLUG],
            [
                'name' => 'Default Workspace',
                'description' => 'The workspace that owns your webhook projects.',
            ],
        );

        $project = Project::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'slug' => self::PROJECT_SLUG],
            [
                'name' => 'Default Project',
                'description' => 'Holds this workspace’s sources, endpoints, events, and deliveries.',
            ],
        );

        return [$organization, $project];
    }

    public static function organization(): Organization
    {
        return self::ensure()[0];
    }

    public static function project(): Project
    {
        return self::ensure()[1];
    }

    public static function projectId(): int
    {
        return self::project()->id;
    }

    public static function organizationId(): int
    {
        return self::organization()->id;
    }
}
