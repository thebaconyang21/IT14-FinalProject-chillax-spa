<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Therapist;
use Illuminate\Support\Facades\DB;

class EndAppointmentEarlyAction
{
    public function handle(
        Appointment $appointment,
        ?string $reason,
        bool $waiveCharge,
        ?int $expectedTherapistId = null,
    ): ?string {
        return DB::transaction(function () use ($appointment, $reason, $waiveCharge, $expectedTherapistId): ?string {
            $lockedAppointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->getKey());

            if ($expectedTherapistId !== null) {
                abort_unless((int) $lockedAppointment->therapist_id === $expectedTherapistId, 403);
            }

            if (! in_array($lockedAppointment->appointment_status, ['arrived', 'in_service'], true)
                || $lockedAppointment->transaction()->exists()) {
                return null;
            }

            $therapist = Therapist::query()
                ->whereKey($lockedAppointment->therapist_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAppointment->update([
                'actual_ended_at' => now(),
                'early_end_reason' => $reason,
                'appointment_status' => $waiveCharge ? 'cancelled' : 'service_finished',
            ]);
            $therapist->update(['availability_status' => 'available']);

            return $lockedAppointment->appointment_date;
        });
    }
}
