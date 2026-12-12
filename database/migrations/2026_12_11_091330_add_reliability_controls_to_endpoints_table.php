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
            $table->boolean('ordering_enabled')->default(false)->after('max_concurrent_requests');
            $table->string('ordering_key_path')->default('data.order_id')->after('ordering_enabled');

            $table->index(['queue_priority', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('endpoints', function (Blueprint $table) {
            $table->dropIndex(['queue_priority', 'is_active']);
            $table->dropColumn([
                'queue_name',
                'queue_priority',
                'max_requests_per_second',
                'max_concurrent_requests',
                'ordering_enabled',
                'ordering_key_path',
            ]);
        });
    }
};
