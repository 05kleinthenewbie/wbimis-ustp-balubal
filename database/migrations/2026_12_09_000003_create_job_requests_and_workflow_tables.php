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
        Schema::create('job_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('form_number', 32)->unique();
            $table->string('doc_code', 50)->default('FM-USTP-ICT-001');
            $table->string('revision_no', 20)->default('00');
            $table->string('effective_date', 30)->default('03.17.25');

            $table->foreignId('requester_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('campus_id')
                ->nullable()
                ->constrained('campuses')
                ->nullOnDelete();
            $table->foreignId('department_id')
                ->nullable()
                ->constrained('departments')
                ->nullOnDelete();
            $table->string('requester_contact', 50)->nullable();

            $table->foreignId('received_by_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('evaluated_by_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('assigned_staff_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('closed_by_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('request_channel', 20)->default('portal')->index();
            $table->string('location', 255)->nullable();
            $table->text('problem_description');
            $table->boolean('affects_entire_department')->default(false)->index();
            $table->boolean('is_repair_request')->default(false)->index();

            $table->string('suggested_priority', 20)->nullable();
            $table->string('priority_level', 20)->nullable()->index();
            $table->string('priority_basis', 255)->nullable();
            $table->boolean('is_urgent')->default(false)->index();

            $table->string('status', 40)->default('incoming')->index();
            $table->text('info_requested_note')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamp('requested_at')->useCurrent()->index();
            $table->timestamp('response_due_at')->nullable()->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('resolution_due_at')->nullable()->index();

            $table->timestamp('out_of_commission_since')->nullable();
            $table->boolean('needs_temp_replacement')->default(false)->index();
            $table->foreignId('replacement_inventory_item_id')
                ->nullable()
                ->constrained('inventory_items')
                ->nullOnDelete();
            $table->timestamp('replacement_issued_at')->nullable();

            $table->boolean('remote_support_requested')->default(false);
            $table->boolean('remote_support_permitted')->default(false);
            $table->timestamp('remote_support_permitted_at')->nullable();

            $table->text('staff_findings')->nullable();
            $table->text('recommendation')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->boolean('requester_verified')->nullable();
            $table->text('verification_remarks')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('feedback_comment')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['status', 'priority_level', 'requested_at'], 'jr_status_priority_requested_idx');
            $table->index(['assigned_staff_id', 'status'], 'jr_staff_status_idx');
            $table->index(['requester_id', 'status'], 'jr_requester_status_idx');
        });

        Schema::create('job_request_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_request_id')
                ->constrained('job_requests')
                ->restrictOnDelete();
            $table->foreignId('service_type_id')
                ->constrained('ict_service_types')
                ->restrictOnDelete();
            $table->string('action_requested', 60)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('other_specification', 255)->nullable();
            $table->timestamps();

            $table->unique(
                ['job_request_id', 'service_type_id', 'action_requested'],
                'jrs_request_type_action_unique'
            );
        });

        Schema::create('job_request_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_request_id')
                ->constrained('job_requests')
                ->restrictOnDelete();
            $table->foreignId('inventory_item_id')
                ->constrained('inventory_items')
                ->restrictOnDelete();
            $table->string('reported_issue', 500)->nullable();
            $table->timestamps();

            $table->unique(['job_request_id', 'inventory_item_id'], 'jri_request_item_unique');
        });

        Schema::create('job_request_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_request_id')
                ->constrained('job_requests')
                ->restrictOnDelete();
            $table->foreignId('uploaded_by_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('original_name', 255);
            $table->string('file_path', 500);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->timestamps();

            $table->index('job_request_id', 'jra_job_request_idx');
        });

        Schema::create('job_request_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_request_id')
                ->constrained('job_requests')
                ->restrictOnDelete();
            $table->foreignId('actor_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('log_type', 32)->index();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->text('remarks');
            $table->string('remote_tool_used', 100)->nullable();
            $table->timestamps();

            $table->index(['job_request_id', 'created_at'], 'jrl_request_created_idx');
        });

        Schema::create('technical_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('report_number', 32)->unique();
            $table->foreignId('job_request_id')
                ->constrained('job_requests')
                ->restrictOnDelete();
            $table->foreignId('submitted_by_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('inventory_item_id')
                ->nullable()
                ->constrained('inventory_items')
                ->nullOnDelete();
            $table->text('diagnostic_summary');
            $table->text('recommendation');
            $table->string('repair_outcome', 40)->index();
            $table->string('approval_status', 30)->default('pending')->index();
            $table->foreignId('approver_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('approver_remarks')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamp('reviewed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['job_request_id', 'approval_status'], 'tr_request_approval_idx');
        });

        if (Schema::hasTable('defective_equipment') && ! Schema::hasColumn('defective_equipment', 'job_request_id')) {
            Schema::table('defective_equipment', function (Blueprint $table): void {
                $table->foreignId('job_request_id')
                    ->nullable()
                    ->after('item_id')
                    ->constrained('job_requests')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('defective_equipment') && Schema::hasColumn('defective_equipment', 'job_request_id')) {
            Schema::table('defective_equipment', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('job_request_id');
            });
        }

        Schema::dropIfExists('technical_reports');
        Schema::dropIfExists('job_request_logs');
        Schema::dropIfExists('job_request_attachments');
        Schema::dropIfExists('job_request_items');
        Schema::dropIfExists('job_request_services');
        Schema::dropIfExists('job_requests');
    }
};
