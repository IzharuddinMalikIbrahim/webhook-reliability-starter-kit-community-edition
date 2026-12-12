<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Move any pre-existing single-tenant data into the default workspace and
     * project. Fresh installs (empty tables) are skipped; the seeder provisions
     * the demo workspace and project instead.
     */
    public function up(): void
    {
        $hasExistingData = DB::table('sources')->exists()
            || DB::table('endpoints')->exists()
            || DB::table('webhook_events')->exists();

        if (! $hasExistingData) {
            return;
        }

        $now = now();

        $organizationId = DB::table('organizations')->insertGetId([
            'name' => 'Default Workspace',
            'slug' => 'default',
            'description' => 'Created automatically to hold webhook data from before the workspace split.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $projectId = DB::table('projects')->insertGetId([
            'organization_id' => $organizationId,
            'name' => 'Default Project',
            'slug' => 'default',
            'description' => 'Holds all webhook data that existed before the workspace split.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([
            'sources',
            'endpoints',
            'webhook_events',
            'deliveries',
            'delivery_attempts',
            'dead_letter_entries',
        ] as $table) {
            DB::table($table)->whereNull('project_id')->update(['project_id' => $projectId]);
        }
    }

    public function down(): void
    {
        // Data backfill is intentionally irreversible.
    }
};
