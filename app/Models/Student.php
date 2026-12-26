<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_number',
        'name',
        'department',
        'email',
        'program',
        'class_name',
        'phone',
        'nfc_uid',
        'nfc_registered_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'nfc_registered_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Normalisasi UID kartu NFC/RFID MFRC522 ke format HEX huruf besar tanpa pemisah.
     * Contoh: "a1:b2:c3:d4" atau "a1 b2 c3 d4" -> "A1B2C3D4".
     */
    public static function normalizeNfcUid(string $uid): string
    {
        return strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', trim($uid)));
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function nfcLogs(): HasMany
    {
        return $this->hasMany(NfcLog::class);
    }
}
