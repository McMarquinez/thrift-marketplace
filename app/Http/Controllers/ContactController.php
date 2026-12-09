<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\User;
use App\Support\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Contact Us for logged-in customers. The sender's name and email come from
 * their account, and each customer can send a limited number of messages
 * per 24 hours (Admin → Settings: contact_daily_limit).
 */
class ContactController extends Controller
{
    public function create(Request $request): View
    {
        $user = $request->user();
        $limit = Store::contactDailyLimit();
        $sent = ContactMessage::sentInLastDayBy($user);

        return view('storefront.contact', [
            'topics' => ContactMessage::TOPICS,
            'user' => $user,
            'limit' => $limit,
            'remaining' => $limit === 0 ? null : max(0, $limit - $sent),
            'nextSlotAt' => $limit !== 0 && $sent >= $limit ? ContactMessage::nextSlotLabel($user) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Honeypot: real people never see or fill this field. Pretend it worked.
        if (filled($request->input('website'))) {
            return redirect()->route('storefront.contact')->with('contact_sent', true);
        }

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'topic' => ['required', Rule::in(array_keys(ContactMessage::TOPICS))],
            'order_number' => ['nullable', 'string', 'max:60'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ], [
            'message.min' => 'Please tell us a little more (at least 10 characters).',
        ]);

        /** @var User $user */
        $user = $request->user();
        $limit = Store::contactDailyLimit();

        $saved = DB::transaction(function () use ($user, $limit, $data, $request): bool {
            // Lock the customer's row so two quick submits can't both slip under the limit.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            if ($limit > 0 && ContactMessage::sentInLastDayBy($user) >= $limit) {
                return false;
            }

            ContactMessage::query()->create([
                ...$data,
                'order_number' => filled($data['order_number'] ?? null) ? strtoupper(trim($data['order_number'])) : null,
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => ContactMessage::STATUS_NEW,
                'ip_address' => $request->ip(),
            ]);

            return true;
        });

        if (! $saved) {
            return back()
                ->withInput()
                ->withErrors(['message' => $this->limitMessage($user, $limit)]);
        }

        return redirect()->route('storefront.contact')->with('contact_sent', true);
    }

    private function limitMessage(User $user, int $limit): string
    {
        $next = ContactMessage::nextSlotLabel($user);
        $when = $next ? ' You can send another '.$next.'.' : '';

        return 'You can send up to '.$limit.' '.($limit === 1 ? 'message' : 'messages').' a day and have reached the limit.'.$when;
    }
}
