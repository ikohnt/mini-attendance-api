<?php

namespace Database\Seeders;

use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSite;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        Shift::updateOrCreate(
            ['name' => 'Shift Pagi'],
            [
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'late_tolerance_minutes' => 10,
            ]
        );

        WorkSite::updateOrCreate(
            ['name' => 'Kantor Pusat Jakarta'],
            [
                'lat' => -6.1753924,
                'lng' => 106.8271528,
                'radius_m' => 100,
            ]
        );

        $operators = [
            ['employee_code' => 'OP001', 'name' => 'Budi Santoso'],
            ['employee_code' => 'OP002', 'name' => 'Siti Rahma'],
            ['employee_code' => 'OP003', 'name' => 'Andi Wijaya'],
        ];

        foreach ($operators as $operator) {
            User::updateOrCreate(
                ['employee_code' => $operator['employee_code']],
                [
                    'name' => $operator['name'],
                    'password' => 'password',
                    'role' => 'operator',
                ]
            );
        }
    }
}
