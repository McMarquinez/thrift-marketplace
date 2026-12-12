@extends(backpack_view('blank'))

@php
    use App\Support\AdminDashboard;

    $d = AdminDashboard::data(request('range'));
    $cur = $d['current'];
    $prev = $d['previous'];
    $money = fn ($v) => '₱'.number_format((float) $v, 2);
    $short = fn ($v) => AdminDashboard::compactMoney((float) $v);
    $pct = fn (?float $v) => $v === null ? '—' : round($v * 100).'%';

    // Up is good for every tile on this row.
    $delta = function (?float $change) {
        if ($change === null) {
            return ['class' => 'is-flat', 'icon' => 'la-minus', 'text' => 'New'];
        }
        $rounded = (int) round($change * 100);
        if ($rounded === 0) {
            return ['class' => 'is-flat', 'icon' => 'la-minus', 'text' => '0%'];
        }

        return $rounded > 0
            ? ['class' => 'is-up', 'icon' => 'la-arrow-up', 'text' => $rounded.'%']
            : ['class' => 'is-down', 'icon' => 'la-arrow-down', 'text' => abs($rounded).'%'];
    };

    // Chart scale: round the top up to a tidy number so gridlines read cleanly.
    $chartMax = (function (float $max) {
        if ($max <= 0) {
            return 1000.0;
        }
        $step = 10 ** floor(log10($max));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($max <= $m * $step) {
                return $m * $step;
            }
        }

        return 10 * $step;
    })($d['chart']['max']);
    $dayCount = count($d['chart']['days']);
    $labelEvery = $dayCount <= 14 ? 1 : 5;

    $stageLinks = [
        ['stage' => 'payment', 'count' => $d['now']['awaitingPayment'], 'label' => 'Awaiting payment', 'hint' => 'Check GCash, then mark paid', 'icon' => 'la-hourglass-half', 'tone' => 'warn'],
        ['stage' => 'pack', 'count' => $d['now']['toPack'], 'label' => 'To pack', 'hint' => 'Paid and waiting for you', 'icon' => 'la-box', 'tone' => 'info'],
        ['stage' => 'send', 'count' => $d['now']['toSend'], 'label' => 'To send or hand over', 'hint' => 'Packed, not out yet', 'icon' => 'la-shipping-fast', 'tone' => 'info'],
        ['stage' => 'out', 'count' => $d['now']['outForDelivery'], 'label' => 'Out for delivery', 'hint' => 'Mark delivered when received', 'icon' => 'la-route', 'tone' => 'ok'],
    ];
    $f = $d['funnel'];
    $inv = $d['inventory'];
@endphp

@section('header')
    <section class="dash-head">
        <div>
            <p class="dash-eyebrow">{{ now()->format('l, F j') }}</p>
            <h1 class="dash-title">Hi, {{ explode(' ', backpack_user()->name)[0] }} 👋</h1>
            <p class="dash-sub">Here's how {{ config('store.name') }} is doing.</p>
        </div>
        <div class="dash-actions">
            <a href="{{ route('admin.process-orders') }}" class="btn btn-primary"><i class="la la-clipboard-check me-1"></i> Process orders</a>
            <a href="{{ backpack_url('product/create') }}" class="btn btn-outline-secondary"><i class="la la-plus me-1"></i> Add product</a>
            <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="la la-external-link-alt me-1"></i> View store</a>
        </div>
    </section>
@endsection

@section('content')
    {{-- Needs you now: orders waiting on the admin, whatever the date range. --}}
    <h2 class="dash-section">Needs you now</h2>
    <div class="row row-cards g-3">
        @foreach($stageLinks as $s)
            <div class="col-6 col-xl-3">
                <a href="{{ route('admin.process-orders', ['stage' => $s['stage']]) }}"
                   class="card dash-stat dash-stat-{{ $s['tone'] }} {{ $s['count'] === 0 ? 'is-clear' : '' }}">
                    <div class="card-body">
                        <span class="dash-stat-icon"><i class="la {{ $s['icon'] }}"></i></span>
                        <p class="dash-stat-label">{{ $s['label'] }}</p>
                        <p class="dash-stat-value">{{ $s['count'] }}</p>
                        <p class="dash-stat-note">{{ $s['count'] === 0 ? 'All clear' : $s['hint'] }}</p>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    {{-- Performance for the chosen range, compared with the one before it. --}}
    <div class="dash-perf-head">
        <div>
            <h2 class="dash-section mb-0">Performance</h2>
            <p class="dash-compare">Paid orders only · compared with the {{ $d['period']['compare'] }}</p>
        </div>
        <nav class="dash-range" aria-label="Date range">
            @foreach(AdminDashboard::RANGES as $key => $label)
                <a href="{{ backpack_url('dashboard').'?range='.$key }}"
                   class="{{ $d['range'] === $key ? 'active' : '' }}"
                   @if($d['range'] === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @php
        $tiles = [
            ['label' => 'Net sales', 'value' => $short($cur['sales']), 'full' => $money($cur['sales']), 'delta' => $d['deltas']['sales'], 'prev' => $short($prev['sales'])],
            ['label' => 'Paid orders', 'value' => number_format($cur['orders']), 'full' => $cur['itemsSold'].' '.Str::plural('item', $cur['itemsSold']).' sold', 'delta' => $d['deltas']['orders'], 'prev' => number_format($prev['orders'])],
            ['label' => 'Average order', 'value' => $short($cur['aov']), 'full' => $money($cur['aov']), 'delta' => $d['deltas']['aov'], 'prev' => $short($prev['aov'])],
            [
                'label' => 'Gross profit',
                'value' => $cur['profit'] === null ? '—' : $short($cur['profit']),
                'full' => $cur['profit'] === null
                    ? 'Add a cost to your products to see profit'
                    : $pct($cur['margin']).' margin',
                'delta' => $d['deltas']['profit'],
                'prev' => $prev['profit'] === null ? '—' : $short($prev['profit']),
            ],
        ];
    @endphp
    <div class="row row-cards g-3">
        @foreach($tiles as $t)
            @php $chg = $delta($t['delta']); @endphp
            <div class="col-6 col-xl-3">
                <div class="card dash-kpi">
                    <div class="card-body">
                        <p class="dash-stat-label">{{ $t['label'] }}</p>
                        <div class="dash-kpi-row">
                            <p class="dash-stat-value" title="{{ $t['full'] }}">{{ $t['value'] }}</p>
                            <span class="dash-delta {{ $chg['class'] }}" title="{{ $chg['text'] === 'New' ? 'Nothing to compare with' : 'vs '.$d['period']['compare'] }}">
                                <i class="la {{ $chg['icon'] }}"></i>{{ $chg['text'] }}
                            </span>
                        </div>
                        <p class="dash-stat-note">{{ $t['full'] }}</p>
                        <p class="dash-stat-note dash-prev">Before: {{ $t['prev'] }}</p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    @if($cur['profit'] !== null && $cur['itemsWithoutCost'] > 0)
        <p class="dash-footnote"><i class="la la-info-circle"></i>
            Profit leaves out {{ $cur['itemsWithoutCost'] }} {{ Str::plural('item', $cur['itemsWithoutCost']) }} sold with no cost set. Add a <strong>Cost</strong> on those products for a full figure.</p>
    @endif

    <div class="row g-3 mt-1">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header">
                    <h3 class="card-title">Daily sales</h3>
                    <div class="card-actions text-muted small">
                        {{ $d['chart']['days'][0]['label'] ?? '' }} – {{ end($d['chart']['days'])['label'] ?? '' }}
                    </div>
                </div>
                <div class="card-body">
                    <div class="dash-chart" data-chart>
                        <div class="dash-chart-grid" aria-hidden="true">
                            @foreach([1, 0.5, 0] as $g)
                                <div class="dash-chart-gridline" style="bottom: {{ $g * 100 }}%"><span>{{ $short($chartMax * $g) }}</span></div>
                            @endforeach
                        </div>
                        <div class="dash-chart-bars" style="--days: {{ $dayCount }}">
                            @foreach($d['chart']['days'] as $i => $day)
                                <div class="dash-chart-col {{ $day['current'] ? '' : 'is-before' }}"
                                     tabindex="0"
                                     data-label="{{ $day['label'] }}"
                                     data-value="{{ $money($day['sales']) }}"
                                     data-orders="{{ $day['orders'] }} {{ Str::plural('order', $day['orders']) }}"
                                     aria-label="{{ $day['label'] }}: {{ $money($day['sales']) }}, {{ $day['orders'] }} {{ Str::plural('order', $day['orders']) }}">
                                    <div class="dash-chart-bar" style="height: {{ $day['sales'] > 0 ? max(1.5, $day['sales'] / $chartMax * 100) : 0 }}%"></div>
                                    <span class="dash-chart-x">{{ ($i % $labelEvery === 0 || $i === $dayCount - 1) ? $day['short'] : '' }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="dash-chart-tip" role="status" hidden></div>
                    </div>
                    @if($d['range'] === 'today')
                        <p class="dash-footnote mb-0">Showing the last 7 days for context. Today is the last bar.</p>
                    @endif
                    <details class="dash-table-toggle">
                        <summary>Show as table</summary>
                        <table class="table table-sm mb-0 mt-2">
                            <thead><tr><th>Day</th><th class="text-end">Orders</th><th class="text-end">Sales</th></tr></thead>
                            <tbody>
                                @foreach(array_reverse($d['chart']['days']) as $day)
                                    <tr><td>{{ $day['label'] }}</td><td class="text-end">{{ $day['orders'] }}</td><td class="text-end">{{ $money($day['sales']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h3 class="card-title">Order health</h3></div>
                <div class="card-body">
                    <p class="dash-stat-label">Orders that got paid</p>
                    <div class="dash-kpi-row">
                        <p class="dash-stat-value">{{ $pct($f['paymentRate']) }}</p>
                        <span class="text-muted small">{{ $f['paid'] }} of {{ $f['placed'] - $f['waiting'] }} placed</span>
                    </div>
                    <div class="dash-meter" role="img" aria-label="{{ $pct($f['paymentRate']) }} of orders got paid">
                        <span style="width: {{ ($f['paymentRate'] ?? 0) * 100 }}%"></span>
                    </div>
                    <p class="dash-stat-note">Unpaid orders tie up stock until they expire.</p>

                    <dl class="dash-facts">
                        <div><dt>Orders placed</dt><dd>{{ $f['placed'] }}</dd></div>
                        <div><dt>Still waiting for payment</dt><dd>{{ $f['waiting'] }}</dd></div>
                        <div><dt>Payment window expired</dt><dd class="{{ $f['expired'] > 0 ? 'text-warning' : '' }}">{{ $f['expired'] }}</dd></div>
                        <div><dt>Cancelled</dt><dd class="{{ $f['cancelled'] > 0 ? 'text-danger' : '' }}">{{ $f['cancelled'] }}</dd></div>
                        <div><dt>Returning buyers</dt><dd>{{ $cur['returningBuyers'] }} of {{ $cur['buyers'] }}</dd></div>
                        <div><dt>Discounts and points given</dt><dd>{{ $money($cur['discounts']) }}</dd></div>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h3 class="card-title">Best sellers</h3><div class="card-actions text-muted small">{{ $d['period']['label'] }}</div></div>
                @if($d['topProducts']->isEmpty())
                    <div class="card-body dash-empty">No sales in this range yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table mb-0 dash-num-table">
                            <thead><tr><th>Product</th><th class="text-end">Sold</th><th class="text-end">Sales</th></tr></thead>
                            <tbody>
                                @foreach($d['topProducts'] as $p)
                                    <tr>
                                        <td class="text-truncate" style="max-width: 18rem">
                                            <a href="{{ backpack_url('product/'.$p['id'].'/edit') }}">{{ $p['name'] }}</a>
                                        </td>
                                        <td class="text-end">{{ $p['quantity'] }}</td>
                                        <td class="text-end fw-semibold">{{ $money($p['sales']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h3 class="card-title">Sales by category</h3><div class="card-actions text-muted small">{{ $d['period']['label'] }}</div></div>
                @if($d['categories']->isEmpty())
                    <div class="card-body dash-empty">No sales in this range yet.</div>
                @else
                    @php $catMax = max(1, $d['categories']->max('sales')); $catTotal = max(1, $d['categories']->sum('sales')); @endphp
                    <div class="card-body">
                        <ul class="dash-hbars">
                            @foreach($d['categories']->take(6) as $c)
                                <li>
                                    <div class="dash-hbar-text">
                                        <span class="text-truncate">{{ $c['name'] }}</span>
                                        <span><strong>{{ $money($c['sales']) }}</strong> <span class="text-muted">· {{ round($c['sales'] / $catTotal * 100) }}%</span></span>
                                    </div>
                                    <div class="dash-hbar-track"><span style="width: {{ $c['sales'] / $catMax * 100 }}%"></span></div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header">
                    <h3 class="card-title">Recent orders</h3>
                    <div class="card-actions"><a href="{{ backpack_url('order') }}">View all</a></div>
                </div>
                @if($d['recentOrders']->isEmpty())
                    <div class="card-body dash-empty">No orders yet. Share the store link with your neighbors!</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table mb-0">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th>Delivery</th>
                                    <th>Status</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($d['recentOrders'] as $order)
                                    <tr>
                                        <td>
                                            <a href="{{ backpack_url('order/'.$order->id.'/show') }}" class="fw-semibold text-nowrap">{{ $order->order_number }}</a>
                                            <div class="text-muted small">{{ $order->created_at?->diffForHumans() }}</div>
                                        </td>
                                        <td>{{ $order->customer_name }}</td>
                                        <td>{{ AdminDashboard::deliveryLabel($order->delivery_method) }}</td>
                                        <td>
                                            <span class="badge bg-{{ AdminDashboard::statusTone($order->status) }}-lt">
                                                {{ ucfirst(str_replace('_', ' ', $order->status)) }}
                                            </span>
                                        </td>
                                        <td class="text-end fw-semibold">{{ $money($order->total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header">
                    <h3 class="card-title">Inventory</h3>
                    <div class="card-actions"><a href="{{ backpack_url('product') }}">Products</a></div>
                </div>
                <div class="card-body pb-2">
                    <dl class="dash-facts mt-0">
                        <div><dt>Stock value (at selling price)</dt><dd>{{ $money($inv['retailValue']) }}</dd></div>
                        <div><dt>Live products in stock</dt><dd>{{ $inv['inStock'] }} <span class="text-muted">· {{ $inv['units'] }} {{ Str::plural('unit', $inv['units']) }}</span></dd></div>
                        <div><dt>Sold out (still listed)</dt><dd>{{ $inv['soldOut'] }}</dd></div>
                        <div>
                            <dt title="Listed over {{ AdminDashboard::SLOW_MOVER_DAYS }} days with no sale in that time">No sale in {{ AdminDashboard::SLOW_MOVER_DAYS }}+ days</dt>
                            <dd class="{{ $inv['slowMovers'] > 0 ? 'text-warning' : '' }}">{{ $inv['slowMovers'] }} @if($inv['slowMovers'] > 0)<span class="text-muted">· {{ $short($inv['slowMoverValue']) }}</span>@endif</dd>
                        </div>
                        @if(\App\Support\Store::loyaltyEnabled() || $inv['pointsOutstanding'] > 0)
                            <div><dt>Unspent customer points</dt><dd>{{ \App\Support\Store::points($inv['pointsOutstanding']) }} <span class="text-muted">· {{ $money($inv['pointsValue']) }}</span></dd></div>
                        @endif
                    </dl>
                </div>
                <div class="card-header border-top"><h3 class="card-title">Running low</h3></div>
                @if($inv['lowStock']->isEmpty())
                    <div class="card-body dash-empty py-3">Everything has 2 or more units available.</div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach($inv['lowStock'] as $product)
                            @php $available = $product->getAvailableQuantityForAdmin(); @endphp
                            <a href="{{ backpack_url('product/'.$product->id.'/edit') }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span class="text-truncate me-2">{{ $product->name }}</span>
                                <span class="badge {{ $available <= 0 ? 'bg-secondary-lt' : 'bg-warning-lt' }}">
                                    {{ $available <= 0 ? 'Sold out' : $available.' left' }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('after_scripts')
<script>
    document.querySelectorAll('[data-chart]').forEach(function (chart) {
        var tip = chart.querySelector('.dash-chart-tip');

        function show(col) {
            tip.replaceChildren();
            var value = document.createElement('strong');
            value.textContent = col.dataset.value;
            var meta = document.createElement('span');
            meta.textContent = col.dataset.label + ' · ' + col.dataset.orders;
            tip.append(value, meta);
            tip.hidden = false;

            var box = chart.getBoundingClientRect();
            var c = col.getBoundingClientRect();
            var x = c.left - box.left + c.width / 2;
            x = Math.max(tip.offsetWidth / 2, Math.min(box.width - tip.offsetWidth / 2, x));
            tip.style.left = x + 'px';
        }

        chart.querySelectorAll('.dash-chart-col').forEach(function (col) {
            col.addEventListener('pointerenter', function () { show(col); });
            col.addEventListener('focus', function () { show(col); });
        });
        chart.addEventListener('pointerleave', function () { tip.hidden = true; });
        chart.addEventListener('focusout', function (e) {
            if (!chart.contains(e.relatedTarget)) tip.hidden = true;
        });
    });
</script>
@endpush
