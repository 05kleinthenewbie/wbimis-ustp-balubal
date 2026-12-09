<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class DpmSettingsSeeder extends Seeder
{
    /**
     * Ensure default DPM-USTP-ICT-001 settings exist without overwriting existing values.
     */
    public function run(): void
    {
        foreach (SystemSetting::defaults() as $key => $definition) {
            SystemSetting::firstOrCreate(
                ['key' => $key],
                [
                    'value' => $definition['value'],
                    'group' => $definition['group'],
                    'type' => $definition['type'],
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                ]
            );
        }
    }
}
