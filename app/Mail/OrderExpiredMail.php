<?php

namespace App\Mail;

use App\Models\Order;
use App\Support\Store;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Your order was closed": an unpaid GCash order whose payment window passed.
 */
class OrderExpiredMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Order $order)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Order {$this->order->order_number} was closed (payment window passed)");
    }

    public function content(): Content
    {
        $this->order->loadMissing('items');

        return new Content(
            view: 'emails.order-expired',
            text: 'emails.order-expired-text',
            with: [
                'storeName' => Store::name(),
                'order' => $this->order,
                'total' => Store::money((float) $this->order->total),
                'items' => $this->order->items->map(fn ($item) => $item->product_name.($item->quantity > 1 ? ' × '.$item->quantity : ''))->all(),
                'shopUrl' => route('storefront.home').'#shop',
                'contactUrl' => route('storefront.contact'),
                'ordersUrl' => route('storefront.my-orders'),
            ],
        );
    }
}
