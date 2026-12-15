<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Therapist extends Model
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'therapist_name',
        'contact_number',
        'availability_status',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(TherapistSchedule::class)->with('availability');
    }

    public function scheduleRequests(): HasMany
    {
        return $this->hasMany(TherapistScheduleRequest::class);
    }

    public function recurringAvailabilities(): HasMany
    {
        return $this->hasMany(TherapistRecurringAvailability::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function transactionDetails(): HasMany
    {
        return $this->hasMany(TransactionDetail::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }
}
