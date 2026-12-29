<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NfcLog extends Model
{
    protected $fillable = [
        'student_id',
        'schedule_id',
        'nfc_uid',
        'event_type',
        'result',
        'device_id',
        'message',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }
}
