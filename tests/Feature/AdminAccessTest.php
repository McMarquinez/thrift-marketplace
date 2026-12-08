<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_admin_login(): void
    {
        $this->get('/admin/product')->assertRedirect(backpack_url('login'));
    }

    public function test_storefront_customer_cannot_open_admin_panel(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer, backpack_guard_name())
            ->get('/admin/product')
            ->assertRedirect(backpack_url('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest(backpack_guard_name());
    }

    public function test_customer_json_request_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create(), backpack_guard_name())
            ->getJson('/admin/product')
            ->assertForbidden();
    }

    public function test_admin_can_open_admin_panel(): void
    {
        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->get('/admin/product')
            ->assertOk();
    }

    public function test_admin_dashboard_shows_store_overview(): void
    {
        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Awaiting GCash payment')
            ->assertSee('Recent orders')
            ->assertSee('Running low')
            ->assertDontSee('Getting Started');
    }

    public function test_storefront_registration_cannot_grant_admin(): void
    {
        $this->post('/register', [
            'name' => 'Sneaky Neighbor',
            'email' => 'sneaky@example.com',
            'password' => 'secret-password-123',
            'password_confirmation' => 'secret-password-123',
            'is_admin' => 1,
        ]);

        $user = User::query()->where('email', 'sneaky@example.com')->first();

        $this->assertNotNull($user, 'Registration should still succeed.');
        $this->assertFalse($user->isAdmin());
    }

    public function test_admin_grant_and_revoke_commands(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);

        $this->artisan('admin:grant', ['email' => 'owner@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()->isAdmin());

        $this->artisan('admin:grant', ['email' => 'owner@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->isAdmin());

        $this->artisan('admin:grant', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
