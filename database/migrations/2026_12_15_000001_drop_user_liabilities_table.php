<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('notifications')) {
            DB::table('notifications')
                ->where('notification_type', 'liability')
                ->delete();
        }

        Schema::dropIfExists('user_liabilities');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way cleanup migration for the removed user liabilities feature.
    }
};
