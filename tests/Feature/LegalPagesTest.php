<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_policy_is_public(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Privacy Policy')
            ->assertSee('Data Privacy Act')
            ->assertSee('National Privacy Commission');
    }

    public function test_terms_are_public_and_use_store_settings(): void
    {
        $this->setting('payment_window_minutes', '45');
        $this->setting('return_window_days', '5');

        $this->get('/terms')
            ->assertOk()
            ->assertSee('Terms &amp; Conditions', false)
            ->assertSee('45 minutes')
            ->assertSee('5 days')
            ->assertSee('id="returns"', false);
    }

    public function test_business_details_show_when_set(): void
    {
        $this->setting('business_name', 'Juan Dela Cruz Trading');
        $this->setting('business_address', 'Blk 1 Lot 2, Sample Subdivision, Cavite');
        $this->setting('store_email', 'hello@example.test');

        $this->get('/terms')
            ->assertSee('Juan Dela Cruz Trading')
            ->assertSee('operating as '.config('store.name'))
            ->assertSee('Blk 1 Lot 2, Sample Subdivision, Cavite');

        // Footer on every storefront page.
        $this->get('/')
            ->assertSee('Juan Dela Cruz Trading')
            ->assertSee('hello@example.test')
            ->assertSee(route('storefront.privacy'), false)
            ->assertSee(route('storefront.terms'), false);
    }

    public function test_address_is_left_out_until_it_is_set(): void
    {
        $this->get('/privacy')->assertOk()->assertDontSee('Address:');
    }

    public function test_sign_up_and_checkout_link_to_the_policies(): void
    {
        $this->get('/register')
            ->assertSee('By creating an account, you agree to our')
            ->assertSee(route('storefront.terms'), false);

        $this->actingAs(\App\Models\User::factory()->create())
            ->get('/cart')
            ->assertSee('By placing your order, you agree to our')
            ->assertSee(route('storefront.privacy'), false);
    }

    private function setting(string $key, string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'type' => 'string']);
        Store::flush();
    }
}
