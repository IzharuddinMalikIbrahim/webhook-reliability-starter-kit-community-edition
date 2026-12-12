<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('endpoints', function (Blueprint $table) {
            $table->unsignedTinyInteger('health_score')->nullable()->after('last_failure_at');
            $table->string('health_grade', 20)->nullable()->after('health_score');
            $table->timestamp('health_scored_at')->nullable()->after('health_grade');
        });
    }

    public function down(): void
    {
        Schema::table('endpoints', function (Blueprint $table) {
            $table->dropColumn(['health_score', 'health_grade', 'health_scored_at']);
        });
    }
};
