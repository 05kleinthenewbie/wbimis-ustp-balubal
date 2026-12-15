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
        if (Schema::hasTable('incident_reports') && ! Schema::hasTable('incident_records')) {
            if (Schema::hasTable('incident_attachments')) {
                Schema::table('incident_attachments', function (Blueprint $table): void {
                    $table->dropForeign(['incident_id']);
                });
            }

            Schema::rename('incident_reports', 'incident_records');

            if (Schema::hasTable('incident_attachments')) {
                Schema::table('incident_attachments', function (Blueprint $table): void {
                    $table->foreign('incident_id')
                        ->references('id')
                        ->on('incident_records')
                        ->cascadeOnDelete();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('incident_records') && ! Schema::hasTable('incident_reports')) {
            if (Schema::hasTable('incident_attachments')) {
                Schema::table('incident_attachments', function (Blueprint $table): void {
                    $table->dropForeign(['incident_id']);
                });
            }

            Schema::rename('incident_records', 'incident_reports');

            if (Schema::hasTable('incident_attachments')) {
                Schema::table('incident_attachments', function (Blueprint $table): void {
                    $table->foreign('incident_id')
                        ->references('id')
                        ->on('incident_reports')
                        ->cascadeOnDelete();
                });
            }
        }
    }
};
