<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class TherapistSchedule extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'therapist_id',
        'schedule_date',
        'shift_type',
        'start_time',
        'end_time',
    ];

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    public function shiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class, 'shift_type', 'code');
    }

    public function availability(): HasOne
    {
        return $this->hasOne(TherapistAvailability::class, 'therapist_schedule_id');
    }
}
