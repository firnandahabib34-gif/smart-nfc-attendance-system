<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@smartnfc.com'],
            [
                'name' => 'Admin Smart NFC',
                'password' => Hash::make('admin12345'),
                'campus_name' => 'Politeknik Negeri Batam',
                'attendance_start' => '07:30',
                'attendance_end' => '16:00',
            ],
        );
    }
}
