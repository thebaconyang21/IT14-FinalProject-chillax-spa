<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class InitialAccountsSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Create the initial admin and cashier accounts from environment-backed configuration.
     */
    public function run(): void
    {
        foreach (['admin', 'cashier'] as $role) {
            $account = config("seeding.initial_accounts.{$role}");
            if (! is_array($account)) {
                throw new RuntimeException("Initial account configuration is missing for the {$role} role.");
            }

            foreach (['name', 'username', 'email', 'password'] as $field) {
                if (! is_string($account[$field] ?? null) || trim($account[$field]) === '') {
                    throw new RuntimeException("Set the initial {$role} account {$field} in the environment.");
                }

                $account[$field] = trim($account[$field]);
            }

            if (filter_var($account['email'], FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException("The initial {$role} account email is invalid.");
            }

            if (mb_strlen($account['password']) < 12) {
                throw new RuntimeException("The initial {$role} account password must contain at least 12 characters.");
            }

            User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'username' => $account['username'],
                    'password' => $account['password'],
                    'role' => $role,
                    'is_active' => true,
                ],
            );
        }
    }
}
