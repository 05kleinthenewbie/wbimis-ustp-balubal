<?php

namespace Database\Seeders;

use App\Models\Campus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoNonTeachingFacultySeeder extends Seeder
{
    public function run(): void
    {
        $facultyRole = Role::firstOrCreate(['role_name' => 'faculty']);
        $campusId = Campus::defaultId();

        // Standard non-teaching personnel demo account (requestor & facility booking).
        User::updateOrCreate(
            ['email' => 'nonteaching@ustp.edu.ph'],
            [
                'name' => 'Demo Non-Teaching Personnel',
                'password' => bcrypt('password123'),
                'role_id' => $facultyRole->id,
                'campus_id' => $campusId,
                'department' => 'Administrative Office',
                'employment_type' => 'non_teaching',
                'position' => 'Administrative Assistant',
                'status' => 'active',
                'approval_status' => 'approved',
                'email_verified_at' => now(),
                'is_approved' => true,
                'is_technician' => false,
                'is_designated_technician' => false,
            ],
        );

        // Designated non-teaching ICT technical staff demo account (Technical Services & Reports).
        User::updateOrCreate(
            ['email' => 'ict.technician@ustp.edu.ph'],
            [
                'name' => 'Demo ICT Technical Staff',
                'password' => bcrypt('password123'),
                'role_id' => $facultyRole->id,
                'campus_id' => $campusId,
                'department' => 'ICT Office',
                'employment_type' => 'non_teaching',
                'position' => 'ICT Technical Staff',
                'expertise' => 'Hardware, Network & System Support',
                'status' => 'active',
                'approval_status' => 'approved',
                'email_verified_at' => now(),
                'is_approved' => true,
                'is_technician' => false,
                'is_designated_technician' => true,
            ],
        );
    }
}
