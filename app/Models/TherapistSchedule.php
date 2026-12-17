<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class TherapistSchedule extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (TherapistSchedule $schedule): void {
            if (Schema::hasColumn('therapist_schedules', 'published_at')
                && ! array_key_exists('published_at', $schedule->getAttributes())) {
                $schedule->published_at = now();
            }
        });
    }

    protected $fillable = [
        'therapist_id',
        'schedule_date',
        'shift_type',
        'start_time',
        'end_time',
        'published_at',
    ];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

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
