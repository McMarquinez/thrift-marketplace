@php
    $counts = $widget['counts'] ?? collect();
    $current = $widget['current'] ?? '';
    $tabs = ['' => 'All'] + \App\Models\ContactMessage::STATUSES;
@endphp
<ul class="nav nav-pills mb-3 gap-1" aria-label="Filter messages by status">
    @foreach ($tabs as $value => $label)
        @php($count = $value === '' ? $counts->sum() : (int) ($counts[$value] ?? 0))
        <li class="nav-item">
            <a href="{{ backpack_url('contact-message') }}{{ $value !== '' ? '?status='.$value : '' }}"
               class="nav-link {{ $current === $value ? 'active' : '' }}"
               @if ($current === $value) aria-current="page" @endif>
                {{ $label }}
                <span class="badge {{ $value === 'new' && $count > 0 ? 'bg-primary text-white' : 'bg-secondary-lt' }} ms-1">{{ $count }}</span>
            </a>
        </li>
    @endforeach
</ul>
