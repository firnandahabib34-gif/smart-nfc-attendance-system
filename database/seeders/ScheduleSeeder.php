<?php

namespace Database\Seeders;

use App\Models\Schedule;
use Illuminate\Database\Seeder;

class ScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $schedules = [
            [
                'course_code' => 'IF314',
                'course_name' => 'Proyek Inovasi Agile',
                'type' => 'praktikum',
                'class_name' => 'Pagi IoT C',
                'day_of_week' => 1, // Senin
                'start_time' => '08:00',
                'end_time' => '10:30',
                'room' => 'GU 702',
                'device_id' => 'ESP32-NFC-01',
                'is_active' => true,
            ],
            [
                'course_code' => 'IF311',
                'course_name' => 'Sistem Tertanam & IoT',
                'type' => 'teori',
                'class_name' => 'Pagi IoT C',
                'day_of_week' => 2, // Selasa
                'start_time' => '08:00',
                'end_time' => '09:40',
                'room' => 'GU 601',
                'device_id' => 'ESP32-NFC-01',
                'is_active' => true,
            ],
            [
                'course_code' => 'IF312',
                'course_name' => 'Pemrograman Web Lanjut',
                'type' => 'praktikum',
                'class_name' => 'Pagi Web A',
                'day_of_week' => 3, // Rabu
                'start_time' => '10:00',
                'end_time' => '12:30',
                'room' => 'TA 10.4',
                'device_id' => 'ESP32-NFC-01',
                'is_active' => true,
            ],
            [
                'course_code' => 'IF315',
                'course_name' => 'Pemrograman Mobile',
                'type' => 'praktikum',
                'class_name' => 'Pagi Mobile B',
                'day_of_week' => 4, // Kamis
                'start_time' => '08:00',
                'end_time' => '10:30',
                'room' => 'GU 705',
                'device_id' => 'ESP32-NFC-01',
                'is_active' => true,
            ],
            [
                'course_code' => 'IF320',
                'course_name' => 'Kecerdasan Buatan',
                'type' => 'teori',
                'class_name' => 'Pagi AI D',
                'day_of_week' => 5, // Jumat
                'start_time' => '08:30',
                'end_time' => '10:10',
                'room' => 'GU 503',
                'device_id' => 'ESP32-NFC-01',
                'is_active' => true,
            ],
        ];

        foreach ($schedules as $schedule) {
            Schedule::updateOrCreate(
                [
                    'course_code' => $schedule['course_code'],
                    'class_name' => $schedule['class_name'],
                    'day_of_week' => $schedule['day_of_week'],
                    'start_time' => $schedule['start_time'],
                ],
                $schedule,
            );
        }
    }
}
