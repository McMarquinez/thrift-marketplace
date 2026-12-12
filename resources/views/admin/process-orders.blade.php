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
    // data-* attributes that fill the shipment modal for one order.
    $shipmentData = fn ($order) => collect([
        'data-action' => route('admin.order.shipment', ['id' => $order->id]),
        'data-order' => $order->order_number,
        'data-from' => $order->status,
        'data-next' => OrderWorkflow::nextStep($order)['label'] ?? '',
        'data-courier' => $order->shipment?->courier ?? '',
        'data-tracking' => $order->shipment?->tracking_number ?? '',
        'data-fee' => number_format((float) ($order->shipment?->shipping_fee ?? $order->shipping_fee), 2, '.', ''),
    ])->map(fn ($v, $k) => $k.'="'.e($v).'"')->join(' ');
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
                  @if ($stage === OrderWorkflow::STAGE_PAYMENT)
                      data-confirm-title="Mark ticked orders as paid?"
                      data-confirm="Only continue if you received the GCash payment for every ticked order. This finalizes stock."
                      data-confirm-ok="Yes, mark paid"
                  @elseif ($stage === OrderWorkflow::STAGE_OUT)
                      data-confirm-title="Mark ticked orders completed?"
                      data-confirm="The customers have their orders, and you collected the cash for any cash-on-delivery or pickup orders."
                      data-confirm-ok="Yes, completed"
                  @endif>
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
                                    <a href="{{ route('admin.order.receipt', ['id' => $order->id]) }}" target="_blank" rel="noopener"
                                       class="small text-nowrap receipt-link" title="Print a receipt for {{ $order->order_number }}">
                                        <i class="la la-print"></i> Print receipt
                                    </a>
                                    @if ($stage === OrderWorkflow::STAGE_PAYMENT && $order->expires_at)
                                        <div class="small text-warning">Holds stock until {{ $order->expires_at->format('g:i A') }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if ($next && $order->status === \App\Models\Order::STATUS_PACKED && $order->delivery_method === 'shipping')
                                        {{-- Courier orders: add the tracking number while marking them shipped. --}}
                                        <button type="button" class="btn btn-sm btn-success shipment-open"
                                                data-bs-toggle="modal" data-bs-target="#shipmentModal" data-advance="1" {!! $shipmentData($order) !!}>
                                            <i class="la {{ $next['icon'] }}"></i> {{ $next['label'] }}
                                        </button>
                                    @elseif ($next)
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
                                        @if ($stage !== OrderWorkflow::STAGE_PAYMENT)
                                            <div class="small mt-1 process-shipment">
                                                @if ($order->shipment && ($order->shipment->courier || $order->shipment->tracking_number))
                                                    <i class="la la-shipping-fast"></i>
                                                    {{ $order->shipment->courier ?: 'Courier' }}@if ($order->shipment->tracking_number) · <span class="text-nowrap">{{ $order->shipment->tracking_number }}</span>@endif
                                                    <a href="#" class="shipment-open ms-1" data-bs-toggle="modal" data-bs-target="#shipmentModal" data-advance="0" {!! $shipmentData($order) !!}>Edit</a>
                                                @else
                                                    <a href="#" class="shipment-open" data-bs-toggle="modal" data-bs-target="#shipmentModal" data-advance="0" {!! $shipmentData($order) !!}><i class="la la-plus"></i> Add courier / tracking</a>
                                                @endif
                                            </div>
                                        @endif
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
                                                <a href="{{ route('admin.payment.proof', $payment->id) }}" class="proof-link"
                                                   data-bs-toggle="modal" data-bs-target="#proofModal"
                                                   data-order="{{ $order->order_number }}"
                                                   data-customer="{{ $order->customer_name }}"
                                                   data-total="{{ $money($order->total) }}"
                                                   data-sent="{{ $money($payment->proof_amount) }}"
                                                   data-mismatch="{{ round((float) $payment->proof_amount, 2) !== round((float) $order->total, 2) ? '1' : '0' }}"
                                                   data-date="{{ $payment->proof_paid_on?->format('M j, Y') }}"
                                                   data-ref="{{ $payment->reference_number }}"><i class="la la-image"></i> View proof</a>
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
                          @if ($stage === OrderWorkflow::STAGE_PAYMENT)
                              data-confirm-title="Mark {{ $order->order_number }} as paid?"
                              data-confirm="Only continue if you received {{ $money($order->total) }} in GCash. This finalizes stock."
                              data-confirm-ok="Yes, mark paid"
                          @elseif (OrderWorkflow::cashDue($order) && OrderWorkflow::nextStep($order)['status'] === \App\Models\Order::STATUS_COMPLETED)
                              data-confirm-title="Cash received?"
                              data-confirm="Confirm you collected {{ $money($order->total) }} in cash for {{ $order->order_number }}."
                              data-confirm-ok="Yes, cash received"
                          @endif>
                        @csrf
                        <input type="hidden" name="from" value="{{ $order->status }}">
                    </form>
                @endif
                @if (OrderWorkflow::canCancel($order))
                    <form id="cancel-{{ $order->id }}" method="POST" action="{{ route('admin.order.cancel', ['id' => $order->id]) }}" class="d-none"
                          data-confirm-title="Cancel {{ $order->order_number }}?"
                          data-confirm="Items go back in stock and any points are returned. This can't be undone."
                          data-confirm-ok="Cancel order"
                          data-confirm-tone="danger">
                        @csrf
                    </form>
                @endif
            @endforeach
        @endif
    </div>
@endsection

@push('after_scripts')
    {{-- GCash proof viewer: "View proof" opens the screenshot here instead of a new tab. --}}
    <div class="modal fade" id="proofModal" tabindex="-1" aria-labelledby="proofModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="proofModalTitle">Payment proof</h5>
                        <div class="small text-muted" id="proofModalCustomer"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row small mb-3">
                        <dt class="col-5 text-muted fw-normal">Order total</dt><dd class="col-7 fw-semibold mb-1" id="proofModalTotal"></dd>
                        <dt class="col-5 text-muted fw-normal">Amount sent</dt><dd class="col-7 fw-semibold mb-1" id="proofModalSent"></dd>
                        <dt class="col-5 text-muted fw-normal">Date paid</dt><dd class="col-7 mb-1" id="proofModalDate"></dd>
                        <dt class="col-5 text-muted fw-normal">Reference no.</dt><dd class="col-7 mb-0" id="proofModalRef"></dd>
                    </dl>
                    <div class="proof-modal-img">
                        <img id="proofModalImg" alt="GCash payment screenshot">
                    </div>
                </div>
                <div class="modal-footer">
                    <a id="proofModalOpen" href="#" target="_blank" rel="noopener" class="btn btn-link me-auto px-0"><i class="la la-external-link-alt"></i> Full size</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endpush

@push('after_scripts')
    {{-- Courier and tracking number for an order's shipment. --}}
    <div class="modal fade" id="shipmentModal" tabindex="-1" aria-labelledby="shipmentModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" id="shipmentForm" action="#">
                @csrf
                <input type="hidden" name="advance" id="shipmentAdvance" value="0">
                <input type="hidden" name="from" id="shipmentFrom" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="shipmentModalTitle">Shipment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="shipmentCourier">Courier</label>
                        <input class="form-control" id="shipmentCourier" name="courier" maxlength="100" list="courierOptions" placeholder="e.g. J&amp;T Express, LBC, Lalamove, our rider">
                        <datalist id="courierOptions">
                            <option value="J&amp;T Express"><option value="LBC"><option value="Ninja Van"><option value="Flash Express">
                            <option value="Lalamove"><option value="Grab Express"><option value="Our rider">
                        </datalist>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="shipmentTracking">Tracking number</label>
                        <input class="form-control" id="shipmentTracking" name="tracking_number" maxlength="100" autocomplete="off">
                        <div class="form-hint">Customers see it when they track their order.</div>
                    </div>
                    <div>
                        <label class="form-label" for="shipmentFee">Shipping cost (PHP)</label>
                        <input class="form-control" id="shipmentFee" name="shipping_fee" type="number" step="0.01" min="0">
                        <div class="form-hint">What you paid the courier. Starts at the fee the customer paid.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary me-auto" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-outline-primary" id="shipmentSaveOnly">Save</button>
                    <button type="submit" class="btn btn-success" id="shipmentSaveAdvance"><i class="la la-truck me-1"></i> <span>Save &amp; mark shipped</span></button>
                </div>
            </form>
        </div>
    </div>
    <script>
        (() => {
            const modal = document.getElementById('shipmentModal');
            const form = document.getElementById('shipmentForm');
            if (!modal || !form) return;
            const $ = (id) => document.getElementById(id);

            document.addEventListener('click', (event) => {
                const opener = event.target.closest('.shipment-open');
                if (!opener) return;
                event.preventDefault();
                const d = opener.dataset;
                form.action = d.action;
                $('shipmentModalTitle').textContent = `Shipment · ${d.order}`;
                $('shipmentCourier').value = d.courier || '';
                $('shipmentTracking').value = d.tracking || '';
                $('shipmentFee').value = d.fee || '';
                $('shipmentFrom').value = d.from || '';
                const advance = d.advance === '1';
                $('shipmentSaveAdvance').hidden = !advance;
                $('shipmentSaveAdvance').querySelector('span').textContent = `Save & ${(d.next || 'continue').toLowerCase()}`;
                $('shipmentSaveOnly').className = advance ? 'btn btn-outline-primary' : 'btn btn-primary';
                if (!modal.classList.contains('show') && window.bootstrap?.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modal).show();
                }
                setTimeout(() => $(advance ? 'shipmentTracking' : 'shipmentCourier').focus(), 200);
            });

            // Which button sent the form decides whether the order also moves on.
            form.addEventListener('submit', (event) => {
                $('shipmentAdvance').value = event.submitter?.id === 'shipmentSaveAdvance' ? '1' : '0';
            });
        })();
    </script>
@endpush

@push('after_styles')
    <style>
        .proof-modal-img { background: var(--tblr-bg-surface-secondary, #f6f8fb); border-radius: 8px; text-align: center; }
        .proof-modal-img img { max-width: 100%; max-height: 65vh; object-fit: contain; display: inline-block; }
    </style>
@endpush

@push('after_scripts')
    <script>
        (() => {
            const modal = document.getElementById('proofModal');
            if (!modal) return;
            const set = (id, text) => { document.getElementById(id).textContent = text || '—'; };

            // Fill the modal from the link that opened it.
            document.addEventListener('click', (event) => {
                const link = event.target.closest('.proof-link');
                if (!link) return;
                event.preventDefault();
                const d = link.dataset;
                document.getElementById('proofModalTitle').textContent = `Payment proof · ${d.order}`;
                set('proofModalCustomer', d.customer);
                set('proofModalTotal', d.total);
                set('proofModalSent', d.sent);
                document.getElementById('proofModalSent').classList.toggle('text-danger', d.mismatch === '1');
                set('proofModalDate', d.date);
                set('proofModalRef', d.ref);
                const img = document.getElementById('proofModalImg');
                img.src = link.href;
                document.getElementById('proofModalOpen').href = link.href;

                // Bootstrap's data-bs-toggle normally opens it; open it ourselves if not.
                if (!modal.classList.contains('show') && window.bootstrap?.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modal).show();
                }
            });

            // Don't keep the last screenshot around once closed.
            modal.addEventListener('hidden.bs.modal', () => { document.getElementById('proofModalImg').removeAttribute('src'); });
        })();
    </script>
@endpush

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
