<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('attendances', 'schedule_id')) {
                $table->foreignId('schedule_id')
                    ->nullable()
                    ->after('student_id')
                    ->constrained('schedules')
                    ->cascadeOnDelete();
            }

            if (! Schema::hasColumn('attendances', 'room')) {
                $table->string('room', 50)->nullable()->after('source');
            }

            if (! Schema::hasColumn('attendances', 'device_id')) {
                $table->string('device_id', 100)->nullable()->after('room');
            }
        });

        // Buat unique index baru terlebih dahulu agar MySQL tidak menolak drop unique lama
        // yang kolom paling kirinya (student_id) dipakai oleh foreign key.
        $existingIndexes = collect(Schema::getIndexes('attendances'))->pluck('name');

        if (! $existingIndexes->contains('attendances_student_schedule_date_unique')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->unique(
                    ['student_id', 'schedule_id', 'attendance_date'],
                    'attendances_student_schedule_date_unique',
                );
            });
        }

        if ($existingIndexes->contains('attendances_student_id_attendance_date_unique')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropUnique('attendances_student_id_attendance_date_unique');
            });
        }

        // Normalisasi nilai status lama ke Bahasa Indonesia bila ada data sebelumnya.
        foreach ([
            'present' => 'hadir',
            'late' => 'terlambat',
            'absent' => 'alpha',
            'excused' => 'izin',
        ] as $old => $new) {
            DB::table('attendances')->where('status', $old)->update(['status' => $new]);
        }

        DB::table('attendances')->where('source', 'fingerprint')->update(['source' => 'nfc']);
    }

    public function down(): void
    {
        $existingIndexes = collect(Schema::getIndexes('attendances'))->pluck('name');

        if (! $existingIndexes->contains('attendances_student_id_attendance_date_unique')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->unique(['student_id', 'attendance_date'], 'attendances_student_id_attendance_date_unique');
            });
        }

        if ($existingIndexes->contains('attendances_student_schedule_date_unique')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->dropUnique('attendances_student_schedule_date_unique');
            });
        }

        Schema::table('attendances', function (Blueprint $table) {
            if (Schema::hasColumn('attendances', 'schedule_id')) {
                $table->dropConstrainedForeignId('schedule_id');
            }
            foreach (['room', 'device_id'] as $column) {
                if (Schema::hasColumn('attendances', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
