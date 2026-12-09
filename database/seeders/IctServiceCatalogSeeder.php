<?php

namespace Database\Seeders;

use App\Models\IctServiceCategory;
use App\Models\IctServiceType;
use Illuminate\Database\Seeder;

class IctServiceCatalogSeeder extends Seeder
{
    /**
     * Seed canonical FM-USTP-ICT-001 service categories and service types.
     */
    public function run(): void
    {
        $catalog = [
            [
                'name' => 'Network Services',
                'slug' => 'network-services',
                'description' => 'Network, internet, printer, and phone connection requests.',
                'sort_order' => 1,
                'types' => [
                    ['name' => 'Network Connection', 'default_action' => 'New Connection', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Internet Connection', 'default_action' => 'Troubleshoot', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Printer Connection', 'default_action' => 'New Connection', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Phone Connection', 'default_action' => 'New Connection', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Others', 'default_action' => 'Troubleshoot', 'requires_repair_report' => false, 'student_eligible' => false],
                ],
            ],
            [
                'name' => 'Hardware Services',
                'slug' => 'hardware-services',
                'description' => 'Computer, laptop, printer, scanner, and mobile device technical support and repairs.',
                'sort_order' => 2,
                'types' => [
                    ['name' => 'Computer/Laptop', 'default_action' => 'Repair', 'requires_repair_report' => true, 'student_eligible' => false],
                    ['name' => 'Printer/Scanner', 'default_action' => 'Repair', 'requires_repair_report' => true, 'student_eligible' => false],
                    ['name' => 'Tablet/Mobile Phone', 'default_action' => 'Troubleshoot', 'requires_repair_report' => true, 'student_eligible' => false],
                    ['name' => 'Others', 'default_action' => 'Repair', 'requires_repair_report' => true, 'student_eligible' => false],
                ],
            ],
            [
                'name' => 'Software Services',
                'slug' => 'software-services',
                'description' => 'Operating system, office suites, anti-virus, and device driver installation or configuration.',
                'sort_order' => 3,
                'types' => [
                    ['name' => 'Operating System', 'default_action' => 'Installation', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Office Suites', 'default_action' => 'Installation', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Anti-Virus', 'default_action' => 'Installation', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Device Drivers', 'default_action' => 'Installation', 'requires_repair_report' => false, 'student_eligible' => false],
                    ['name' => 'Others', 'default_action' => 'Configuration', 'requires_repair_report' => false, 'student_eligible' => false],
                ],
            ],
            [
                'name' => 'Information System Services',
                'slug' => 'information-system-services',
                'description' => 'Institutional email, Microsoft 365 account provisioning, and information system assistance.',
                'sort_order' => 4,
                'types' => [
                    ['name' => 'E-mail', 'default_action' => 'Account Creation', 'requires_repair_report' => false, 'student_eligible' => true],
                    ['name' => 'Microsoft 365', 'default_action' => 'Account Creation', 'requires_repair_report' => false, 'student_eligible' => true],
                    ['name' => 'Others', 'default_action' => 'Configuration', 'requires_repair_report' => false, 'student_eligible' => false],
                ],
            ],
        ];

        foreach ($catalog as $categoryData) {
            $category = IctServiceCategory::firstOrCreate(
                ['slug' => $categoryData['slug']],
                [
                    'name' => $categoryData['name'],
                    'description' => $categoryData['description'],
                    'sort_order' => $categoryData['sort_order'],
                    'is_active' => true,
                ]
            );

            foreach ($categoryData['types'] as $index => $typeData) {
                IctServiceType::firstOrCreate(
                    [
                        'category_id' => $category->id,
                        'name' => $typeData['name'],
                    ],
                    [
                        'default_action' => $typeData['default_action'],
                        'requires_repair_report' => $typeData['requires_repair_report'],
                        'student_eligible' => $typeData['student_eligible'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
