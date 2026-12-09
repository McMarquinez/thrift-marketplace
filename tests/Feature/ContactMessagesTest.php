<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'phone' => '0917 000 0000',
            'topic' => 'order',
            'order_number' => 'fdr-20261209-ab12',
            'message' => 'Hi! When will my order be delivered?',
        ], $overrides);
    }

    private function customer(): User
    {
        return User::factory()->create(['name' => 'Ana Reyes', 'email' => 'ana@example.com']);
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->get('/contact')->assertRedirect('/login');
        $this->post('/contact', $this->payload())->assertRedirect('/login');

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_after_logging_in_the_guest_lands_on_contact(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123']);

        $this->get('/contact');
        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password-123'])
            ->assertRedirect('/contact');
    }

    public function test_contact_page_shows_the_form_and_sender(): void
    {
        $this->actingAs($this->customer())->get('/contact')
            ->assertOk()
            ->assertSee('Send us a message')
            ->assertSee('Sending as')
            ->assertSee('ana@example.com')
            ->assertSee('You can send 3 more messages today.');
    }

    public function test_customer_can_send_a_message(): void
    {
        $user = $this->customer();

        // Name and email in the request are ignored: the account's are used.
        $this->actingAs($user)
            ->post('/contact', $this->payload(['name' => 'Someone Else', 'email' => 'fake@example.com']))
            ->assertRedirect('/contact')
            ->assertSessionHas('contact_sent');

        $message = ContactMessage::query()->sole();
        $this->assertSame($user->id, $message->user_id);
        $this->assertSame('Ana Reyes', $message->name);
        $this->assertSame('ana@example.com', $message->email);
        $this->assertSame('FDR-20261209-AB12', $message->order_number);
        $this->assertSame(ContactMessage::STATUS_NEW, $message->status);
    }

    public function test_invalid_message_is_rejected(): void
    {
        $this->actingAs($this->customer())
            ->post('/contact', $this->payload(['topic' => 'hack', 'message' => 'hi']))
            ->assertSessionHasErrors(['topic', 'message']);

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_honeypot_submissions_are_dropped_quietly(): void
    {
        $this->actingAs($this->customer())
            ->post('/contact', $this->payload(['website' => 'http://spam.example']))
            ->assertRedirect('/contact')
            ->assertSessionHas('contact_sent');

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_customer_hits_the_daily_limit(): void
    {
        $this->travelTo(now()->setTime(14, 30, 0));
        $user = $this->customer();

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($user)->post('/contact', $this->payload())->assertSessionHasNoErrors();
        }

        $this->actingAs($user)->post('/contact', $this->payload())
            ->assertSessionHasErrors(['message' => 'You can send up to 3 messages a day and have reached the limit. You can send another tomorrow at 2:30 PM.']);
        $this->assertSame(3, ContactMessage::query()->count());

        $this->actingAs($user)->get('/contact')
            ->assertSee('the most we accept per day')
            ->assertSee('You can send another tomorrow at 2:30 PM.')
            ->assertSee('<fieldset class="contact-fieldset form-field-full" disabled', false);

        // Someone else still has their own allowance.
        $this->actingAs(User::factory()->create())->post('/contact', $this->payload())->assertSessionHasNoErrors();
    }

    public function test_limit_frees_up_after_24_hours(): void
    {
        $user = $this->customer();

        $this->travelTo(now()->subHours(25));
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($user)->post('/contact', $this->payload())->assertSessionHasNoErrors();
        }
        $this->travelBack();

        $this->actingAs($user)->post('/contact', $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(4, ContactMessage::query()->count());
    }

    public function test_admin_setting_changes_the_limit(): void
    {
        $this->travelTo(now()->setTime(9, 0, 0));
        $user = $this->customer();

        Setting::query()->create(['key' => 'contact_daily_limit', 'value' => '1', 'type' => 'integer']);
        $this->actingAs($user)->post('/contact', $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/contact', $this->payload())
            ->assertSessionHasErrors(['message' => 'You can send up to 1 message a day and have reached the limit. You can send another tomorrow at 9:00 AM.']);
    }

    public function test_zero_means_no_limit(): void
    {
        $user = $this->customer();

        Setting::query()->create(['key' => 'contact_daily_limit', 'value' => '0', 'type' => 'integer']);
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post('/contact', $this->payload())->assertSessionHasNoErrors();
        }

        $this->assertSame(5, ContactMessage::query()->count());
    }

    public function test_admin_sees_messages_with_unread_count(): void
    {
        ContactMessage::query()->create($this->payload(['status' => 'new']));
        ContactMessage::query()->create($this->payload(['name' => 'Old One', 'status' => 'resolved']));

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->get('/admin/contact-message')
            ->assertOk()
            ->assertSee('Messages')
            ->assertSee('title="1 new"', false);

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->postJson('/admin/contact-message/search', ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertSee('Ana Reyes')
            ->assertSee('Old One');

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->postJson('/admin/contact-message/search?status=new', ['draw' => 1, 'start' => 0, 'length' => 10])
            ->assertOk()
            ->assertSee('Ana Reyes')
            ->assertDontSee('Old One');
    }

    public function test_opening_a_message_marks_it_read(): void
    {
        $message = ContactMessage::query()->create($this->payload(['status' => 'new', 'message' => "Line one\n<script>alert(1)</script>"]));

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->get("/admin/contact-message/{$message->id}/show")
            ->assertOk()
            ->assertSee('Line one<br />', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('mailto:ana@example.com', false);

        $message->refresh();
        $this->assertSame(ContactMessage::STATUS_READ, $message->status);
        $this->assertNotNull($message->read_at);
    }

    public function test_admin_can_resolve_with_a_note(): void
    {
        $message = ContactMessage::query()->create($this->payload(['status' => 'read']));

        $this->actingAs(User::factory()->admin()->create(), backpack_guard_name())
            ->put("/admin/contact-message/{$message->id}", [
                'id' => $message->id,
                'status' => 'resolved',
                'admin_note' => 'Replied, delivering Friday.',
            ])
            ->assertRedirect();

        $message->refresh();
        $this->assertSame('resolved', $message->status);
        $this->assertSame('Replied, delivering Friday.', $message->admin_note);
        $this->assertSame('Ana Reyes', $message->name, 'Sender details are not editable.');
    }

    public function test_customers_cannot_open_the_inbox(): void
    {
        $this->actingAs(User::factory()->create(), backpack_guard_name())
            ->get('/admin/contact-message')
            ->assertRedirect(backpack_url('login'));
    }
}
