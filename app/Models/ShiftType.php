<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftType extends Model
{
    protected $fillable = [
        'code',
        'label',
        'start_time',
        'end_time',
        'therapist_limit',
    ];

    protected function casts(): array
    {
        return [
            'therapist_limit' => 'integer',
        ];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(TherapistSchedule::class, 'shift_type', 'code');
    }

    public function scheduleRequests(): HasMany
    {
        return $this->hasMany(TherapistScheduleRequest::class, 'requested_shift', 'code');
    }
}
