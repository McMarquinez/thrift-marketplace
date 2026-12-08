@extends(backpack_view('blank'))

@php
    $d = \App\Support\AdminDashboard::data();
    $money = fn ($v) => '₱'.number_format((float) $v, 2);
@endphp

@section('header')
    <section class="dash-head">
        <div>
            <p class="dash-eyebrow">{{ now()->format('l, F j') }}</p>
            <h1 class="dash-title">Hi, {{ explode(' ', backpack_user()->name)[0] }} 👋</h1>
            <p class="dash-sub">Here's what's happening at {{ config('store.name') }} today.</p>
        </div>
        <div class="dash-actions">
            <a href="{{ backpack_url('product/create') }}" class="btn btn-primary"><i class="la la-plus me-1"></i> Add product</a>
            <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="la la-external-link-alt me-1"></i> View store</a>
        </div>
    </section>
@endsection

@section('content')
    <div class="row row-cards g-3">
        <div class="col-sm-6 col-xl-3">
            <a href="{{ backpack_url('order') }}" class="card dash-stat dash-stat-warn">
                <div class="card-body">
                    <span class="dash-stat-icon"><i class="la la-hourglass-half"></i></span>
                    <p class="dash-stat-label">Awaiting GCash payment</p>
                    <p class="dash-stat-value">{{ $d['awaitingPayment'] }}</p>
                    <p class="dash-stat-note">Check your GCash, then mark paid</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="{{ backpack_url('order') }}" class="card dash-stat dash-stat-info">
                <div class="card-body">
                    <span class="dash-stat-icon"><i class="la la-box"></i></span>
                    <p class="dash-stat-label">Paid, ready to deliver</p>
                    <p class="dash-stat-value">{{ $d['toFulfill'] }}</p>
                    <p class="dash-stat-note">Pack and coordinate delivery</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="{{ backpack_url('payment') }}" class="card dash-stat dash-stat-ok">
                <div class="card-body">
                    <span class="dash-stat-icon"><i class="la la-wallet"></i></span>
                    <p class="dash-stat-label">Earned this month</p>
                    <p class="dash-stat-value">{{ $money($d['paidThisMonth']) }}</p>
                    <p class="dash-stat-note">{{ $money($d['paidAllTime']) }} all time</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-xl-3">
            <a href="{{ backpack_url('product') }}" class="card dash-stat">
                <div class="card-body">
                    <span class="dash-stat-icon"><i class="la la-cube"></i></span>
                    <p class="dash-stat-label">Live products</p>
                    <p class="dash-stat-value">{{ $d['publishedProducts'] }}</p>
                    <p class="dash-stat-note">{{ $d['soldOut'] }} sold out</p>
                </div>
            </a>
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
                                            <a href="{{ backpack_url('order/'.$order->id.'/show') }}" class="fw-semibold">{{ $order->order_number }}</a>
                                            <div class="text-muted small">{{ $order->created_at?->diffForHumans() }}</div>
                                        </td>
                                        <td>{{ $order->customer_name }}</td>
                                        <td>{{ \App\Support\AdminDashboard::deliveryLabel($order->delivery_method) }}</td>
                                        <td>
                                            <span class="badge bg-{{ \App\Support\AdminDashboard::statusTone($order->status) }}-lt">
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
                    <h3 class="card-title">Running low</h3>
                    <div class="card-actions"><a href="{{ backpack_url('product') }}">Products</a></div>
                </div>
                @if($d['lowStock']->isEmpty())
                    <div class="card-body dash-empty">Everything has 2 or more units available.</div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach($d['lowStock'] as $product)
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
                <div class="card-footer dash-tip">
                    <i class="la la-lightbulb"></i>
                    Tip: set an <strong>Original retail price</strong> on every product so buyers see how much they save.
                </div>
            </div>
        </div>
    </div>
@endsection
