<?php

namespace App\Mail;

use App\Models\DropAlert;
use App\Models\DropSubscriber;
use App\Models\Product;
use App\Support\Store;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * "New drop is live" email to one subscriber, with the featured finds and
 * an unsubscribe link (plus one-click unsubscribe for mail apps).
 */
class DropAlertMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public DropAlert $alert,
        public DropSubscriber $subscriber,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->alert->subject);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.route('drop-alerts.unsubscribe.confirm', $this->subscriber->token).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.drop-alert',
            text: 'emails.drop-alert-text',
            with: [
                'storeName' => Store::name(),
                'intro' => (string) $this->alert->message,
                'products' => $this->alert->products()->map(fn (Product $product) => self::card($product))->all(),
                'shopUrl' => route('storefront.home').'#shop',
                'unsubscribeUrl' => $this->subscriber->unsubscribeUrl(),
            ],
        );
    }

    /**
     * What the email shows for one product. URLs are absolute: emails have no "current site".
     *
     * @return array<string, mixed>
     */
    public static function card(Product $product): array
    {
        $cover = $product->coverImage();
        $image = $cover ? $cover->sizeUrl('card') : null;
        if ($image && Str::startsWith($image, '/') && ! Str::startsWith($image, '//')) {
            $image = url($image);
        }

        return [
            'name' => $product->name,
            'url' => route('storefront.product', $product),
            'image' => $image,
            'price' => Store::money((float) $product->price),
            'retail' => $product->retailPrice() !== null ? Store::money($product->retailPrice()) : null,
            'percent' => $product->savingsPercent(),
            'condition' => $product->conditionLabel(),
        ];
    }
}
