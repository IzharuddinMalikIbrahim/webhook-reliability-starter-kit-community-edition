<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->unsignedBigInteger('events_count')->default(0);
            $table->unsignedBigInteger('deliveries_count')->default(0);
            $table->unsignedBigInteger('dlq_count')->default(0);
            $table->unsignedBigInteger('replay_count')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'project_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_counters');
    }
};
