{{-- Findora mark: a magnifying glass with a sparkle in the lens ("find a gem").
     Colours come from --mark-bg / --mark-fg / --mark-spark so the same mark works on light and dark surfaces. --}}
<svg {{ $attributes->merge(['class' => 'brand-mark-svg']) }} viewBox="0 0 48 48" aria-hidden="true" focusable="false">
    <rect width="48" height="48" rx="13" style="fill:var(--mark-bg,#0f5c47)"/>
    <circle cx="21" cy="21" r="10.25" fill="none" style="stroke:var(--mark-fg,#fff)" stroke-width="4.5"/>
    <path d="M28.6 28.6 36 36" fill="none" style="stroke:var(--mark-fg,#fff)" stroke-width="5.5" stroke-linecap="round"/>
    <path d="M21 15.6c.55 3.4 2 4.85 5.4 5.4-3.4.55-4.85 2-5.4 5.4-.55-3.4-2-4.85-5.4-5.4 3.4-.55 4.85-2 5.4-5.4Z" style="fill:var(--mark-spark,#fb923c)"/>
</svg>
