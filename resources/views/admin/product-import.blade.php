@extends(backpack_view('blank'))

@php
    $show = function ($value) {
        if ($value === null || $value === '') return '—';
        return \Illuminate\Support\Str::limit((string) $value, 60);
    };
    $badge = [
        'create' => ['New', 'bg-green-lt'],
        'update' => ['Update', 'bg-blue-lt'],
        'unchanged' => ['No change', 'bg-secondary-lt'],
        'error' => ['Problem', 'bg-red-lt'],
    ];
@endphp

@section('header')
    <section class="dash-head">
        <div>
            <h1 class="dash-title">Import products</h1>
            <p class="dash-sub">Add or update many products at once from a spreadsheet (Excel or Google Sheets, saved as CSV).</p>
        </div>
        <div class="dash-actions">
            <a href="{{ backpack_url('product/import/template') }}" class="btn btn-outline-secondary"><i class="la la-file-alt me-1"></i> Download template</a>
            <a href="{{ backpack_url('product/export') }}" class="btn btn-outline-secondary"><i class="la la-download me-1"></i> Export all products</a>
            <a href="{{ backpack_url('product') }}" class="btn btn-outline-secondary"><i class="la la-cube me-1"></i> Products</a>
        </div>
    </section>
@endsection

@section('content')
<div class="row g-3 product-import-page">
    @if ($plan === null)
        <div class="col-lg-7">
            <form method="POST" action="{{ backpack_url('product/import') }}" enctype="multipart/form-data" class="card">
                @csrf
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">{{ $errors->first() }}</div>
                    @endif

                    <ol class="pi-steps">
                        <li><a href="{{ backpack_url('product/import/template') }}">Download the template</a>, or <a href="{{ backpack_url('product/export') }}">export your products</a> to edit them.</li>
                        <li>Fill it in with Excel or Google Sheets. One product per row.</li>
                        <li>Save it as CSV (Excel: <em>File → Save As → CSV UTF-8</em>. Google Sheets: <em>File → Download → CSV</em>) and upload it here.</li>
                    </ol>

                    <div class="mb-3">
                        <label class="form-label" for="piFile">Spreadsheet file (.csv)</label>
                        <input id="piFile" type="file" name="file" accept=".csv,text/csv" class="form-control" required>
                    </div>

                    <label class="form-check">
                        <input type="checkbox" class="form-check-input" name="create_missing" value="1" @checked(old('create_missing', $createMissing))>
                        <span class="form-check-label">Create missing categories and brands</span>
                        <span class="form-hint">Otherwise a row with an unknown category or brand is flagged so you can fix the spelling.</span>
                    </label>
                </div>
                <div class="card-footer d-flex align-items-center gap-2">
                    <button type="submit" class="btn btn-primary"><i class="la la-search me-1"></i> Check file</button>
                    <span class="text-muted small">Nothing is saved yet. You'll see a preview first.</span>
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <p class="form-label mb-2">How rows are matched</p>
                    <ul class="small text-muted pi-rules">
                        <li>A row whose <strong>sku</strong> already exists <strong>updates</strong> that product. A new SKU <strong>adds</strong> a product.</li>
                        <li>When updating, a <strong>blank cell keeps</strong> the current value. Columns you leave out are not touched.</li>
                        <li>New products need a name, price and category. They start as <strong>draft</strong> with 1 in stock unless you say otherwise.</li>
                        <li>Photos aren't in the spreadsheet. Add them in each product's form before publishing.</li>
                        <li>Up to {{ number_format($maxRows) }} rows per file.</li>
                    </ul>
                    <p class="form-label mb-2 mt-3">Columns</p>
                    <dl class="pi-columns small">
                        @foreach ($columns as $column => $help)
                            <dt><code>{{ $column }}</code></dt>
                            <dd class="text-muted">{{ $help }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>
    @else
        @php($counts = $plan['counts'])
        @php($blocked = $plan['errors'] !== [] || $counts['error'] > 0)
        @php($toChange = $counts['create'] + $counts['update'])

        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="me-auto">
                            <div class="text-muted small">Checked</div>
                            <strong>{{ $filename }}</strong>
                        </div>
                        <div class="pi-count"><span class="pi-count-num text-green">{{ $counts['create'] }}</span> new</div>
                        <div class="pi-count"><span class="pi-count-num text-blue">{{ $counts['update'] }}</span> to update</div>
                        <div class="pi-count"><span class="pi-count-num text-muted">{{ $counts['unchanged'] }}</span> no change</div>
                        <div class="pi-count"><span class="pi-count-num {{ $counts['error'] ? 'text-red' : 'text-muted' }}">{{ $counts['error'] }}</span> with problems</div>
                    </div>

                    @foreach ($plan['errors'] as $error)
                        <div class="alert alert-danger mt-3 mb-0">{{ $error }}</div>
                    @endforeach

                    @if ($counts['error'] > 0)
                        <div class="alert alert-warning mt-3 mb-0">
                            Fix the rows marked <strong>Problem</strong> in your spreadsheet, then upload it again. Nothing is imported until every row is OK.
                        </div>
                    @endif

                    @if ($plan['newCategories'] || $plan['newBrands'])
                        <div class="alert alert-info mt-3 mb-0">
                            @if ($plan['newCategories'])
                                Will create {{ count($plan['newCategories']) === 1 ? 'category' : 'categories' }}: <strong>{{ implode(', ', $plan['newCategories']) }}</strong>.
                            @endif
                            @if ($plan['newBrands'])
                                Will create {{ count($plan['newBrands']) === 1 ? 'brand' : 'brands' }}: <strong>{{ implode(', ', $plan['newBrands']) }}</strong>.
                            @endif
                            Check the spelling: a typo makes a new one.
                        </div>
                    @endif

                    @if ($plan['ignoredColumns'])
                        <p class="text-muted small mt-3 mb-0">Ignored columns (not something the import knows): {{ implode(', ', $plan['ignoredColumns']) }}.</p>
                    @endif
                </div>
                <div class="card-footer d-flex flex-wrap align-items-center gap-2">
                    <form method="POST" action="{{ backpack_url('product/import/confirm') }}"
                          data-confirm-title="Import now?"
                          data-confirm="{{ $counts['create'] }} new and {{ $counts['update'] }} updated {{ $counts['create'] + $counts['update'] === 1 ? 'product' : 'products' }}."
                          data-confirm-ok="Import"
                          data-confirm-tone="primary">
                        @csrf
                        <button type="submit" class="btn btn-primary" @disabled($blocked || $toChange === 0)>
                            <i class="la la-check me-1"></i> Import {{ $toChange }} {{ $toChange === 1 ? 'product' : 'products' }}
                        </button>
                    </form>
                    <form method="POST" action="{{ backpack_url('product/import/cancel') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary"><i class="la la-upload me-1"></i> Upload a different file</button>
                    </form>
                    @if ($counts['update'] > 0)
                        <span class="text-muted small">Stock in the file replaces current stock, so import soon after exporting.</span>
                    @endif
                </div>
            </div>
        </div>

        @if ($plan['rows'])
            <div class="col-12">
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table pi-table">
                            <thead>
                                <tr>
                                    <th>Row</th>
                                    <th></th>
                                    <th>SKU</th>
                                    <th>Product</th>
                                    <th>What happens</th>
                                </tr>
                            </thead>
                            <tbody>
                                {{-- Problems first, then the rest in file order. --}}
                                @foreach (collect($plan['rows'])->sortBy(fn ($r) => [$r['action'] === 'error' ? 0 : 1, $r['line']])->take(500) as $row)
                                    <tr class="{{ $row['action'] === 'unchanged' ? 'text-muted' : '' }}">
                                        <td>{{ $row['line'] }}</td>
                                        <td><span class="badge {{ $badge[$row['action']][1] }}">{{ $badge[$row['action']][0] }}</span></td>
                                        <td><code>{{ $row['sku'] ?: '—' }}</code></td>
                                        <td>{{ $show($row['name']) }}</td>
                                        <td>
                                            @if ($row['errors'])
                                                <ul class="pi-errors">
                                                    @foreach ($row['errors'] as $error)
                                                        <li>{{ $error }}</li>
                                                    @endforeach
                                                </ul>
                                            @elseif ($row['action'] === 'unchanged')
                                                Already up to date.
                                            @else
                                                <div class="pi-changes">
                                                    @foreach ($row['changes'] as $field => [$before, $after])
                                                        <span><strong>{{ $field }}</strong>:
                                                            @if ($row['action'] === 'update')
                                                                <s class="text-muted">{{ $show($before) }}</s> →
                                                            @endif
                                                            {{ $show($after) }}</span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($plan['rows']) > 500)
                        <div class="card-footer text-muted small">Showing 500 of {{ count($plan['rows']) }} rows.</div>
                    @endif
                </div>
            </div>
        @endif
    @endif
</div>
@endsection
