<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('defective_equipment') && Schema::hasColumn('defective_equipment', 'job_order_id')) {
            Schema::table('defective_equipment', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('job_order_id');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_designated_technician')) {
            Schema::table('users', function (Blueprint $table): void {
                if (Schema::hasIndex('users', ['is_designated_technician'])) {
                    $table->dropIndex(['is_designated_technician']);
                }
                $table->dropColumn('is_designated_technician');
            });
        }

        if (Schema::hasTable('notifications')) {
            DB::table('notifications')
                ->whereIn('notification_type', ['service_request', 'job_order'])
                ->delete();
        }

        if (Schema::hasTable('audit_logs')) {
            DB::table('audit_logs')
                ->whereIn('module_name', ['service_requests', 'job_orders', 'service_categories', 'service_types'])
                ->delete();
        }

        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')
                ->whereIn('group', ['dpm', 'sla', 'priority'])
                ->delete();
        }

        Schema::dropIfExists('technician_responses');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('request_services');
        Schema::dropIfExists('request_items');
        Schema::dropIfExists('job_orders');
        Schema::dropIfExists('service_requests');
        Schema::dropIfExists('service_types');
        Schema::dropIfExists('service_categories');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way module removal migration.
    }
};
