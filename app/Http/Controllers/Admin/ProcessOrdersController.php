<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\InventoryService;
use App\Services\OrderWorkflow;
use App\Services\OrderWorkflowException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;

/**
 * One page to work through orders by stage, ticking several at once.
 */
class ProcessOrdersController extends Controller
{
    public function index(Request $request, InventoryService $inventory): View
    {
        // Close unpaid orders whose payment window passed, even if the scheduler isn't running.
        $inventory->expirePendingOrders();

        $stages = OrderWorkflow::stageTitles();
        $counts = $this->counts();

        $stage = (string) $request->query('stage', '');
        if (! array_key_exists($stage, $stages)) {
            // Open the first stage that has work waiting.
            $stage = collect($counts)->except(OrderWorkflow::STAGE_DONE)->filter()->keys()->first() ?? OrderWorkflow::STAGE_PAYMENT;
        }

        $query = Order::query()
            ->with(['items:id,order_id,product_name,quantity', 'shipment', 'payments' => fn ($q) => $q->latest('id')])
            ->whereIn('status', OrderWorkflow::STAGES[$stage]);

        if ($stage === OrderWorkflow::STAGE_PAYMENT) {
            $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        }

        $orders = $stage === OrderWorkflow::STAGE_DONE
            ? $query->latest('updated_at')->limit(50)->get()
            : $query->oldest('created_at')->get();

        return view('admin.process-orders', [
            'title' => 'Process orders',
            'breadcrumbs' => [
                trans('backpack::crud.admin') => backpack_url('dashboard'),
                'Process orders' => false,
            ],
            'stages' => $stages,
            'stage' => $stage,
            'counts' => $counts,
            'orders' => $orders,
        ]);
    }

    /** 80 mm thermal receipt for one order; opens the print dialog on load. */
    public function receipt(int $id): View
    {
        $order = Order::query()->with(['items', 'shipment'])->findOrFail($id);

        return view('admin.order-receipt', ['order' => $order]);
    }

    /** Move every ticked order one step forward. */
    public function advance(Request $request, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(OrderWorkflow::STAGES))],
            'orders' => ['required', 'array', 'min:1', 'max:200'],
            'orders.*' => ['integer'],
        ], [
            'orders.required' => 'Tick at least one order first.',
        ]);

        $moved = 0;
        $problems = [];

        $orders = Order::query()->whereIn('id', $data['orders'])->oldest('created_at')->get();
        foreach ($orders as $order) {
            if (OrderWorkflow::stageOf($order) !== $data['stage']) {
                $problems[] = "{$order->order_number} is already \"".OrderWorkflow::stageLabel($order).'".';

                continue;
            }

            try {
                $workflow->advance($order, $order->status);
                $moved++;
            } catch (OrderWorkflowException|InsufficientStockException $exception) {
                $problems[] = $exception->getMessage();
            }
        }

        if ($moved > 0) {
            Alert::success("Moved {$moved} ".str('order')->plural($moved).' to the next step.')->flash();
        }
        foreach ($problems as $problem) {
            Alert::warning($problem)->flash();
        }

        return redirect()->route('admin.process-orders', ['stage' => $data['stage']]);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $byStatus = Order::query()
            ->selectRaw('status, count(*) as total')
            ->where(function ($q) {
                // Unpaid orders past their payment window are about to expire; leave them out.
                $q->where('status', '!=', Order::STATUS_PENDING_PAYMENT)
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];
        foreach (OrderWorkflow::STAGES as $stage => $statuses) {
            $counts[$stage] = (int) collect($statuses)->sum(fn ($status) => $byStatus[$status] ?? 0);
        }

        return $counts;
    }
}
