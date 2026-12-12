<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_controls', function (Blueprint $table) {
            $table->id();
            $table->string('queue_name')->unique();
            $table->boolean('is_paused')->default(false);
            $table->unsignedInteger('max_concurrency')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_controls');
    }
};
