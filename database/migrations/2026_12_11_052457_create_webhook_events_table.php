<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type');
            $table->string('idempotency_key');
            $table->longText('payload');
            $table->json('headers')->nullable();
            $table->string('signature', 1024)->nullable();
            $table->boolean('signature_valid')->default(true);
            $table->string('status')->default('received');
            $table->unsignedInteger('duplicate_attempts')->default(0);
            $table->timestamp('last_duplicate_at')->nullable();
            $table->unsignedInteger('replay_count')->default(0);
            $table->timestamp('last_replayed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->unique(['source_id', 'idempotency_key']);
            $table->index(['status', 'created_at']);
            $table->index('event_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
