<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /**
     * Place an order the way the shop does: signed in, through POST /checkout.
     * Signs in as the account with the payload's customer_email, creating it
     * if needed.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function checkoutAsCustomer(array $payload): TestResponse
    {
        $email = (string) ($payload['customer_email'] ?? 'shopper@example.com');

        $user = User::query()->where('email', $email)->first()
            ?? User::factory()->create([
                'email' => $email,
                'name' => (string) ($payload['customer_name'] ?? 'Shopper'),
            ]);

        return $this->actingAs($user)->postJson('/checkout', $payload);
    }
}
