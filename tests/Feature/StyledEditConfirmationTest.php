<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StyledEditConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_edit_forms_use_the_shared_styled_confirmation_modal(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Customer::create(['customer_name' => 'Confirmation Test Customer']);

        $pages = [
            route('customers') => 'id="customer-form"',
            route('services') => 'id="service-form"',
            route('therapists') => 'id="therapist-form"',
            route('users') => 'id="user-form"',
        ];

        foreach ($pages as $url => $formId) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk()
                ->assertSee('id="edit-confirmation-modal"', false)
                ->assertSee($formId, false)
                ->assertSee('data-confirm-edit-save', false)
                ->assertSee('Confirm Edit');
        }

        $this->actingAs($admin)
            ->get(route('customers'))
            ->assertOk()
            ->assertSee('data-confirm-delete', false)
            ->assertSee('id="edit-confirmation-modal"', false)
            ->assertSee('Keep Editing')
            ->assertSee('Confirm Edit');
    }
}
