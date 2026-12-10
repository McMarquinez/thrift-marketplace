<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendDropAlert;
use App\Models\DropAlert;
use App\Models\DropSubscriber;
use App\Models\Product;
use App\Support\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;

/**
 * "Send drop alert": email every active subscriber that new finds are live,
 * and get ready-to-paste text for Viber, Messenger and Facebook groups.
 */
class DropAlertController extends Controller
{
    public function create(): View
    {
        // Newest buyable items first; the 6 newest are ticked by default.
        $products = Product::query()
            ->published()
            ->available()
            ->with('images')
            ->latest('id')
            ->limit(30)
            ->get();

        return view('admin.drop-alert', [
            'products' => $products,
            'preselected' => $products->take(6)->pluck('id')->all(),
            'subscriberCount' => DropSubscriber::query()->active()->count(),
            'phoneCount' => DropSubscriber::query()->active()->whereNotNull('phone')->count(),
            'history' => DropAlert::query()->with('sender:id,name')->latest('id')->limit(10)->get(),
            'defaultSubject' => 'New drop is live on '.Store::name(),
            'mailReady' => ! in_array(config('mail.default'), ['log', 'array'], true),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'product_ids' => ['nullable', 'array', 'max:12'],
            'product_ids.*' => ['integer', Rule::exists(Product::class, 'id')],
        ], [
            'product_ids.max' => 'Pick up to 12 items, so the email stays quick to scroll.',
        ]);

        $count = DropSubscriber::query()->active()->count();
        if ($count === 0) {
            Alert::warning('Nobody has signed up for drop alerts yet, so there is no one to email.')->flash();

            return back()->withInput();
        }

        $alert = DB::transaction(function () use ($data, $count): DropAlert {
            return DropAlert::query()->create([
                'subject' => $data['subject'],
                'message' => $data['message'] ?? null,
                'product_ids' => array_values(array_unique(array_map('intval', $data['product_ids'] ?? []))),
                'recipients' => $count,
                'sent_by' => backpack_user()?->id,
            ]);
        });

        // One background job per person (sent by the every-minute scheduler).
        DropSubscriber::query()->active()->lazyById()->each(
            fn (DropSubscriber $subscriber) => SendDropAlert::dispatch($alert, $subscriber)
        );

        Alert::success("Drop alert queued for {$count} ".($count === 1 ? 'subscriber' : 'subscribers').'. Emails go out within a few minutes.')->flash();

        return redirect()->to(backpack_url('drop-alert/create').'?sent='.$alert->id);
    }
}
