<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\AdminDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 15:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_paid_orders_count_as_sales(): void
    {
        $product = $this->product(['price' => 500]);

        $this->order($product, Order::STATUS_COMPLETED, now()->subDays(2), total: 500);
        $this->order($product, Order::STATUS_PAID, now()->subDay(), total: 300);
        $this->order($product, Order::STATUS_PENDING_PAYMENT, now(), total: 900);
        $this->order($product, Order::STATUS_EXPIRED, now()->subDays(3), total: 900);
        $this->order($product, Order::STATUS_CANCELLED, now()->subDays(3), total: 900);
        $this->order($product, Order::STATUS_COMPLETED, now()->subDays(3), total: 900, paymentStatus: 'refunded');

        $d = AdminDashboard::data('7d');

        $this->assertEqualsWithDelta(800, $d['current']['sales'], 0.001);
        $this->assertSame(2, $d['current']['orders']);
        $this->assertEqualsWithDelta(400, $d['current']['aov'], 0.001);
    }

    public function test_sales_are_compared_with_the_previous_period(): void
    {
        $product = $this->product();

        $this->order($product, Order::STATUS_COMPLETED, now()->subDays(3), total: 600);
        $this->order($product, Order::STATUS_COMPLETED, now()->subDays(10), total: 400);
        $this->order($product, Order::STATUS_COMPLETED, now()->subDays(40), total: 9999); // outside both windows

        $d = AdminDashboard::data('7d');

        $this->assertEqualsWithDelta(400, $d['previous']['sales'], 0.001);
        $this->assertEqualsWithDelta(0.5, $d['deltas']['sales'], 0.0001);
    }

    public function test_today_compares_with_the_same_hours_yesterday(): void
    {
        $product = $this->product();

        $this->order($product, Order::STATUS_PAID, now()->subHours(2), total: 200);
        $this->order($product, Order::STATUS_PAID, now()->subDay()->subHour(), total: 100);
        $this->order($product, Order::STATUS_PAID, now()->subDay()->addHours(3), total: 700); // later yesterday

        $d = AdminDashboard::data('today');

        $this->assertEqualsWithDelta(200, $d['current']['sales'], 0.001);
        $this->assertEqualsWithDelta(100, $d['previous']['sales'], 0.001);
        $this->assertCount(7, $d['chart']['days'], 'today still shows a week of bars');
    }

    public function test_profit_uses_product_cost_and_skips_items_without_one(): void
    {
        $costed = $this->product(['price' => 500, 'cost_price' => 200]);
        $uncosted = $this->product(['price' => 300]);

        $this->order($costed, Order::STATUS_COMPLETED, now()->subDay(), total: 500, qty: 1);
        $this->order($uncosted, Order::STATUS_COMPLETED, now()->subDay(), total: 300, qty: 1);

        $d = AdminDashboard::data('7d');

        $this->assertEqualsWithDelta(300, $d['current']['profit'], 0.001);
        $this->assertSame(1, $d['current']['itemsWithoutCost']);
    }

    public function test_profit_is_unknown_when_no_product_has_a_cost(): void
    {
        $this->order($this->product(), Order::STATUS_COMPLETED, now()->subDay(), total: 300);

        $this->assertNull(AdminDashboard::data('7d')['current']['profit']);
    }

    public function test_payment_rate_ignores_orders_still_waiting(): void
    {
        $product = $this->product();

        $this->order($product, Order::STATUS_PAID, now()->subDay());
        $this->order($product, Order::STATUS_COMPLETED, now()->subDay());
        $this->order($product, Order::STATUS_EXPIRED, now()->subDay());
        $this->order($product, Order::STATUS_PENDING_PAYMENT, now());

        $f = AdminDashboard::data('7d')['funnel'];

        $this->assertSame(4, $f['placed']);
        $this->assertSame(1, $f['waiting']);
        $this->assertSame(1, $f['expired']);
        $this->assertEqualsWithDelta(2 / 3, $f['paymentRate'], 0.0001);
    }

    public function test_returning_buyers_have_bought_before_the_period(): void
    {
        $product = $this->product();
        $regular = Customer::query()->create(['name' => 'Regular Rita']);
        $newbie = Customer::query()->create(['name' => 'New Ned']);

        $this->order($product, Order::STATUS_COMPLETED, now()->subDays(20), customer: $regular);
        $this->order($product, Order::STATUS_COMPLETED, now()->subDay(), customer: $regular);
        $this->order($product, Order::STATUS_COMPLETED, now()->subDay(), customer: $newbie);

        $cur = AdminDashboard::data('7d')['current'];

        $this->assertSame(2, $cur['buyers']);
        $this->assertSame(1, $cur['returningBuyers']);
    }

    public function test_best_sellers_and_categories_follow_sales(): void
    {
        $shoes = $this->product(['name' => 'Boots', 'price' => 800], 'Shoes');
        $bags = $this->product(['name' => 'Tote', 'price' => 200], 'Bags');

        $this->order($shoes, Order::STATUS_PAID, now()->subDay(), total: 800);
        $this->order($bags, Order::STATUS_PAID, now()->subDay(), total: 400, qty: 2);

        $d = AdminDashboard::data('7d');

        $this->assertSame('Boots', $d['topProducts'][0]['name']);
        $this->assertSame(2, $d['topProducts'][1]['quantity']);
        $this->assertSame(['Shoes', 'Bags'], $d['categories']->pluck('name')->all());
    }

    public function test_slow_movers_are_old_listings_with_no_recent_sale(): void
    {
        $old = $this->product(['price' => 250, 'stock_quantity' => 2]);
        $old->forceFill(['created_at' => now()->subDays(90)])->save();

        $oldButSold = $this->product(['stock_quantity' => 2]);
        $oldButSold->forceFill(['created_at' => now()->subDays(90)])->save();
        $this->order($oldButSold, Order::STATUS_COMPLETED, now()->subDays(5));

        $this->product(['stock_quantity' => 2]); // new listing

        $inv = AdminDashboard::data()['inventory'];

        $this->assertSame(1, $inv['slowMovers']);
        $this->assertEqualsWithDelta(500, $inv['slowMoverValue'], 0.001);
    }

    public function test_dashboard_page_shows_kpis_for_the_chosen_range(): void
    {
        $admin = User::factory()->admin()->create();
        $this->order($this->product(['name' => 'Linen shirt']), Order::STATUS_PAID, now()->subDay(), total: 450);

        $this->actingAs($admin, backpack_guard_name())
            ->get('/admin/dashboard?range=7d')
            ->assertOk()
            ->assertSee('Net sales')
            ->assertSee('Needs you now')
            ->assertSee('Linen shirt')
            ->assertSee('previous 7 days');
    }

    public function test_an_unknown_range_falls_back_to_30_days(): void
    {
        $this->assertSame('30d', AdminDashboard::data('forever')['range']);
    }

    private function product(array $overrides = [], string $category = 'Beauty'): Product
    {
        $cat = Category::query()->firstOrCreate(['slug' => strtolower($category)], ['name' => $category, 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sample serum',
            'slug' => 'sample-'.uniqid(),
            'price' => 300,
            'stock_quantity' => 5,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $cat->id,
        ], $overrides));
    }

    private function order(
        Product $product,
        string $status,
        Carbon $at,
        float $total = 300,
        int $qty = 1,
        string $paymentStatus = 'paid',
        ?Customer $customer = null,
    ): Order {
        $customer ??= Customer::query()->create(['name' => 'Neighbor Nina']);
        $paid = in_array($status, AdminDashboard::SOLD_STATUSES, true);

        $order = Order::query()->create([
            'order_number' => 'TM-'.uniqid(),
            'customer_id' => $customer->id,
            'status' => $status,
            'subtotal' => $total,
            'total' => $total,
            'payment_status' => $paid ? $paymentStatus : 'pending',
            'customer_name' => $customer->name,
            'shipping_address' => 'Blk 2 Lot 4',
            'paid_at' => $paid ? $at : null,
        ]);
        $order->forceFill(['created_at' => $at])->saveQuietly();

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_price' => $total / $qty,
            'quantity' => $qty,
            'subtotal' => $total,
        ]);

        return $order;
    }
}
