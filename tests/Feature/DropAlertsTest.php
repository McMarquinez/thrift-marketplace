<?php

namespace Tests\Feature;

use App\Jobs\SendDropAlert;
use App\Mail\DropAlertMail;
use App\Models\Category;
use App\Models\DropAlert;
use App\Models\DropSubscriber;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DropAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_sign_up_and_signing_up_twice_updates_the_entry(): void
    {
        $product = $this->makeProduct(['stock_quantity' => 0]);

        $this->postJson('/drop-alerts', ['email' => ' Nina@Example.com ', 'source' => 'sold', 'product_id' => $product->id])
            ->assertOk()
            ->assertJsonPath('message', 'You\'re on the list. We\'ll tell you when the next drop is live.');

        $this->postJson('/drop-alerts', ['email' => 'nina@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'You\'re already on the list. We\'ll tell you when the next drop is live.');

        $this->assertSame(1, DropSubscriber::query()->count());
        $subscriber = DropSubscriber::query()->first();
        $this->assertSame('nina@example.com', $subscriber->email);
        $this->assertSame('sold', $subscriber->source); // where they first signed up
        $this->assertSame($product->id, $subscriber->product_id);
        $this->assertSame(48, strlen($subscriber->token));
    }

    public function test_sign_up_rejects_bad_input_and_ignores_bots(): void
    {
        $this->postJson('/drop-alerts', ['email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/drop-alerts', ['email' => 'bot@example.com', 'website' => 'http://spam.test'])->assertOk();
        $this->assertDatabaseMissing('drop_subscribers', ['email' => 'bot@example.com']);
    }

    public function test_drop_alerts_never_take_a_mobile_number(): void
    {
        // Even if a phone number is sent, it is ignored and never stored.
        $this->postJson('/drop-alerts', ['email' => 'nina@example.com', 'phone' => '09171234567'])->assertOk();

        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('drop_subscribers', 'phone'));
        $this->assertArrayNotHasKey('phone', DropSubscriber::query()->first()->getAttributes());

        // No form asks for one.
        $this->get('/')->assertDontSee('name="phone"', false)->assertDontSee('Viber');
        $sold = $this->makeProduct(['stock_quantity' => 0]);
        $this->get('/p/'.$sold->slug)->assertDontSee('name="phone"', false);
    }

    public function test_the_form_works_without_javascript(): void
    {
        $this->from('/')
            ->post('/drop-alerts', ['email' => 'plain@example.com'])
            ->assertRedirect('/')
            ->assertSessionHas('drop_alert_status');

        $this->assertDatabaseHas('drop_subscribers', ['email' => 'plain@example.com', 'source' => 'home']);
    }

    public function test_sign_up_forms_appear_on_the_home_page_and_on_sold_items(): void
    {
        $this->get('/')->assertOk()->assertSee('Get first dibs on the next drop.')->assertSee('data-drop-alert-form', false);

        $sold = $this->makeProduct(['stock_quantity' => 0]);
        $this->get('/p/'.$sold->slug)
            ->assertSee('data-drop-alert-form', false)
            ->assertSee('name="source" value="sold"', false)
            ->assertSee('name="product_id" value="'.$sold->id.'"', false);

        // Items you can still buy show the cart button, not the form.
        $available = $this->makeProduct();
        $this->get('/p/'.$available->slug)->assertDontSee('data-drop-alert-form', false)->assertSee('Add to cart');
    }

    public function test_sign_up_page_can_opt_in_and_it_is_not_ticked_by_default(): void
    {
        $this->get('/register')->assertSee('name="drop_alerts"', false)->assertDontSee('name="drop_alerts" value="1" checked', false);

        $this->post('/register', [
            'name' => 'Nina',
            'email' => 'nina@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
            'drop_alerts' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('drop_subscribers', ['email' => 'nina@example.com', 'source' => 'account']);

        $this->post('/logout');
        $this->post('/register', [
            'name' => 'Ben',
            'email' => 'ben@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ]);
        $this->assertDatabaseMissing('drop_subscribers', ['email' => 'ben@example.com']);
    }

    public function test_unsubscribe_needs_a_click_and_can_be_undone(): void
    {
        [$subscriber] = DropSubscriber::subscribe('nina@example.com');

        // Opening the link (as mail scanners do) changes nothing.
        $this->get($subscriber->unsubscribeUrl())->assertOk()->assertSee('Stop drop alerts?');
        $this->assertTrue($subscriber->fresh()->isActive());

        // Plain POST, like a mail app's one-click unsubscribe: no CSRF token needed.
        $this->post(route('drop-alerts.unsubscribe.confirm', $subscriber->token))->assertOk()->assertSee('You\'re unsubscribed.', false);
        $this->assertFalse($subscriber->fresh()->isActive());

        $this->post(route('drop-alerts.resubscribe', $subscriber->token))->assertRedirect(route('storefront.home'));
        $this->assertTrue($subscriber->fresh()->isActive());

        $this->get('/drop-alerts/unsubscribe/wrong-token')->assertNotFound();
    }

    public function test_admin_can_send_a_drop_alert_to_active_subscribers_only(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        [$active] = DropSubscriber::subscribe('nina@example.com');
        [$gone] = DropSubscriber::subscribe('ben@example.com');
        $gone->unsubscribe();
        $product = $this->makeProduct();

        $this->actingAs($admin, backpack_guard_name())
            ->get('/admin/drop-alert/create')
            ->assertOk()
            ->assertSee('Email 1 subscriber')
            ->assertSee($product->name)
            ->assertSee('Post it in your groups too');

        $this->actingAs($admin, backpack_guard_name())
            ->post('/admin/drop-alert', [
                'subject' => 'New drop is live',
                'message' => 'Skincare and gadgets.',
                'product_ids' => [$product->id],
            ])
            ->assertRedirect();

        $alert = DropAlert::query()->firstOrFail();
        $this->assertSame(1, $alert->recipients);
        $this->assertSame([$product->id], $alert->product_ids);
        $this->assertSame($admin->id, $alert->sent_by);

        Queue::assertPushed(SendDropAlert::class, 1);
        Queue::assertPushed(SendDropAlert::class, fn (SendDropAlert $job) => $job->subscriber->is($active));
    }

    public function test_the_email_lists_the_finds_and_can_unsubscribe(): void
    {
        Mail::fake();
        [$subscriber] = DropSubscriber::subscribe('nina@example.com');
        $product = $this->makeProduct(['name' => 'Glow Serum', 'price' => 320, 'compare_at_price' => 900]);
        $alert = DropAlert::query()->create(['subject' => 'New drop', 'message' => 'Hello!', 'product_ids' => [$product->id], 'recipients' => 1]);

        (new SendDropAlert($alert, $subscriber))->handle();

        Mail::assertSent(DropAlertMail::class, function (DropAlertMail $mail) use ($subscriber) {
            $html = $mail->render();
            $headers = $mail->headers()->text;

            return $mail->hasTo('nina@example.com')
                && str_contains($html, 'Glow Serum')
                && str_contains($html, '₱320')
                && str_contains($html, '₱900')
                && str_contains($html, 'Hello!')
                && str_contains($html, $subscriber->unsubscribeUrl())
                && str_contains($headers['List-Unsubscribe'], $subscriber->token)
                && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
        });
        $this->assertNotNull($subscriber->fresh()->last_alerted_at);
    }

    public function test_nobody_is_emailed_after_unsubscribing_while_the_alert_waits(): void
    {
        Mail::fake();
        [$subscriber] = DropSubscriber::subscribe('nina@example.com');
        $alert = DropAlert::query()->create(['subject' => 'New drop', 'recipients' => 1]);
        $subscriber->unsubscribe();

        (new SendDropAlert($alert, $subscriber))->handle();

        Mail::assertNothingSent();
    }

    public function test_admin_can_list_and_export_subscribers(): void
    {
        $admin = User::factory()->admin()->create();
        DropSubscriber::subscribe('nina@example.com');
        DropSubscriber::subscribe('=cmd@example.com');
        [$gone] = DropSubscriber::subscribe('gone@example.com');
        $gone->unsubscribe();

        $this->actingAs($admin, backpack_guard_name())
            ->get('/admin/drop-subscriber')
            ->assertOk()
            ->assertSee('Send drop alert')
            ->assertSee('Download CSV');

        $csv = $this->actingAs($admin, backpack_guard_name())
            ->get('/admin/drop-subscriber/export')
            ->assertOk()
            ->streamedContent();

        $this->assertStringStartsWith('Email,"Signed up from",Joined', $csv);
        $this->assertStringContainsString('nina@example.com,"Home page"', $csv);
        $this->assertStringContainsString("'=cmd@example.com", $csv); // can't run as a spreadsheet formula
        $this->assertStringNotContainsString('gone@example.com', $csv);
    }

    public function test_customers_cannot_reach_the_drop_alert_admin(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer, backpack_guard_name())->get('/admin/drop-alert/create')->assertRedirect(backpack_url('login'));
        $this->actingAs($customer, backpack_guard_name())->post('/admin/drop-alert', ['subject' => 'x'])->assertRedirect(backpack_url('login'));
        $this->actingAs($customer, backpack_guard_name())->get('/admin/drop-subscriber/export')->assertRedirect(backpack_url('login'));
    }

    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'beauty'], ['name' => 'Beauty', 'is_active' => true]);

        return Product::query()->create(array_merge([
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Serum',
            'slug' => 'serum-'.uniqid(),
            'price' => 300,
            'compare_at_price' => 1000,
            'stock_quantity' => 2,
            'condition' => 'new',
            'status' => Product::STATUS_PUBLISHED,
            'category_id' => $category->id,
        ], $overrides));
    }
}
