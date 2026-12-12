<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('endpoints', function (Blueprint $table) {
            $table->string('queue_name')->nullable()->after('timeout_seconds');
            $table->string('queue_priority')->default('normal')->after('queue_name');
            $table->unsignedSmallInteger('max_requests_per_second')->default(10)->after('queue_priority');
            $table->unsignedSmallInteger('max_concurrent_requests')->default(10)->after('max_requests_per_second');
            $table->unsignedTinyInteger('circuit_failure_threshold')->default(5)->after('max_concurrent_requests');
            $table->unsignedInteger('circuit_cooldown_seconds')->default(60)->after('circuit_failure_threshold');
            $table->string('circuit_state')->default('closed')->after('circuit_cooldown_seconds');
            $table->unsignedInteger('consecutive_failures')->default(0)->after('circuit_state');
            $table->timestamp('circuit_opened_at')->nullable()->after('consecutive_failures');
            $table->timestamp('cooldown_until')->nullable()->after('circuit_opened_at');
            $table->boolean('ordering_enabled')->default(false)->after('cooldown_until');
            $table->string('ordering_key_path')->default('data.order_id')->after('ordering_enabled');

            $table->index(['queue_priority', 'is_active']);
            $table->index('circuit_state');
        });
    }

    public function down(): void
    {
        Schema::table('endpoints', function (Blueprint $table) {
            $table->dropIndex(['queue_priority', 'is_active']);
            $table->dropIndex(['circuit_state']);
            $table->dropColumn([
                'queue_name',
                'queue_priority',
                'max_requests_per_second',
                'max_concurrent_requests',
                'circuit_failure_threshold',
                'circuit_cooldown_seconds',
                'circuit_state',
                'consecutive_failures',
                'circuit_opened_at',
                'cooldown_until',
                'ordering_enabled',
                'ordering_key_path',
            ]);
        });
    }
};
