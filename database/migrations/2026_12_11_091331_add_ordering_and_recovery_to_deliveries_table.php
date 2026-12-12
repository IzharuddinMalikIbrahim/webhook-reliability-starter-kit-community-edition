<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->string('order_key')->nullable()->after('max_attempts');
            $table->unsignedBigInteger('waiting_on_delivery_id')->nullable()->after('order_key');
            $table->unsignedInteger('deferral_count')->default(0)->after('replay_count');
            $table->timestamp('last_recovered_at')->nullable()->after('exhausted_at');

            $table->index(['endpoint_id', 'order_key']);
            $table->index('waiting_on_delivery_id');
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropIndex(['endpoint_id', 'order_key']);
            $table->dropIndex(['waiting_on_delivery_id']);
            $table->dropColumn([
                'order_key',
                'waiting_on_delivery_id',
                'deferral_count',
                'last_recovered_at',
            ]);
        });
    }
};
