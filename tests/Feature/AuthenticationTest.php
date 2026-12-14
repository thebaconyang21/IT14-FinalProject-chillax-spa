<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_log_in_with_username_and_password(): void
    {
        $user = User::factory()->create([
            'username' => 'admin',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
        ]);

        $response = $this->post('/login', [
            'username' => 'admin',
            'password' => 'admin123',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_therapist_login_redirects_to_the_therapist_portal(): void
    {
        $therapist = Therapist::create(['therapist_name' => 'Portal Therapist']);
        $user = User::factory()->create([
            'username' => 'portal.therapist',
            'password' => Hash::make('therapist123'),
            'role' => 'therapist',
        ]);
        $therapist->user()->associate($user);
        $therapist->save();

        $response = $this->post('/login', [
            'username' => 'portal.therapist',
            'password' => 'therapist123',
        ]);

        $response->assertRedirect(route('therapist.portal'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_login_returns_error_and_preserves_username(): void
    {
        $response = $this->from('/login')->post('/login', [
            'username' => 'cashier',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors([
                'username' => 'Invalid username or password.',
            ])
            ->assertSessionHasInput('username', 'cashier');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        User::factory()->create([
            'username' => 'inactive.cashier',
            'password' => 'correct-password',
            'is_active' => false,
        ]);

        $response = $this->from('/login')->post('/login', [
            'username' => 'inactive.cashier',
            'password' => 'correct-password',
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors([
                'username' => 'Invalid username or password.',
            ]);

        $this->assertGuest();
    }

    public function test_inactive_logged_in_user_is_logged_out_by_role_middleware(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'is_active' => false,
        ]);

        $this->actingAs($user)->get('/users')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_cashier_is_forbidden_from_admin_only_page(): void
    {
        $cashier = User::factory()->create([
            'role' => 'cashier',
        ]);

        $response = $this->actingAs($cashier)->get('/reports');

        $response->assertForbidden();
        $response->assertSee('Access Denied');
    }

    public function test_cashier_is_forbidden_from_admin_management_routes(): void
    {
        $cashier = User::factory()->create([
            'role' => 'cashier',
        ]);
        $service = Service::create(['service_name' => 'Admin Service', 'duration' => 60, 'regular_price' => 350]);
        $addon = Addon::create(['addon_name' => 'Admin Add-on', 'price' => 100]);
        $therapist = Therapist::create(['therapist_name' => 'Admin Therapist']);
        $user = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($cashier)->get('/users')->assertForbidden();
        $this->get('/services')->assertForbidden();
        $this->get('/therapists')->assertForbidden();
        $this->get('/reports/export')->assertForbidden();
        $this->post(route('services.store'))->assertForbidden();
        $this->put(route('services.update', $service))->assertForbidden();
        $this->post('/addons')->assertForbidden();
        $this->post(route('therapists.store'))->assertForbidden();
        $this->put(route('therapists.update', $therapist))->assertForbidden();
        $this->post(route('users.store'))->assertForbidden();
        $this->put(route('users.update', $user))->assertForbidden();
        $this->post('/therapist-schedules')->assertForbidden();
        $this->patch(route('services.toggle', $service))->assertForbidden();
        $this->patch(route('addons.toggle', $addon))->assertForbidden();
        $this->patch(route('therapists.toggle', $therapist))->assertForbidden();
        $this->delete(route('users.destroy', $user))->assertForbidden();
        $this->delete(route('services.destroy', $service))->assertForbidden();
        $this->delete(route('addons.destroy', $addon))->assertForbidden();
        $this->delete(route('therapists.destroy', $therapist))->assertForbidden();
        $this->post('/reports/export')->assertMethodNotAllowed();
        $this->put('/reports/export')->assertMethodNotAllowed();
        $this->delete('/reports/export')->assertMethodNotAllowed();
        $this->delete('/transactions/1')->assertMethodNotAllowed();
        $this->post('/transactions/1/void')->assertNotFound();

        $this->assertDatabaseCount('services', 1);
        $this->assertDatabaseCount('therapists', 1);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }
}
