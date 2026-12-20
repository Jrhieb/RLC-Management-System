@props(['posts'])
<dialog class="activity-preview" aria-labelledby="preview-title"
    data-stories="{{ json_encode($posts) }}" data-image-base="{{ asset('images/about-posts') }}">
    <form method="dialog"><button aria-label="Close preview" autofocus><x-public.icon name="close" /></button></form>
    <div class="preview-body">
        <div class="preview-poster"></div>
        <div aria-live="polite">
            <span class="activity-tag"></span>
            <h2 id="preview-title"></h2>
            <p></p>
            <div class="preview-actions">
                <button type="button" data-save><x-public.icon name="heart" /> <span>Save</span></button>
                <button type="button" data-share>Share</button>
            </div>
            <p data-storage-note hidden>Saved stories are available only while this page is open.</p>
            <div role="status"></div>
            <a class="activity-action" href="{{ route('public.activities.index') }}" target="_blank" rel="noopener noreferrer">View on Facebook <x-public.icon name="arrow" /></a>
        </div>
    </div>
    <div class="preview-nav">
        <button type="button" data-step="-1">← Previous</button>
        <span></span>
        <button type="button" data-step="1">Next →</button>
    </div>
</dialog>
