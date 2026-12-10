<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::query()->create(['key' => 'shipping_fee', 'value' => '120', 'type' => 'integer']);
    }

    public function test_percent_code_discounts_the_order(): void
    {
        $this->promo(['code' => 'welcome10', 'type' => Promotion::TYPE_PERCENT, 'value' => 10]);
        $product = $this->product(['price' => 500]);

        $order = $this->checkout($product, ['promo_code' => ' Welcome10 '])
            ->assertCreated()
            ->assertJsonPath('data.pricing.discount_amount', 50)
            ->assertJsonPath('data.pricing.total', 450)
            ->assertJsonPath('data.pricing.promotion.code', 'WELCOME10');

        $this->assertSame(450.0, (float) Order::query()->first()->payments()->first()->amount);
    }

    public function test_fixed_discount_never_exceeds_the_items(): void
    {
        $this->promo(['code' => 'BIG', 'type' => Promotion::TYPE_FIXED, 'value' => 1000]);

        $this->checkout($this->product(['price' => 300]), ['promo_code' => 'BIG'])
            ->assertCreated()
            ->assertJsonPath('data.pricing.discount_amount', 300)
            ->assertJsonPath('data.pricing.total', 0);
    }

    public function test_free_shipping_code_only_works_when_shipping(): void
    {
        $this->promo(['code' => 'SHIPFREE', 'type' => Promotion::TYPE_FREE_SHIPPING, 'value' => 0]);
        $product = $this->product(['price' => 300]);

        $this->checkout($product, ['promo_code' => 'SHIPFREE', 'delivery_method' => 'local_delivery'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('promo_code');

        $this->checkout($product, ['promo_code' => 'SHIPFREE', 'delivery_method' => 'shipping'])
            ->assertCreated()
            ->assertJsonPath('data.pricing.shipping_fee', 120)
            ->assertJsonPath('data.pricing.discount_amount', 120)
            ->assertJsonPath('data.pricing.total', 300);
    }

    public function test_automatic_promotion_applies_without_a_code(): void
    {
        $this->promo(['name' => 'Holiday Sale', 'code' => null, 'type' => Promotion::TYPE_PERCENT, 'value' => 20]);

        $this->checkout($this->product(['price' => 500]))
            ->assertCreated()
            ->assertJsonPath('data.pricing.discount_amount', 100)
            ->assertJsonPath('data.pricing.promotion.name', 'Holiday Sale')
            ->assertJsonPath('data.pricing.promotion.code', null);
    }

    public function test_the_better_of_automatic_and_code_is_used_not_both(): void
    {
        $this->promo(['name' => 'Holiday Sale', 'code' => null, 'type' => Promotion::TYPE_PERCENT, 'value' => 20]);
        $this->promo(['code' => 'SMALL', 'type' => Promotion::TYPE_FIXED, 'value' => 50]);

        $this->checkout($this->product(['price' => 500]), ['promo_code' => 'SMALL'])
            ->assertCreated()
            ->assertJsonPath('data.pricing.discount_amount', 100)
            ->assertJsonPath('data.pricing.promotion.name', 'Holiday Sale');
    }

    public function test_invalid_ended_inactive_and_future_codes_are_rejected(): void
    {
        $product = $this->product();
        $this->promo(['code' => 'ENDED', 'ends_at' => now()->subDay()]);
        $this->promo(['code' => 'OFF', 'is_active' => false]);
        $this->promo(['code' => 'SOON', 'starts_at' => now()->addDay()]);

        foreach (['NOPE', 'ENDED', 'OFF', 'SOON'] as $code) {
            $this->checkout($product, ['promo_code' => $code])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('promo_code');
        }

        $this->assertSame(0, Order::query()->count());
    }

    public function test_minimum_spend_and_category_rules(): void
    {
        $home = Category::query()->create(['name' => 'Home', 'slug' => 'home', 'is_active' => true]);
        $this->promo(['code' => 'MIN1000', 'min_subtotal' => 1000]);
        $this->promo(['code' => 'HOME20', 'value' => 20, 'category_id' => $home->id]);

        $beautyItem = $this->product(['price' => 500]);
        $homeItem = $this->product(['price' => 300, 'category_id' => $home->id]);

        $this->checkout($beautyItem, ['promo_code' => 'MIN1000'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.promo_code.0', 'Spend ₱1,000 or more to use MIN1000.');

        $this->checkout($beautyItem, ['promo_code' => 'HOME20'])->assertUnprocessable();

        // 20% of the home item only, not the beauty item.
        $this->checkout($beautyItem, [
            'promo_code' => 'HOME20',
            'items' => [
                ['product_id' => $beautyItem->id, 'quantity' => 1],
                ['product_id' => $homeItem->id, 'quantity' => 1],
            ],
        ])->assertCreated()->assertJsonPath('data.pricing.discount_amount', 60);
    }

    public function test_usage_limit_counts_live_orders_and_frees_cancelled_ones(): void
    {
        $this->promo(['code' => 'ONCE', 'usage_limit' => 1]);
        $product = $this->product(['stock_quantity' => 5]);

        $this->checkout($product, ['promo_code' => 'ONCE'])->assertCreated();
        $this->checkout($product, ['promo_code' => 'ONCE'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.promo_code.0', 'ONCE has been fully used.');

        Order::query()->first()->update(['status' => Order::STATUS_CANCELLED]);

        $this->checkout($product, ['promo_code' => 'ONCE'])->assertCreated();
    }

    public function test_per_customer_limit_stops_the_same_customer_reusing_a_code(): void
    {
        $this->promo(['code' => 'WELCOME', 'per_customer_limit' => 1]);
        $product = $this->product(['stock_quantity' => 5]);

        $this->checkout($product, ['promo_code' => 'WELCOME'])->assertCreated();

        // Same customer (email matched case-insensitively): refused.
        $this->checkout($product, ['promo_code' => 'WELCOME', 'customer_email' => 'NINA@example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.promo_code.0', "You've already used WELCOME. It can be used once per customer.");

        // A different customer can still use it.
        $this->checkout($product, ['promo_code' => 'WELCOME', 'customer_email' => 'other@example.com'])->assertCreated();

        // A cancelled order gives the use back.
        Order::query()->where('customer_email', 'nina@example.com')->update(['status' => Order::STATUS_CANCELLED]);
        $this->checkout($product, ['promo_code' => 'WELCOME'])->assertCreated();
    }

    public function test_per_customer_limit_allows_the_set_number_of_uses(): void
    {
        $this->promo(['code' => 'TWICE', 'per_customer_limit' => 2]);
        $product = $this->product(['stock_quantity' => 5]);

        $this->checkout($product, ['promo_code' => 'TWICE'])->assertCreated();
        $this->checkout($product, ['promo_code' => 'TWICE'])->assertCreated();
        $this->checkout($product, ['promo_code' => 'TWICE'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.promo_code.0', "You've already used TWICE the most times allowed (2 per customer).");
    }

    public function test_cart_quote_reports_a_code_the_customer_already_used(): void
    {
        $promotion = $this->promo(['code' => 'ONCEEACH', 'per_customer_limit' => 1]);
        $product = $this->product(['price' => 250]);
        $user = User::factory()->create();

        // An earlier order from this account, placed with a different email.
        $this->checkout($product, ['promo_code' => 'ONCEEACH', 'customer_email' => 'old@example.com'])->assertCreated();
        Order::query()->first()->update(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/checkout/quote', [
            'promo_code' => 'onceeach',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 0)
            ->assertJsonPath('data.promo_error', "You've already used ONCEEACH. It can be used once per customer.");

        $this->actingAs(User::factory()->create())->postJson('/checkout/quote', [
            'promo_code' => 'onceeach',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('data.promo_error', null);

        $this->assertSame(1, $promotion->usesCountFor($user->id, null));
    }

    public function test_cart_quote_previews_discount_and_reports_code_problems(): void
    {
        $this->promo(['code' => 'TEN', 'type' => Promotion::TYPE_FIXED, 'value' => 10, 'description' => 'Thanks neighbor!']);
        $product = $this->product(['price' => 250]);
        $user = User::factory()->create();

        $this->postJson('/checkout/quote', ['items' => []])->assertUnauthorized();

        $this->actingAs($user)->postJson('/checkout/quote', [
            'delivery_method' => 'shipping',
            'promo_code' => 'ten',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertOk()
            ->assertJsonPath('data.subtotal', 500)
            ->assertJsonPath('data.shipping_fee', 120)
            ->assertJsonPath('data.discount_amount', 10)
            ->assertJsonPath('data.total', 610)
            ->assertJsonPath('data.promotion.label', '₱10 off')
            ->assertJsonPath('data.promotion.description', 'Thanks neighbor!')
            ->assertJsonPath('data.promo_error', null);

        $this->actingAs($user)->postJson('/checkout/quote', [
            'promo_code' => 'WRONG',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 0)
            ->assertJsonPath('data.promo_error', "The code WRONG isn't valid or has ended.");
    }

    public function test_admin_sees_promotions_list(): void
    {
        $this->promo(['code' => 'LISTED']);

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->get('/admin/promotion')
            ->assertOk();
    }

    public function test_admin_sees_promotion_form(): void
    {
        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->get('/admin/promotion/create')
            ->assertOk()
            ->assertSee('Promo code')
            ->assertSee('Uses per customer')
            ->assertSee('Leave empty to apply it automatically', false);
    }

    public function test_admin_can_manage_promotions(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, backpack_guard_name())->post('/admin/promotion', [
            'name' => 'Welcome',
            'code' => ' welcome-5 ',
            'type' => Promotion::TYPE_PERCENT,
            'value' => 5,
            'per_customer_limit' => 1,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('promotions', ['code' => 'WELCOME-5', 'name' => 'Welcome', 'per_customer_limit' => 1]);

        $this->actingAs($admin, backpack_guard_name())->post('/admin/promotion', [
            'name' => 'Too much',
            'code' => 'bad code',
            'type' => Promotion::TYPE_PERCENT,
            'value' => 150,
        ])->assertSessionHasErrors(['code', 'value']);

        $this->actingAs(User::factory()->create(), backpack_guard_name())
            ->get('/admin/promotion')
            ->assertRedirect(backpack_url('login'));
    }

    private function promo(array $overrides = []): Promotion
    {
        return Promotion::query()->create(array_merge([
            'name' => 'Promo',
            'code' => 'CODE'.uniqid(),
            'type' => Promotion::TYPE_PERCENT,
            'value' => 10,
            'is_active' => true,
        ], $overrides));
    }

    private function product(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'beauty'], ['name' => 'Beauty', 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sample serum',
            'slug' => 'sample-'.uniqid(),
            'price' => 300,
            'stock_quantity' => 3,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $category->id,
        ], $overrides));
    }

    private function checkout(Product $product, array $overrides = [])
    {
        return $this->postJson('/api/orders', array_merge([
            'customer_name' => 'Neighbor Nina',
            'customer_email' => 'nina@example.com',
            'customer_phone' => '09170000000',
            'shipping_address' => 'Blk 2 Lot 4',
            'delivery_method' => 'local_delivery',
            'payment_method' => 'gcash',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $overrides));
    }
}
