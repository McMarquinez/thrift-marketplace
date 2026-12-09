{{-- Share row. "Share" opens the phone's share sheet (Messenger, Viber, etc.); "Copy link" works everywhere. --}}
<div class="share-row" data-share data-share-url="{{ $shareUrl }}" data-share-title="{{ $shareTitle }}" data-share-text="{{ $shareText }}">
    <span class="share-label">Gatekeep it — or put a friend on</span>
    <div class="share-buttons">
        <button type="button" class="share-btn" data-share-native hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 15V3m0 0L7.5 7.5M12 3l4.5 4.5M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            Share
        </button>
        <button type="button" class="share-btn" data-share-copy>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            <span data-share-copy-label>Copy link</span>
        </button>
        <a class="share-btn" href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($shareUrl) }}" target="_blank" rel="noopener">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M13.5 21v-7.5h2.5l.4-3h-2.9V8.6c0-.9.3-1.5 1.5-1.5h1.5V4.4c-.3 0-1.2-.1-2.2-.1-2.2 0-3.7 1.3-3.7 3.8v2.4H8v3h2.6V21h2.9Z"/></svg>
            Facebook
        </a>
    </div>
</div>
