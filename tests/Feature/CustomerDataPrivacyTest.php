<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * One customer must never see, change or act on another customer's data.
 */
class CustomerDataPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_order_endpoints_are_gone(): void
    {
        $product = $this->product();

        $this->postJson('/api/orders', $this->payload($product, 'anyone@example.com'))->assertNotFound();
        $this->getJson('/api/orders/FND-20260101-ABCDEF12?email=anyone@example.com')->assertNotFound();
        $this->postJson('/checkout', $this->payload($product, 'anyone@example.com'))->assertUnauthorized();

        $this->assertSame(0, Order::query()->count());
    }

    public function test_checkout_uses_the_account_email_and_leaves_other_customers_records_alone(): void
    {
        $victim = User::factory()->create(['email' => 'victim@example.com']);
        Customer::query()->create([
            'name' => 'Victim', 'email' => 'victim@example.com',
            'phone' => '09171111111', 'address_line_1' => 'Victim street',
        ]);
        $attacker = User::factory()->create(['email' => 'attacker@example.com']);

        $response = $this->actingAs($attacker)->postJson('/checkout', [
            ...$this->payload($this->product(), 'victim@example.com'),
            'customer_name' => 'Attacker',
            'customer_phone' => '09999999999',
            'shipping_address' => 'Attacker street',
        ])->assertCreated();

        $this->assertSame('attacker@example.com', $response->json('data.customer.email'));
        $this->assertDatabaseHas('orders', ['user_id' => $attacker->id, 'customer_email' => 'attacker@example.com']);
        $this->assertDatabaseMissing('orders', ['customer_email' => 'victim@example.com']);
        $this->assertDatabaseHas('customers', [
            'email' => 'victim@example.com', 'name' => 'Victim',
            'phone' => '09171111111', 'address_line_1' => 'Victim street',
        ]);
        $this->assertNotNull($victim->fresh());
    }

    public function test_tracking_does_not_return_contact_details(): void
    {
        $order = $this->orderFor(User::factory()->create(['email' => 'nina@example.com']));

        $response = $this->postJson('/api/orders/track', ['order_number' => $order->order_number, 'email' => 'nina@example.com'])
            ->assertOk()
            ->assertJsonPath('data.order_number', $order->order_number);

        $this->assertArrayNotHasKey('customer', $response->json('data'));
        $this->assertArrayNotHasKey('shipping_address', $response->json('data'));
        $response->assertDontSee('09170000000')->assertDontSee('Blk 2 Lot 4');
    }

    public function test_order_tracking_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/orders/track', ['order_number' => "FND-GUESS-{$i}", 'email' => 'nina@example.com'])->assertNotFound();
        }

        $this->postJson('/api/orders/track', ['order_number' => 'FND-GUESS-X', 'email' => 'nina@example.com'])->assertTooManyRequests();
    }

    public function test_customers_cannot_view_cancel_or_pay_for_someone_elses_order(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = $this->orderFor($owner);

        $this->actingAs($other)->get('/order-confirmation?order_number='.$order->order_number)
            ->assertOk()
            ->assertDontSee($order->order_number)
            ->assertDontSee('Blk 2 Lot 4');
        $this->actingAs($other)->get('/account/orders')->assertOk()->assertDontSee($order->order_number);
        $this->actingAs($other)->get('/account')->assertOk()->assertDontSee($order->order_number);

        $this->actingAs($other)
            ->post("/account/orders/{$order->order_number}/cancel", ['reason' => 'changed_mind'])
            ->assertNotFound();
        $this->actingAs($other)
            ->post("/orders/{$order->order_number}/payment-proof", [
                'amount' => 300,
                'paid_on' => now()->toDateString(),
                'proof' => UploadedFile::fake()->image('proof.png'),
            ])
            ->assertNotFound();

        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        $this->assertNull($order->payments()->latest('id')->first()->proof_path);
    }

    public function test_customers_cannot_open_payment_proofs_or_the_admin(): void
    {
        $order = $this->orderFor(User::factory()->create());
        $payment = $order->payments()->latest('id')->first();

        $this->actingAs(User::factory()->create())
            ->get("/admin/payment/{$payment->id}/proof")
            ->assertRedirect(backpack_url('login'));
        $this->actingAs(User::factory()->create())
            ->get('/admin/customer')
            ->assertRedirect(backpack_url('login'));
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'nina@example.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => 'nina@example.com', 'password' => "guess-{$i}"])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => 'nina@example.com', 'password' => 'guess-x'])->assertTooManyRequests();
    }

    public function test_password_reset_does_not_reveal_who_has_an_account(): void
    {
        User::factory()->create(['email' => 'nina@example.com']);

        $known = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nina@example.com']);
        $unknown = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.com']);

        $known->assertSessionHasNoErrors();
        $unknown->assertSessionHasNoErrors();
        $this->assertNotEmpty($known->getSession()->get('status'));
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
    }

    private function orderFor(User $user): Order
    {
        $number = $this->actingAs($user)
            ->postJson('/checkout', $this->payload($this->product(), $user->email))
            ->assertCreated()
            ->json('data.order_number');

        $this->app['auth']->forgetGuards();

        return Order::query()->where('order_number', $number)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function payload(Product $product, string $email): array
    {
        return [
            'customer_name' => 'Neighbor Nina',
            'customer_email' => $email,
            'customer_phone' => '09170000000',
            'shipping_address' => 'Blk 2 Lot 4',
            'delivery_method' => 'local_delivery',
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];
    }

    private function product(): Product
    {
        $category = Category::query()->create(['name' => 'Skincare', 'slug' => 'skincare-'.uniqid(), 'is_active' => true]);

        return Product::query()->create([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sample serum',
            'slug' => 'sample-'.uniqid(),
            'price' => 300,
            'stock_quantity' => 3,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $category->id,
        ]);
    }
}
