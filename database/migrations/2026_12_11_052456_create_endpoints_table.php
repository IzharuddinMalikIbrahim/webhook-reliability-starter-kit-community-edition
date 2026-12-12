<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('url');
            $table->text('description')->nullable();
            $table->text('secret');
            $table->json('event_types')->nullable();
            $table->unsignedTinyInteger('max_attempts')->default(5);
            $table->unsignedSmallInteger('timeout_seconds')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('endpoints');
    }
};
