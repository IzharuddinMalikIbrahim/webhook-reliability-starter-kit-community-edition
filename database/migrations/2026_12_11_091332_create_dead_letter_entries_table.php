<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dead_letter_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('delivery_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('webhook_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('endpoint_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type')->index();
            $table->string('endpoint_name')->nullable();
            $table->string('source_name')->nullable();
            $table->string('error_type')->index();
            $table->text('error_message')->nullable();
            $table->json('payload');
            $table->json('headers')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedInteger('retry_count')->default(0);
            $table->timestamp('failed_at')->index();
            $table->timestamp('requeued_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['resolved_at', 'failed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dead_letter_entries');
    }
};
