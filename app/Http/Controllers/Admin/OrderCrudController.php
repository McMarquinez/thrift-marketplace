<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\InsufficientStockException;
use App\Http\Requests\OrderRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Services\OrderService;
use App\Services\OrderWorkflow;
use App\Services\OrderWorkflowException;
use Illuminate\Http\Request;
use Prologue\Alerts\Facades\Alert;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Illuminate\Http\RedirectResponse;

/**
 * Class OrderCrudController
 * @package App\Http\Controllers\Admin
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class OrderCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     * 
     * @return void
     */
    public function setup()
    {
        CRUD::setModel(\App\Models\Order::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/order');
        CRUD::setEntityNameStrings('order', 'orders');
    }

    /**
     * Define what happens when the List operation is loaded.
     * 
     * @see  https://backpackforlaravel.com/docs/crud-operation-list-entries
     * @return void
     */
    protected function setupListOperation()
    {
        // Close unpaid orders whose payment window passed, even if the scheduler isn't running.
        app(\App\Services\InventoryService::class)->expirePendingOrders();

        CRUD::addClause('orderBy', 'created_at', 'desc');
        CRUD::addClause('with', 'shipment');

        CRUD::addButtonFromView('top', 'process_orders', 'order_process_link', 'end');
        CRUD::addButtonFromView('line', 'open_payment', 'order_open_payment', 'beginning');
        CRUD::addButtonFromView('line', 'next_step', 'order_next_step', 'beginning');

        CRUD::column('order_number');
        CRUD::addColumn([
            'name' => 'stage',
            'label' => 'Stage',
            'type' => 'closure',
            'function' => fn ($entry) => OrderWorkflow::stageLabel($entry),
            'escaped' => true,
        ]);
        CRUD::column('customer_name')->label('Customer');
        CRUD::column('total')->type('number')->prefix('PHP ')->decimals(2);
        CRUD::column('promotion_code')->label('Promo')->default('');
        CRUD::column('points_redeemed')->label('Points used');
        CRUD::addColumn([
            'name' => 'payment_method',
            'label' => 'Pay by',
            'type' => 'closure',
            'function' => fn ($entry) => \App\Support\Store::paymentLabel($entry->payment_method, $entry->delivery_method),
            'escaped' => true,
        ]);
        CRUD::column('payment_status');
        CRUD::column('status');
        CRUD::column('shipping_status');
        CRUD::addColumn([
            'name' => 'shipment_tracking',
            'label' => 'Courier / tracking',
            'type' => 'closure',
            'function' => fn ($entry) => $entry->shipment
                ? trim(($entry->shipment->courier ?? '').' '.($entry->shipment->tracking_number ?? '')) ?: 'No tracking yet'
                : '',
            'escaped' => true,
        ]);
        CRUD::addColumn([
            'name' => 'cancel_reason',
            'label' => 'Why closed',
            'type' => 'closure',
            'function' => fn ($entry) => $entry->closedReasonForAdmin(),
            'escaped' => true,
        ]);
        CRUD::column('created_at')->type('datetime');
    }

    /**
     * Define what happens when the Create operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-create
     * @return void
     */
    protected function setupCreateOperation()
    {
        CRUD::setValidation(OrderRequest::class);

        CRUD::field('order_number');
        CRUD::addField([
            'name' => 'customer_id',
            'label' => 'Customer',
            'type' => 'select',
            'entity' => 'customer',
            'model' => \App\Models\Customer::class,
            'attribute' => 'name',
        ]);
        CRUD::field('customer_name');
        CRUD::field('customer_email');
        CRUD::field('customer_phone');
        CRUD::field('shipping_address')->type('textarea');
        CRUD::field('subtotal')->type('number')->attributes(['step' => '0.01', 'min' => 0]);
        CRUD::field('shipping_fee')->type('number')->attributes(['step' => '0.01', 'min' => 0]);
        CRUD::field('discount_amount')->type('number')->attributes(['step' => '0.01', 'min' => 0]);
        CRUD::field('promotion_code')->label('Promo code used')->attributes(['readonly' => 'readonly']);
        CRUD::field('points_discount')->label('Paid with points (PHP)')->type('number')->attributes(['readonly' => 'readonly']);
        CRUD::field('total')->type('number')->attributes(['step' => '0.01', 'min' => 0]);
        CRUD::field('status')->type('select_from_array')->options([
            'pending_payment' => 'pending_payment',
            'paid' => 'paid',
            'processing' => 'processing',
            'packed' => 'packed',
            'shipped' => 'shipped',
            'completed' => 'completed',
            'cancelled' => 'cancelled',
            'expired' => 'expired',
        ]);
        CRUD::field('payment_status')->type('select_from_array')->options([
            'pending' => 'pending',
            'paid' => 'paid',
            'failed' => 'failed',
            'expired' => 'expired',
            'refunded' => 'refunded',
        ]);
        CRUD::field('shipping_status')->type('select_from_array')->options([
            'pending' => 'pending',
            'processing' => 'processing',
            'shipped' => 'shipped',
            'delivered' => 'delivered',
        ]);
        CRUD::field('expires_at')->type('datetime');
        CRUD::field('notes')->type('textarea');
    }

    /**
     * Define what happens when the Update operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-update
     * @return void
     */
    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }

    /** One click: move the order to its next step (paid, packed, sent, done). */
    public function advance(Request $request, int $id): RedirectResponse
    {
        $order = Order::query()->findOrFail($id);

        try {
            $order = app(OrderWorkflow::class)->advance($order, $request->string('from')->toString() ?: null);
            Alert::success("{$order->order_number}: ".OrderWorkflow::stageLabel($order).'.')->flash();
        } catch (OrderWorkflowException|InsufficientStockException $exception) {
            Alert::error($exception->getMessage())->flash();
        }

        return redirect()->back();
    }

    /**
     * Courier and tracking number for an order's shipment (from Process orders).
     * With "advance", also moves the order to its next step (e.g. Mark shipped).
     */
    public function saveShipment(Request $request, int $id): RedirectResponse
    {
        $order = Order::query()->with('shipment')->findOrFail($id);
        $data = $request->validate([
            'courier' => ['nullable', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'advance' => ['nullable', 'boolean'],
            'from' => ['nullable', 'string'],
        ]);

        $workflow = app(OrderWorkflow::class);

        try {
            $workflow->saveShipment($order, $data);

            if ($request->boolean('advance')) {
                $order = $workflow->advance($order->fresh(), $data['from'] ?? null);
                Alert::success("{$order->order_number}: shipment saved · ".OrderWorkflow::stageLabel($order).'.')->flash();
            } else {
                Alert::success("{$order->order_number}: shipment details saved.")->flash();
            }
        } catch (OrderWorkflowException|InsufficientStockException $exception) {
            Alert::error($exception->getMessage())->flash();
        }

        return redirect()->back();
    }

    public function cancel(int $id): RedirectResponse
    {
        $order = Order::query()->findOrFail($id);

        try {
            $order = app(OrderWorkflow::class)->cancel($order, null, Order::CANCELLED_BY_SHOP);
            Alert::success("{$order->order_number} cancelled. Items are back in stock and any points were returned.")->flash();
        } catch (OrderWorkflowException $exception) {
            Alert::error($exception->getMessage())->flash();
        }

        return redirect()->back();
    }

    public function markPaid(int $id): RedirectResponse
    {
        $order = Order::query()->with('payments')->findOrFail($id);
        $latestPayment = $order->payments()->latest('id')->first();

        $payload = [
            'status' => Payment::STATUS_PAID,
            'reference_number' => $latestPayment?->reference_number,
            'provider' => $latestPayment?->provider ?? 'manual_admin',
            'method' => $latestPayment?->method ?? 'gcash',
            'amount' => $latestPayment?->amount ?? (float) $order->total,
            'metadata' => [
                'source' => 'admin_quick_mark_paid',
            ],
        ];

        try {
            app(OrderService::class)->applyPaymentUpdate($order, $payload);
            Alert::success('Order payment marked as paid. Stock finalized and order status updated.')->flash();
        } catch (InsufficientStockException $exception) {
            Alert::error('Unable to mark as paid: ' . $exception->getMessage())->flash();
        } catch (\Throwable $exception) {
            Alert::error('Unable to mark as paid right now. Please try again.')->flash();
        }

        return redirect()->back();
    }
}
