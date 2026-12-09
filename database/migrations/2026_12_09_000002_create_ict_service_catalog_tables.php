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
        Schema::create('ict_service_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('ict_service_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')
                ->constrained('ict_service_categories')
                ->restrictOnDelete();
            $table->string('name', 100);
            $table->string('default_action', 60)->nullable();
            $table->boolean('requires_repair_report')->default(false);
            $table->boolean('student_eligible')->default(false)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['category_id', 'name'], 'ict_service_types_category_name_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ict_service_types');
        Schema::dropIfExists('ict_service_categories');
    }
};
