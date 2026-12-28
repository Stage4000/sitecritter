<template data-photo-colors>
    <dialog class="photo-colors" aria-labelledby="photo-colors-title">
        <div class="pc-heading">
            <div>
                <span data-photo-scope></span>
                <h2 id="photo-colors-title">Pick from photo</h2>
            </div>
            <button type="button" data-photo-close aria-label="Close photo colors" autofocus>
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div class="pc-body">
            <div class="pc-source">
                <div class="pc-browse" hidden>
                    <button type="button" data-photo-previous aria-label="Previous photo">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m15 5-7 7 7 7"/></svg>
                    </button>
                    <select aria-label="Photo to sample"></select>
                    <button type="button" data-photo-next aria-label="Next photo">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </div>
                <div class="pc-stage">
                    <div class="pc-photo" hidden>
                        <canvas tabindex="0" aria-label="Sample a point on the photo" aria-describedby="photo-point-help"></canvas>
                        <span class="pc-point" hidden></span>
                    </div>
                    <div class="pc-loupe" hidden aria-hidden="true">
                        <canvas width="13" height="13"></canvas>
                        <span></span>
                    </div>
                    <div class="pc-empty">
                        <svg aria-hidden="true" width="52" height="52" viewBox="0 0 52 52" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                            <rect x="5" y="8" width="42" height="36" rx="6"/>
                            <circle cx="17" cy="19" r="4"/>
                            <path d="m6 37 11-9 6 5 12-13 12 13M12 40h30"/>
                        </svg>
                        <strong>Choose a photo or logo</strong>
                        <p></p>
                    </div>
                </div>
                <p id="photo-point-help" hidden>Pick a point or use the arrow keys. Hold Shift for larger steps.</p>
                <div class="pc-file">
                    <input type="file" accept="image/jpeg,image/png,image/webp" hidden>
                    <button type="button" data-photo-file>
                        <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="M3 6a2 2 0 0 1 2-2h5l3 3h6a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="M9 14h6m-3-3v6"/></svg>
                        Choose file
                    </button>
                    <p>JPG, PNG or WebP up to 2 MB. The file stays on this device.</p>
                </div>
                <p role="status" data-photo-status></p>
            </div>
            <div class="pc-colors" hidden>
                <h3>Suggested colors</h3>
                <div class="pc-options" role="group" aria-label="Suggested colors"></div>
                <div class="pc-shade" hidden>
                    <div>
                        <label for="photo-shade">Shade <span data-shade-level></span></label>
                        <button type="button" data-shade-reset aria-label="Restore sampled color">Original</button>
                    </div>
                    <input type="range" id="photo-shade" min="-100" max="100" step="5" value="0" dir="ltr" aria-label="Shade">
                </div>
                <div class="pc-compare">
                    <span>Current <strong data-photo-before></strong></span>
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
                    <span>Selected <strong data-photo-after></strong></span>
                </div>
                <div class="pc-example">
                    <b aria-hidden="true">Aa</b>
                    <div>
                        <strong data-photo-ink></strong>
                        <span data-photo-ratio></span>
                    </div>
                </div>
                <p data-photo-effect></p>
            </div>
        </div>
        <div class="pc-actions">
            <span class="visually-hidden" role="status" data-photo-selection aria-atomic="true"></span>
            <button type="button" class="studio-button" data-photo-cancel>Cancel</button>
            <button type="button" class="studio-button studio-primary" data-photo-use disabled>Use color</button>
        </div>
    </dialog>
</template>
