<dialog class="section-browser" aria-labelledby="section-browser-title" hidden>
    <div class="section-browser-head">
        <h2 id="section-browser-title">Quick preview</h2>
        <button class="section-link" type="button" data-section-compare aria-pressed="false" hidden>Compare</button>
        <button class="section-link" type="button" data-section-phone aria-pressed="false">Phone width</button>
        <button class="section-link" type="button" data-section-close autofocus>Close</button>
    </div>
    <div class="section-browser-toggle" role="group" aria-label="Show a section" hidden>
        <button class="section-link" type="button" data-section-show="first"></button>
        <button class="section-link" type="button" data-section-show="second"></button>
    </div>
    <div class="section-browser-pair"></div>
    <template data-section-sample>
        <div class="section-browser-sample" role="group">
            <div class="section-browser-caption" aria-live="polite" aria-atomic="true">
                <div>
                    <strong data-section-name></strong>
                    <span class="section-muted" data-section-origin></span>
                </div>
                <span class="section-muted" data-section-position></span>
            </div>
            <div class="section-browser-window" data-section-window></div>
            <div class="section-browser-action">
                <a class="btn btn-primary" data-section-open hidden></a>
            </div>
        </div>
    </template>
    <div class="section-browser-foot" data-section-switch>
        <span data-section-hint></span>
        <div>
            <button class="section-link" type="button" data-section-previous>Previous</button>
            <button class="section-link" type="button" data-section-next>Next</button>
        </div>
    </div>
</dialog>
<script defer src="/assets/builder-sections.js?v=2"></script>
