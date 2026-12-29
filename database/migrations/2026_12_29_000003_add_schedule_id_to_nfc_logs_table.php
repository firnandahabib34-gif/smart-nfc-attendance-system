<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('nfc_logs', 'schedule_id')) {
            Schema::table('nfc_logs', function (Blueprint $table) {
                $table->foreignId('schedule_id')
                    ->nullable()
                    ->after('student_id')
                    ->constrained('schedules')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nfc_logs', 'schedule_id')) {
            Schema::table('nfc_logs', function (Blueprint $table) {
                $table->dropConstrainedForeignId('schedule_id');
            });
        }
    }
};
