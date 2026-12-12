<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipment;
use App\Support\Store;
use Illuminate\Support\Facades\DB;

/**
 * The steps an order goes through after checkout, with one obvious "next
 * step" at each point so the shop can process orders with a click:
 *
 *   waiting for payment → paid → packed → out / ready / shipped → completed
 *
 * Labels follow the delivery method (local delivery, pickup or courier).
 */
class OrderWorkflow
{
    public const STAGE_PAYMENT = 'payment';
    public const STAGE_PACK = 'pack';
    public const STAGE_SEND = 'send';
    public const STAGE_OUT = 'out';
    public const STAGE_DONE = 'done';

    /** Stage => statuses in it. */
    public const STAGES = [
        self::STAGE_PAYMENT => [Order::STATUS_PENDING_PAYMENT],
        self::STAGE_PACK => [Order::STATUS_PAID, Order::STATUS_PROCESSING],
        self::STAGE_SEND => [Order::STATUS_PACKED],
        self::STAGE_OUT => [Order::STATUS_SHIPPED],
        self::STAGE_DONE => [Order::STATUS_COMPLETED],
    ];

    /** Statuses whose stock was already taken off the shelf (paid, not yet done). */
    private const STOCK_DEDUCTED = [Order::STATUS_PAID, Order::STATUS_PROCESSING, Order::STATUS_PACKED];

    public function __construct(
        private readonly OrderService $orderService,
        private readonly InventoryService $inventoryService,
    ) {
    }

    /** @return array<string, string> stage => heading for the Process orders tabs */
    public static function stageTitles(): array
    {
        return [
            self::STAGE_PAYMENT => 'Check payment',
            self::STAGE_PACK => 'To pack',
            self::STAGE_SEND => 'To send / hand over',
            self::STAGE_OUT => 'Out / waiting for pickup',
            self::STAGE_DONE => 'Completed',
        ];
    }

    public static function stageOf(Order $order): ?string
    {
        foreach (self::STAGES as $stage => $statuses) {
            if (in_array($order->status, $statuses, true)) {
                return $stage;
            }
        }

        return null;
    }

    /** Where the order is, in shop words. */
    public static function stageLabel(Order $order): string
    {
        $pickup = $order->delivery_method === Store::DELIVERY_PICKUP;
        $courier = $order->delivery_method === Store::DELIVERY_SHIPPING;

        return match ($order->status) {
            Order::STATUS_PENDING_PAYMENT => $order->expires_at !== null && $order->expires_at->isPast()
                ? 'Payment window passed'
                : 'Waiting for payment',
            Order::STATUS_PAID, Order::STATUS_PROCESSING => self::cashDue($order) ? 'Cash on '.($pickup ? 'pickup' : 'delivery').' · to pack' : 'Paid · to pack',
            Order::STATUS_PACKED => $pickup ? 'Packed · to hand over' : ($courier ? 'Packed · to ship' : 'Packed · to deliver'),
            Order::STATUS_SHIPPED => $pickup ? 'Ready for pickup' : ($courier ? 'Shipped' : 'Out for delivery'),
            Order::STATUS_COMPLETED => 'Completed',
            Order::STATUS_CANCELLED => 'Cancelled',
            Order::STATUS_EXPIRED => 'Expired',
            default => ucfirst(str_replace('_', ' ', (string) $order->status)),
        };
    }

    /**
     * The one thing to do next, or null when the order is finished.
     *
     * @return array{status: string, label: string, icon: string}|null
     */
    public static function nextStep(Order $order): ?array
    {
        $pickup = $order->delivery_method === Store::DELIVERY_PICKUP;
        $courier = $order->delivery_method === Store::DELIVERY_SHIPPING;

        return match ($order->status) {
            Order::STATUS_PENDING_PAYMENT => ['status' => Order::STATUS_PAID, 'label' => 'Mark paid', 'icon' => 'la-check'],
            Order::STATUS_PAID, Order::STATUS_PROCESSING => ['status' => Order::STATUS_PACKED, 'label' => 'Mark packed', 'icon' => 'la-box'],
            Order::STATUS_PACKED => [
                'status' => Order::STATUS_SHIPPED,
                'label' => $pickup ? 'Ready for pickup' : ($courier ? 'Mark shipped' : 'Out for delivery'),
                'icon' => $pickup ? 'la-store' : 'la-truck',
            ],
            Order::STATUS_SHIPPED => [
                'status' => Order::STATUS_COMPLETED,
                'label' => ($pickup ? 'Picked up' : 'Mark delivered').(self::cashDue($order) ? ' · cash received' : ''),
                'icon' => 'la-flag-checkered',
            ],
            default => null,
        };
    }

    /** A cash order whose cash hasn't been collected yet. */
    public static function cashDue(Order $order): bool
    {
        return $order->isCashOnDelivery() && $order->payment_status !== Payment::STATUS_PAID;
    }

    public static function canCancel(Order $order): bool
    {
        return in_array($order->status, [Order::STATUS_PENDING_PAYMENT, ...self::STOCK_DEDUCTED], true);
    }

    /**
     * Whether the customer can cancel the order themselves: before it's packed,
     * and only while no money has changed hands. Once a GCash payment (or its
     * proof) is in, a refund is needed, so the customer contacts the shop.
     */
    public static function customerCanCancel(Order $order): bool
    {
        return self::customerCancelBlocker($order) === null;
    }

    /** Why the customer can't cancel, in their words, or null when they can. */
    public static function customerCancelBlocker(Order $order): ?string
    {
        $proofSent = $order->payments()->whereNotNull('proof_submitted_at')->exists();

        return match (true) {
            in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED], true) => 'This order is already closed.',
            $order->status === Order::STATUS_PENDING_PAYMENT && $order->expires_at !== null && $order->expires_at->isPast()
                => 'The payment window for this order has passed, so it is being closed.',
            $order->payment_status === Payment::STATUS_PAID || $proofSent
                => 'You already sent payment for this order. Please contact us to cancel it and arrange a refund.',
            $order->status === Order::STATUS_PENDING_PAYMENT => null,
            in_array($order->status, [Order::STATUS_PAID, Order::STATUS_PROCESSING], true) && $order->isCashOnDelivery() => null,
            default => 'This order is already being packed or on its way, so it can no longer be cancelled here. Please contact us.',
        };
    }

    /**
     * Move an order one step forward. $from is the status the admin saw, so a
     * double click or a stale page can't skip a step.
     *
     * @throws OrderWorkflowException
     * @throws InsufficientStockException
     */
    public function advance(Order $order, ?string $from = null): Order
    {
        if ($from !== null && $order->status !== $from) {
            throw new OrderWorkflowException("{$order->order_number} was already moved to \"".self::stageLabel($order).'".');
        }

        $next = self::nextStep($order);
        if ($next === null) {
            throw new OrderWorkflowException("{$order->order_number} has no next step (".self::stageLabel($order).').');
        }

        if ($order->status === Order::STATUS_PENDING_PAYMENT) {
            $latest = $order->payments()->latest('id')->first();

            return $this->orderService->applyPaymentUpdate($order, [
                'status' => Payment::STATUS_PAID,
                'reference_number' => $latest?->reference_number,
                'provider' => $latest?->provider ?? 'manual_admin',
                'method' => $latest?->method ?? 'gcash',
                'amount' => $latest?->amount ?? (float) $order->total,
                'metadata' => ['source' => 'admin_next_step'],
            ]);
        }

        return DB::transaction(function () use ($order, $next) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== $order->status) {
                throw new OrderWorkflowException("{$order->order_number} was just updated by someone else. Refresh and try again.");
            }

            $shippingStatus = match ($next['status']) {
                Order::STATUS_PACKED => Shipment::STATUS_PROCESSING,
                Order::STATUS_SHIPPED => Shipment::STATUS_SHIPPED,
                Order::STATUS_COMPLETED => Shipment::STATUS_DELIVERED,
                default => $locked->shipping_status,
            };

            $changes = ['status' => $next['status'], 'shipping_status' => $shippingStatus];

            // Handing over a cash order means the cash was collected.
            if ($next['status'] === Order::STATUS_COMPLETED && self::cashDue($locked)) {
                $changes += ['payment_status' => Payment::STATUS_PAID, 'paid_at' => now()];

                $payment = $locked->payments()->latest('id')->first();
                if ($payment) {
                    $payment->update(['status' => Payment::STATUS_PAID, 'provider' => $payment->provider ?? 'cash', 'paid_at' => now()]);
                } else {
                    $locked->payments()->create([
                        'method' => Order::PAYMENT_COD,
                        'provider' => 'cash',
                        'amount' => (float) $locked->total,
                        'status' => Payment::STATUS_PAID,
                        'paid_at' => now(),
                        'metadata' => ['source' => 'cash_on_handover'],
                    ]);
                }
            }

            $locked->update($changes);

            // Every delivery order gets a shipment record that follows its steps.
            if ($locked->delivery_method !== Store::DELIVERY_PICKUP) {
                $shipment = $locked->shipment ?? $this->newShipment($locked);
                $shipment->update(array_filter([
                    'status' => $shippingStatus,
                    'shipped_at' => $next['status'] === Order::STATUS_SHIPPED ? ($shipment->shipped_at ?? now()) : null,
                    'delivered_at' => $next['status'] === Order::STATUS_COMPLETED ? ($shipment->delivered_at ?? now()) : null,
                ]));
            }

            return $locked->fresh();
        });
    }

    /**
     * Add or update the courier and tracking number of an order's shipment.
     *
     * @param array{courier?: ?string, tracking_number?: ?string, shipping_fee?: float|string|null} $data
     * @throws OrderWorkflowException
     */
    public function saveShipment(Order $order, array $data): Shipment
    {
        if ($order->delivery_method === Store::DELIVERY_PICKUP) {
            throw new OrderWorkflowException("{$order->order_number} is for pickup, so it has no shipment.");
        }
        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED], true)) {
            throw new OrderWorkflowException("{$order->order_number} is ".strtolower(self::stageLabel($order)).', so it has no shipment.');
        }

        $shipment = $order->shipment ?? $this->newShipment($order);
        $shipment->update([
            'courier' => filled($data['courier'] ?? null) ? trim((string) $data['courier']) : null,
            'tracking_number' => filled($data['tracking_number'] ?? null) ? trim((string) $data['tracking_number']) : null,
            'shipping_fee' => isset($data['shipping_fee']) && $data['shipping_fee'] !== ''
                ? round((float) $data['shipping_fee'], 2)
                : $shipment->shipping_fee,
        ]);

        return $shipment->fresh();
    }

    private function newShipment(Order $order): Shipment
    {
        return $order->shipment()->create([
            'shipping_fee' => (float) $order->shipping_fee,
            'status' => match ($order->status) {
                Order::STATUS_PACKED => Shipment::STATUS_PROCESSING,
                Order::STATUS_SHIPPED => Shipment::STATUS_SHIPPED,
                Order::STATUS_COMPLETED => Shipment::STATUS_DELIVERED,
                default => Shipment::STATUS_PENDING,
            },
        ]);
    }

    /**
     * The customer cancels their own order (see customerCanCancel()).
     *
     * @throws OrderWorkflowException
     */
    public function cancelByCustomer(Order $order, string $reason): Order
    {
        return DB::transaction(function () use ($order, $reason) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (($blocker = self::customerCancelBlocker($locked)) !== null) {
                throw new OrderWorkflowException($blocker);
            }

            return $this->cancel($locked, $reason, Order::CANCELLED_BY_CUSTOMER);
        });
    }

    /**
     * Cancel before the order leaves. Paid orders put their items back on the
     * shelf; rewards points are handled by the order's status change.
     *
     * @throws OrderWorkflowException
     */
    public function cancel(Order $order, ?string $reason = null, string $by = Order::CANCELLED_BY_SHOP): Order
    {
        if (! self::canCancel($order)) {
            throw new OrderWorkflowException("{$order->order_number} can't be cancelled once it's ".strtolower(self::stageLabel($order)).'.');
        }

        if ($order->status === Order::STATUS_PENDING_PAYMENT) {
            $this->inventoryService->releaseReservation($order, Order::STATUS_CANCELLED, $reason, $by);

            return $order->fresh();
        }

        return DB::transaction(function () use ($order, $reason, $by) {
            $locked = Order::query()->lockForUpdate()->with('items')->findOrFail($order->id);
            if (! in_array($locked->status, self::STOCK_DEDUCTED, true)) {
                throw new OrderWorkflowException("{$order->order_number} was just updated by someone else. Refresh and try again.");
            }

            foreach ($locked->items as $item) {
                Product::query()->whereKey($item->product_id)->increment('stock_quantity', (int) $item->quantity);
            }

            $locked->update([
                'status' => Order::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $by,
                'cancel_reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }
}
