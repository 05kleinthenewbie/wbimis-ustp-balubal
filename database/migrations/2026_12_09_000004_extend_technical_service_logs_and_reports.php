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
        Schema::table('job_request_logs', function (Blueprint $table): void {
            $table->foreignId('inventory_item_id')
                ->nullable()
                ->after('actor_id')
                ->constrained('inventory_items')
                ->nullOnDelete();
            $table->timestamp('service_performed_at')->nullable()->after('remote_tool_used');
            $table->text('diagnosis')->nullable()->after('service_performed_at');
            $table->text('troubleshooting_steps')->nullable()->after('diagnosis');
            $table->text('actions_taken')->nullable()->after('troubleshooting_steps');
            $table->text('parts_used')->nullable()->after('actions_taken');
            $table->string('condition_before', 30)->nullable()->after('parts_used');
            $table->string('condition_after', 30)->nullable()->after('condition_before');
            $table->string('service_outcome', 50)->nullable()->after('condition_after');
            $table->text('recommendations')->nullable()->after('service_outcome');
        });

        Schema::table('technical_reports', function (Blueprint $table): void {
            $table->string('service_dates', 150)->nullable()->after('inventory_item_id');
            $table->text('work_performed')->nullable()->after('diagnostic_summary');
            $table->text('parts_used')->nullable()->after('work_performed');
            $table->string('equipment_condition', 50)->nullable()->after('parts_used');
            $table->unsignedSmallInteger('revision_no')->default(1)->after('approval_status');
            $table->foreignId('previous_report_id')
                ->nullable()
                ->after('revision_no')
                ->constrained('technical_reports')
                ->nullOnDelete();
        });

        Schema::table('job_request_attachments', function (Blueprint $table): void {
            $table->foreignId('job_request_log_id')
                ->nullable()
                ->after('job_request_id')
                ->constrained('job_request_logs')
                ->nullOnDelete();
            $table->foreignId('technical_report_id')
                ->nullable()
                ->after('job_request_log_id')
                ->constrained('technical_reports')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_request_attachments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('technical_report_id');
            $table->dropConstrainedForeignId('job_request_log_id');
        });

        Schema::table('technical_reports', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('previous_report_id');
            $table->dropColumn([
                'service_dates',
                'work_performed',
                'parts_used',
                'equipment_condition',
                'revision_no',
            ]);
        });

        Schema::table('job_request_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inventory_item_id');
            $table->dropColumn([
                'service_performed_at',
                'diagnosis',
                'troubleshooting_steps',
                'actions_taken',
                'parts_used',
                'condition_before',
                'condition_after',
                'service_outcome',
                'recommendations',
            ]);
        });
    }
};
