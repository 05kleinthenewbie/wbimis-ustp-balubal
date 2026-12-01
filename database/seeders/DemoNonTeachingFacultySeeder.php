<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoNonTeachingFacultySeeder extends Seeder
{
    public function run(): void
    {
        $facultyRole = Role::firstOrCreate(['role_name' => 'faculty']);

        User::updateOrCreate(
            ['email' => 'nonteaching@ustp.edu.ph'],
            [
                'name' => 'Demo Non-Teaching Faculty',
                'password' => bcrypt('password123'),
                'role_id' => $facultyRole->id,
                'department' => 'Administrative Office',
                'employment_type' => 'non_teaching',
                'position' => 'Administrative Assistant',
                'status' => 'active',
                'approval_status' => 'approved',
                'email_verified_at' => now(),
                'is_approved' => true,
                'is_technician' => false,
            ],
        );
    }
}
