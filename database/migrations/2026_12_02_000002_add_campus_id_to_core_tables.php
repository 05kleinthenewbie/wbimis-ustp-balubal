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
        $defaultCampusId = DB::table('campuses')->where('is_default', true)->value('id')
            ?? DB::table('campuses')->where('code', 'BALUBAL')->value('id');

        foreach (['users', 'facilities', 'service_requests', 'inventory_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            });

            if ($defaultCampusId !== null) {
                DB::table($tableName)
                    ->whereNull('campus_id')
                    ->update(['campus_id' => $defaultCampusId]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['inventory_items', 'service_requests', 'facilities', 'users'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('campus_id');
            });
        }
    }
};
