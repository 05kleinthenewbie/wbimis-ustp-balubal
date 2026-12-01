<?php

use App\Models\SystemSetting;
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
        Schema::create('campuses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->string('group', 50)->default('general')->index();
            $table->string('type', 20)->default('string');
            $table->string('label', 150)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $now = now();

        $campuses = [
            ['code' => 'ALUBIJID', 'name' => 'Alubijid', 'is_active' => true, 'is_default' => false],
            ['code' => 'BALUBAL', 'name' => 'Balubal', 'is_active' => true, 'is_default' => true],
            ['code' => 'CDO', 'name' => 'Cagayan de Oro', 'is_active' => true, 'is_default' => false],
            ['code' => 'CLAVERIA', 'name' => 'Claveria', 'is_active' => true, 'is_default' => false],
            ['code' => 'JASAAN', 'name' => 'Jasaan', 'is_active' => true, 'is_default' => false],
            ['code' => 'OROQUIETA', 'name' => 'Oroquieta', 'is_active' => true, 'is_default' => false],
            ['code' => 'PANAON', 'name' => 'Panaon', 'is_active' => true, 'is_default' => false],
            ['code' => 'VILLANUEVA', 'name' => 'Villanueva', 'is_active' => true, 'is_default' => false],
        ];

        foreach ($campuses as $campus) {
            DB::table('campuses')->insert($campus + ['created_at' => $now, 'updated_at' => $now]);
        }

        foreach (SystemSetting::defaults() as $definition) {
            DB::table('system_settings')->insert([
                'key' => $definition['key'],
                'value' => $definition['value'],
                'group' => $definition['group'],
                'type' => $definition['type'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('campuses');
    }
};
