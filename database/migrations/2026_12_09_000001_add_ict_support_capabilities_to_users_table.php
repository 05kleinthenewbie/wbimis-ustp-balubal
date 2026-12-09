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
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'is_designated_technician')) {
                    $table->boolean('is_designated_technician')
                        ->default(false)
                        ->after('is_technician')
                        ->index();
                }

                if (! Schema::hasColumn('users', 'ict_authority_level')) {
                    $table->string('ict_authority_level', 20)
                        ->nullable()
                        ->after('is_designated_technician')
                        ->index();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (Schema::hasColumn('users', 'ict_authority_level')) {
                    if (Schema::hasIndex('users', ['ict_authority_level'])) {
                        $table->dropIndex(['ict_authority_level']);
                    }

                    $table->dropColumn('ict_authority_level');
                }

                if (Schema::hasColumn('users', 'is_designated_technician')) {
                    if (Schema::hasIndex('users', ['is_designated_technician'])) {
                        $table->dropIndex(['is_designated_technician']);
                    }

                    $table->dropColumn('is_designated_technician');
                }
            });
        }
    }
};
