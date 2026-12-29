<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_settings')) {
            Schema::create('app_settings', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('value');
                $table->timestamps();
            });
        }

        $campusName = Schema::hasColumn('users', 'campus_name')
            ? (DB::table('users')->whereNotNull('campus_name')->value('campus_name') ?: 'Politeknik Negeri Batam')
            : 'Politeknik Negeri Batam';

        $defaults = [
            'campus_name' => $campusName,
            'schedule_open_early_minutes' => '20',
            'schedule_late_minutes' => '15',
            'schedule_checkout_early_minutes' => '20',
            'schedule_checkout_grace_minutes' => '30',
            'schedule_cooldown_seconds' => '60',
        ];

        $now = now();
        foreach ($defaults as $key => $value) {
            DB::table('app_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
    }
};
