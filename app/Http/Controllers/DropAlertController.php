<?php

namespace App\Http\Controllers;

use App\Models\DropSubscriber;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Notify me for the next drop": sign up from the storefront, unsubscribe
 * from the link in any drop alert email.
 */
class DropAlertController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        // Honeypot: real people never see or fill this field. Pretend it worked.
        if (filled($request->input('website'))) {
            return $this->done($request, 'You\'re on the list. We\'ll tell you when the next drop is live.');
        }

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,}$/'],
            'source' => ['nullable', Rule::in(array_keys(DropSubscriber::SOURCES))],
            'product_id' => ['nullable', 'integer', Rule::exists(Product::class, 'id')],
        ], [
            'email.required' => 'Enter your email so we can tell you about the next drop.',
            'email.email' => 'That email doesn\'t look right.',
            'phone.regex' => 'That mobile number doesn\'t look right.',
        ]);

        [, $already] = DropSubscriber::subscribe($data['email'], [
            'phone' => $data['phone'] ?? null,
            'source' => $data['source'] ?? null,
            'product_id' => $data['product_id'] ?? null,
            'user_id' => $request->user()?->id,
            'ip_address' => $request->ip(),
        ]);

        return $this->done($request, $already
            ? 'You\'re already on the list. We\'ll tell you when the next drop is live.'
            : 'You\'re on the list. We\'ll tell you when the next drop is live.');
    }

    public function unsubscribeForm(string $token): View
    {
        $subscriber = DropSubscriber::query()->where('token', $token)->firstOrFail();

        return view('storefront.drop-alerts-unsubscribe', ['subscriber' => $subscriber, 'done' => false]);
    }

    /**
     * Unsubscribing needs a click (POST), so email scanners that open links can't do it by accident.
     * Also handles one-click unsubscribe from mail apps (List-Unsubscribe-Post).
     */
    public function unsubscribe(string $token): View
    {
        $subscriber = DropSubscriber::query()->where('token', $token)->firstOrFail();
        $subscriber->unsubscribe();

        return view('storefront.drop-alerts-unsubscribe', ['subscriber' => $subscriber, 'done' => true]);
    }

    public function resubscribe(string $token): RedirectResponse
    {
        $subscriber = DropSubscriber::query()->where('token', $token)->firstOrFail();
        DropSubscriber::subscribe($subscriber->email);

        return redirect()->route('storefront.home')->with('drop_alert_status', 'Welcome back. You\'re on the list again.');
    }

    private function done(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('drop_alert_status', $message);
    }
}
