<section class="photo-queue" aria-label="Photos to upload">
    <div class="queue-intro">
        <strong>Uploaded photos are public.</strong>
        <span>Choose images you have permission to share. They stay on this device until you upload.</span>
    </div>
    <label class="queue-drop">
        <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" multiple aria-label="Choose photos">
        <svg width="40" height="40" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M4 22 2 10q-.5-3 3-4l20-3q3-.4 4 3"/>
            <rect x="7" y="10" width="30" height="25" rx="4"/>
            <circle cx="16" cy="18" r="3"/>
            <path d="m8 30 6-5 5 4 9-10 8 8"/>
        </svg>
        <span><strong>Choose photos</strong><span class="queue-drag-hint"> or drop them here</span></span>
        <small>JPG, PNG, GIF or WebP · 2 MB per file<span data-queue-large-hint hidden> · Resize JPGs up to 16 MB here</span></small>
    </label>
    <div class="queue-toolbar">
        <span data-queue-total></span>
        <button type="button" data-queue-clear hidden>Clear queue</button>
        <button type="button" data-queue-stop hidden>Stop after this photo</button>
    </div>
    <div class="queue-copies" hidden>
        <div>
            <strong>Resize large photos</strong>
            <p>Make smaller JPGs on this device. Your originals stay untouched.</p>
        </div>
        <label>Longest side in pixels
            <select>
                <option value="2400">2400</option>
                <option value="1600">1600</option>
            </select>
        </label>
        <button type="button" data-queue-prepare>Prepare copies</button>
        <button type="button" data-queue-cancel hidden>Stop preparing</button>
    </div>
    <progress aria-label="Photos confirmed" hidden></progress>
    <p class="queue-notice" role="status" aria-atomic="true"></p>
    <ol class="queue-rows" aria-label="Upload order"></ol>
    <template data-queue-row>
        <li class="queue-row">
            <div class="queue-thumb">
                <canvas width="240" height="200" aria-hidden="true"></canvas>
                <svg class="queue-camera" width="44" height="44" viewBox="0 0 40 40" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true" hidden>
                    <path d="M8 13h5l3-5h8l3 5h5a4 4 0 0 1 4 4v12a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4V17a4 4 0 0 1 4-4Z"/>
                    <circle cx="20" cy="22.5" r="6.5"/>
                    <path d="M30 17h1"/>
                </svg>
                <span class="queue-number" aria-hidden="true"></span>
            </div>
            <div class="queue-details">
                <bdi class="queue-name"></bdi>
                <span class="queue-meta"></span>
                <label class="queue-description">
                    <span>Description <span class="queue-optional">(optional)</span></span>
                    <input type="text" maxlength="255" autocomplete="off" placeholder="Describe what the image shows">
                </label>
                <span class="queue-state"></span>
                <span class="queue-saved-description" hidden></span>
                <a class="queue-check" target="_blank" rel="noopener noreferrer" hidden>Check Media (new tab) ↗</a>
            </div>
            <div class="queue-actions">
                <button type="button" data-queue-earlier title="Move earlier">
                    <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="M10 17V3m-6 6 6-6 6 6"/></svg>
                </button>
                <button type="button" data-queue-later title="Move later">
                    <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="M10 3v14m-6-6 6 6 6-6"/></svg>
                </button>
                <button type="button" data-queue-remove title="Remove from queue">
                    <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="m5 5 10 10M5 15 15 5"/></svg>
                </button>
            </div>
        </li>
    </template>
</section>
