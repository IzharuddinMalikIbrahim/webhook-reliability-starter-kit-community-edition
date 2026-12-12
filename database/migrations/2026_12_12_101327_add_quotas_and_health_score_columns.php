<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedBigInteger('monthly_event_quota')->nullable()->after('description');
            $table->unsignedBigInteger('monthly_delivery_quota')->nullable()->after('monthly_event_quota');
            $table->unsignedInteger('max_projects')->nullable()->after('monthly_delivery_quota');
            $table->unsignedInteger('max_members')->nullable()->after('max_projects');
            $table->unsignedInteger('max_endpoints')->nullable()->after('max_members');
        });

        Schema::table('endpoints', function (Blueprint $table) {
            $table->unsignedTinyInteger('health_score')->nullable()->after('last_failure_at');
            $table->string('health_grade', 20)->nullable()->after('health_score');
            $table->timestamp('health_scored_at')->nullable()->after('health_grade');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn([
                'monthly_event_quota',
                'monthly_delivery_quota',
                'max_projects',
                'max_members',
                'max_endpoints',
            ]);
        });

        Schema::table('endpoints', function (Blueprint $table) {
            $table->dropColumn(['health_score', 'health_grade', 'health_scored_at']);
        });
    }
};
