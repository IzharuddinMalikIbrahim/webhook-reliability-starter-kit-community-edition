<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Move any pre-existing single-tenant data into a default organization and
     * project, and grant every existing user ownership of that organization.
     *
     * Fresh installs (empty tables) are skipped; the seeder provisions demo
     * organizations and projects instead.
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
            'name' => 'Default Organization',
            'slug' => 'default',
            'description' => 'Created automatically while upgrading to multi-tenancy.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $projectId = DB::table('projects')->insertGetId([
            'organization_id' => $organizationId,
            'name' => 'Default Project',
            'slug' => 'default',
            'description' => 'Holds all webhook data that existed before multi-tenancy.',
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

        foreach (DB::table('users')->pluck('id') as $userId) {
            $exists = DB::table('organization_user')
                ->where('organization_id', $organizationId)
                ->where('user_id', $userId)
                ->exists();

            if (! $exists) {
                DB::table('organization_user')->insert([
                    'organization_id' => $organizationId,
                    'user_id' => $userId,
                    'role' => 'owner',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Data backfill is intentionally irreversible.
    }
};
