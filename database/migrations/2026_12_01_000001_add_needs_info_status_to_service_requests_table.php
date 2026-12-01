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
        Schema::table('service_requests', function (Blueprint $table) {
            $table->enum('request_status', ['pending', 'needs_info', 'approved', 'rejected', 'completed'])
                ->default('pending')
                ->change();
            $table->text('info_requested_note')->nullable()->after('rejection_reason');
            $table->timestamp('info_requested_at')->nullable()->after('info_requested_note');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn(['info_requested_note', 'info_requested_at']);
            $table->enum('request_status', ['pending', 'approved', 'rejected', 'completed'])
                ->default('pending')
                ->change();
        });
    }
};
