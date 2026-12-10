@extends(backpack_view('blank'))

@php
    use App\Services\OrderWorkflow;
    use App\Support\AdminDashboard;

    $money = fn ($v) => '₱'.number_format((float) $v, 2);
    $bulkLabels = [
        OrderWorkflow::STAGE_PAYMENT => ['Mark selected as paid', 'la-check'],
        OrderWorkflow::STAGE_PACK => ['Mark selected as packed', 'la-box'],
        OrderWorkflow::STAGE_SEND => ['Send out / ready for pickup', 'la-truck'],
        OrderWorkflow::STAGE_OUT => ['Mark selected as completed', 'la-flag-checkered'],
    ];
    $tips = [
        OrderWorkflow::STAGE_PAYMENT => 'GCash orders. Open each payment screenshot and check it against your GCash app, then mark the ones you received as paid.',
        OrderWorkflow::STAGE_PACK => 'Paid, or cash on delivery / pickup. Pack the items, then mark them packed.',
        OrderWorkflow::STAGE_SEND => 'Packed. Send them out, or let pickup customers know their order is ready.',
        OrderWorkflow::STAGE_OUT => 'On the way or waiting for pickup. Mark them completed once the customer has them (and you have the cash for COD orders).',
        OrderWorkflow::STAGE_DONE => 'The 50 most recently completed orders.',
    ];
@endphp

@section('header')
    <section class="dash-head">
        <div>
            <h1 class="dash-title">Process orders</h1>
            <p class="dash-sub">Work through orders one stage at a time. Tick several to move them together.</p>
        </div>
        <div class="dash-actions">
            <a href="{{ backpack_url('order') }}" class="btn btn-outline-secondary"><i class="la la-list me-1"></i> All orders</a>
        </div>
    </section>
@endsection

@section('content')
    <ul class="nav nav-pills process-tabs mb-3" role="tablist">
        @foreach ($stages as $key => $stageTitle)
            <li class="nav-item">
                <a class="nav-link {{ $key === $stage ? 'active' : '' }}" href="{{ route('admin.process-orders', ['stage' => $key]) }}"
                   @if ($key === $stage) aria-current="page" @endif>
                    {{ $stageTitle }}
                    @if ($key !== OrderWorkflow::STAGE_DONE)
                        <span class="badge {{ $counts[$key] > 0 ? 'bg-primary text-white' : 'bg-secondary-lt' }} ms-1">{{ $counts[$key] }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-header process-head">
            <p class="text-muted mb-0"><i class="la la-info-circle"></i> {{ $tips[$stage] }}</p>
            @isset($bulkLabels[$stage])
                <button type="submit" form="bulkForm" class="btn btn-success" id="bulkButton" disabled>
                    <i class="la {{ $bulkLabels[$stage][1] }} me-1"></i> {{ $bulkLabels[$stage][0] }}
                    <span class="badge bg-white text-success ms-1" id="bulkCount">0</span>
                </button>
            @endisset
        </div>

        @if ($orders->isEmpty())
            <div class="card-body dash-empty">Nothing here right now. 🎉</div>
        @else
            <form id="bulkForm" method="POST" action="{{ route('admin.process-orders.advance') }}"
                  @if ($stage === OrderWorkflow::STAGE_PAYMENT) onsubmit="return confirm('Confirm you received GCash payment for every ticked order? This finalizes stock.');" @endif>
                @csrf
                <input type="hidden" name="stage" value="{{ $stage }}">
            </form>

            <div class="table-responsive">
                <table class="table table-vcenter card-table mb-0 process-table">
                    <thead>
                        <tr>
                            @isset($bulkLabels[$stage])
                                <th class="w-1"><input type="checkbox" class="form-check-input" id="selectAll" aria-label="Select all orders"></th>
                            @endisset
                            <th>Order</th>
                            <th>Next step</th>
                            <th>Customer</th>
                            <th>Delivery</th>
                            <th>Items</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            @php $next = OrderWorkflow::nextStep($order); @endphp
                            <tr>
                                @isset($bulkLabels[$stage])
                                    <td><input type="checkbox" class="form-check-input order-check" name="orders[]" value="{{ $order->id }}" form="bulkForm" aria-label="Select {{ $order->order_number }}"></td>
                                @endisset
                                <td>
                                    <a href="{{ backpack_url('order/'.$order->id.'/show') }}" class="fw-semibold text-nowrap">{{ $order->order_number }}</a>
                                    <div class="text-muted small">{{ $order->created_at?->diffForHumans() }}</div>
                                    @if ($stage === OrderWorkflow::STAGE_PAYMENT && $order->expires_at)
                                        <div class="small text-warning">Holds stock until {{ $order->expires_at->format('g:i A') }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if ($next)
                                        <button type="submit" form="next-{{ $order->id }}" class="btn btn-sm btn-success">
                                            <i class="la {{ $next['icon'] }}"></i> {{ $next['label'] }}
                                        </button>
                                    @else
                                        <span class="text-muted small">{{ OrderWorkflow::stageLabel($order) }}</span>
                                    @endif
                                    @if (OrderWorkflow::canCancel($order))
                                        <button type="submit" form="cancel-{{ $order->id }}" class="btn btn-sm btn-link text-danger px-1" title="Cancel order">
                                            <i class="la la-times"></i><span class="visually-hidden">Cancel {{ $order->order_number }}</span>
                                        </button>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $order->customer_name }}</div>
                                    @if ($order->customer_phone)
                                        <a class="small" href="tel:{{ preg_replace('/[^0-9+]/', '', $order->customer_phone) }}">{{ $order->customer_phone }}</a>
                                    @endif
                                    @if ($order->notes)
                                        <div class="small text-muted process-notes" title="{{ $order->notes }}"><i class="la la-sticky-note"></i> {{ \Illuminate\Support\Str::limit($order->notes, 80) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-{{ $order->delivery_method === 'pickup' ? 'purple' : ($order->delivery_method === 'shipping' ? 'orange' : 'teal') }}-lt">{{ AdminDashboard::deliveryLabel($order->delivery_method) }}</span>
                                    @if ($order->delivery_method !== 'pickup')
                                        <div class="small text-muted process-address">{{ \Illuminate\Support\Str::limit($order->shipping_address, 70) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <ul class="list-unstyled mb-0 small">
                                        @foreach ($order->items as $item)
                                            <li>{{ $item->product_name }} <span class="text-muted">× {{ $item->quantity }}</span></li>
                                        @endforeach
                                    </ul>
                                </td>
                                <td class="text-end">
                                    <div class="fw-semibold">{{ $money($order->total) }}</div>
                                    @php $payment = $order->payments->first(); @endphp
                                    <div class="small">
                                        <span class="badge bg-{{ $order->payment_method === 'cod' ? 'green' : 'blue' }}-lt">{{ \App\Support\Store::paymentLabel($order->payment_method, $order->delivery_method) }}</span>
                                        @if ($order->payment_method === 'cod' && $order->payment_status === 'paid')
                                            <span class="text-success">paid</span>
                                        @endif
                                    </div>
                                    @if ($stage === OrderWorkflow::STAGE_PAYMENT)
                                        @if ($payment?->proof_path)
                                            <div class="small mt-1">
                                                <a href="{{ route('admin.payment.proof', $payment->id) }}" target="_blank" rel="noopener"><i class="la la-image"></i> View proof</a>
                                            </div>
                                            <div class="small {{ round((float) $payment->proof_amount, 2) !== round((float) $order->total, 2) ? 'text-danger fw-semibold' : 'text-muted' }}">
                                                Sent {{ $money($payment->proof_amount) }} · {{ $payment->proof_paid_on?->format('M j') }}
                                            </div>
                                            @if ($payment->reference_number)
                                                <div class="small text-muted text-nowrap">Ref {{ $payment->reference_number }}</div>
                                            @endif
                                        @else
                                            <div class="small text-muted mt-1">No proof yet</div>
                                        @endif
                                    @endif
                                    @if ((float) $order->discount_amount > 0 || (float) $order->points_discount > 0)
                                        <div class="small text-muted">after {{ $money((float) $order->discount_amount + (float) $order->points_discount) }} off</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Row forms live outside the table so they don't nest in the bulk form. --}}
            @foreach ($orders as $order)
                @if (OrderWorkflow::nextStep($order))
                    <form id="next-{{ $order->id }}" method="POST" action="{{ route('admin.order.advance', ['id' => $order->id]) }}" class="d-none"
                          @if ($stage === OrderWorkflow::STAGE_PAYMENT) onsubmit="return confirm(@js('Confirm you received the GCash payment for '.$order->order_number.'?'));" @endif>
                        @csrf
                        <input type="hidden" name="from" value="{{ $order->status }}">
                    </form>
                @endif
                @if (OrderWorkflow::canCancel($order))
                    <form id="cancel-{{ $order->id }}" method="POST" action="{{ route('admin.order.cancel', ['id' => $order->id]) }}" class="d-none"
                          onsubmit="return confirm(@js('Cancel '.$order->order_number.'? Items go back in stock and any points are returned.'));">
                        @csrf
                    </form>
                @endif
            @endforeach
        @endif
    </div>
@endsection

@push('after_scripts')
    <script>
        (() => {
            const checks = Array.from(document.querySelectorAll('.order-check'));
            const all = document.getElementById('selectAll');
            const button = document.getElementById('bulkButton');
            const count = document.getElementById('bulkCount');
            if (!button) return;

            const update = () => {
                const n = checks.filter((c) => c.checked).length;
                count.textContent = String(n);
                button.disabled = n === 0;
                if (all) {
                    all.checked = n > 0 && n === checks.length;
                    all.indeterminate = n > 0 && n < checks.length;
                }
            };

            checks.forEach((c) => c.addEventListener('change', update));
            all?.addEventListener('change', () => {
                checks.forEach((c) => { c.checked = all.checked; });
                update();
            });
            update();
        })();
    </script>
@endpush
