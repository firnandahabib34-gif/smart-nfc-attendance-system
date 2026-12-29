<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const STATUS_LABELS = [
        'hadir' => 'Hadir',
        'terlambat' => 'Terlambat',
        'alpha' => 'Alpha',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        // Fallback label jika masih ada baris lama
        'present' => 'Hadir',
        'late' => 'Terlambat',
        'absent' => 'Alpha',
        'excused' => 'Izin',
    ];

    public const SOURCE_LABELS = [
        'nfc' => 'NFC',
        'manual' => 'Manual',
        'generated' => 'Otomatis',
    ];

    protected $fillable = [
        'student_id',
        'schedule_id',
        'attendance_date',
        'status',
        'check_in',
        'check_out',
        'source',
        'room',
        'device_id',
    ];

    protected function casts(): array
    {
        return [];
    }

    protected function attendanceDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? CarbonImmutable::parse($value) : null,
            set: fn (?string $value) => $value ? CarbonImmutable::parse($value)->toDateString() : null,
        );
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'hadir', 'present' => 'badge-present',
            'terlambat', 'late' => 'badge-late',
            'alpha', 'absent' => 'badge-absent',
            'izin', 'sakit', 'excused' => 'badge-excused',
            default => 'badge-inactive',
        };
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCE_LABELS[$this->source] ?? ucfirst((string) $this->source);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }
}
