<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistScheduleRequest extends Model
{
    protected $fillable = [
        'therapist_id',
        'user_id',
        'requested_date',
        'request_type',
        'requested_shift',
        'requested_start_time',
        'requested_end_time',
        'reason',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function requestedShiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class, 'requested_shift', 'code');
    }
}
