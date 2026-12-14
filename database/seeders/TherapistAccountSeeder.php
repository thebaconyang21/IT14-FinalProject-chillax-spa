<?php

namespace Database\Seeders;

use App\Models\Therapist;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TherapistAccountSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Create an optional therapist login using environment-backed credentials.
     */
    public function run(): void
    {
        $account = config('seeding.therapist_account');
        if (! is_array($account)) {
            throw new RuntimeException('Therapist account configuration is missing.');
        }

        $password = $account['password'] ?? null;
        if (! is_string($password) || trim($password) === '') {
            $this->command?->warn('Therapist account seeding skipped. Set THERAPIST_USER_PASSWORD in .env to enable it.');

            return;
        }

        foreach (['profile_name', 'name', 'username', 'email'] as $field) {
            if (! is_string($account[$field] ?? null) || trim($account[$field]) === '') {
                throw new RuntimeException("Set the therapist account {$field} in the environment.");
            }

            $account[$field] = trim($account[$field]);
        }
        $account['password'] = trim($password);

        if (filter_var($account['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('The therapist account email is invalid.');
        }

        if (mb_strlen($account['password']) < 12) {
            throw new RuntimeException('The therapist account password must contain at least 12 characters.');
        }

        DB::transaction(function () use ($account): void {
            $therapist = Therapist::query()
                ->where('therapist_name', $account['profile_name'])
                ->lockForUpdate()
                ->first();

            if (! $therapist) {
                $therapist = Therapist::query()->create([
                    'therapist_name' => $account['profile_name'],
                    'availability_status' => 'available',
                    'is_active' => true,
                ]);
            }

            if (! $therapist->is_active) {
                throw new RuntimeException('The therapist profile linked to the account must be active.');
            }

            $user = User::query()
                ->where('email', $account['email'])
                ->lockForUpdate()
                ->first();

            if ($user !== null && $user->role !== 'therapist') {
                throw new RuntimeException('The therapist account email is already used by a non-therapist user.');
            }

            $usernameQuery = User::query()->where('username', $account['username']);
            if ($user !== null) {
                $usernameQuery->where('id', '!=', $user->getKey());
            }

            if ($usernameQuery->exists()) {
                throw new RuntimeException('The therapist account username is already in use.');
            }

            if ($therapist->user_id !== null
                && ($user === null || (int) $therapist->user_id !== (int) $user->getKey())) {
                throw new RuntimeException('The therapist profile is already linked to another user account.');
            }

            if ($user !== null && Therapist::query()
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $therapist->getKey())
                ->exists()) {
                throw new RuntimeException('The therapist login is already linked to another therapist profile.');
            }

            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'username' => $account['username'],
                    'password' => $account['password'],
                    'role' => 'therapist',
                    'is_active' => true,
                ],
            );

            $therapist->user()->associate($user);
            $therapist->save();
        });
    }
}
