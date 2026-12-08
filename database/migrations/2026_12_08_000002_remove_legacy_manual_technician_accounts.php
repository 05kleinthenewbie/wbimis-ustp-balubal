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
        if (! Schema::hasTable('users') || ! Schema::hasTable('roles')) {
            return;
        }

        $ictAdminRoleId = DB::table('roles')
            ->where('role_name', 'ict_admin')
            ->value('id');

        if (! $ictAdminRoleId) {
            return;
        }

        $legacyIds = DB::table('users')
            ->where('role_id', $ictAdminRoleId)
            ->where('is_technician', true)
            ->pluck('id')
            ->all();

        if ($legacyIds === []) {
            return;
        }

        if (Schema::hasTable('job_orders')) {
            DB::table('job_orders')
                ->whereIn('assigned_to', $legacyIds)
                ->update(['assigned_to' => null]);
        }

        DB::table('users')
            ->whereIn('id', $legacyIds)
            ->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Deleted legacy manual technician records are not restored on rollback.
    }
};
