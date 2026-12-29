<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('schedules')) {
            return;
        }

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->string('course_code', 20);
            $table->string('course_name', 100);
            $table->enum('type', ['teori', 'praktikum'])->default('teori');
            $table->string('class_name', 50);
            $table->unsignedTinyInteger('day_of_week'); // 1=Senin .. 7=Minggu (ISO-8601)
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room', 50)->nullable();
            $table->string('device_id', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['day_of_week', 'class_name', 'is_active'], 'schedules_day_class_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
