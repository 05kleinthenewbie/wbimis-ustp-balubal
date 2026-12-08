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
        Schema::table('job_orders', function (Blueprint $table): void {
            $table->text('technical_recommendation')->nullable()->after('resolution');
            $table->string('technical_report_status', 20)->nullable()->after('technical_recommendation');
            $table->timestamp('technical_report_submitted_at')->nullable()->after('technical_report_status');
            $table->foreignId('technical_report_reviewed_by')->nullable()->after('technical_report_submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('technical_report_reviewed_at')->nullable()->after('technical_report_reviewed_by');
            $table->text('technical_report_review_notes')->nullable()->after('technical_report_reviewed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('technical_report_reviewed_by');
            $table->dropColumn([
                'technical_recommendation',
                'technical_report_status',
                'technical_report_submitted_at',
                'technical_report_reviewed_at',
                'technical_report_review_notes',
            ]);
        });
    }
};
