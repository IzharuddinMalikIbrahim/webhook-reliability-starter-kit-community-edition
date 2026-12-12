<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('delivery_attempts', function (Blueprint $table) {
            $table->longText('request_body')->nullable()->after('request_headers');
            $table->json('response_headers')->nullable()->after('response_body');
            $table->string('exception_class')->nullable()->after('error_message');
            $table->longText('error_trace')->nullable()->after('exception_class');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('delivery_attempts', function (Blueprint $table) {
            $table->dropColumn(['request_body', 'response_headers', 'exception_class', 'error_trace']);
        });
    }
};
