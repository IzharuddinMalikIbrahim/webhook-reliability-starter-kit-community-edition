<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\Project;

/**
 * The canonical fallback tenant.
 *
 * Used to attach single-tenant data during local/testing bootstraps and as the
 * default project for model factories, so existing tests keep working while
 * still exercising real project scoping.
 */
class DefaultTenant
{
    public const ORGANIZATION_SLUG = 'default-organization';

    public const PROJECT_SLUG = 'default-project';

    /**
     * @return array{0: Organization, 1: Project}
     */
    public static function ensure(): array
    {
        $organization = Organization::query()->firstOrCreate(
            ['slug' => self::ORGANIZATION_SLUG],
            [
                'name' => 'Default Organization',
                'description' => 'Fallback organization for local development and tests.',
            ],
        );

        $project = Project::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'slug' => self::PROJECT_SLUG],
            [
                'name' => 'Default Project',
                'description' => 'Fallback project for local development and tests.',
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
