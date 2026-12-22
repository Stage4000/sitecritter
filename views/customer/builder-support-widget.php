<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-support-widget' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$service] = $scope('service');
}
require __DIR__ . '/partials/builder-support-style.php';
?>
<section id="builder-support-widget" class="mb-4" data-endpoint="/services/<?= (int) $service['id'] ?>/builder/support" aria-labelledby="builder-support-title">
    <header>
        <div>
            <h2 id="builder-support-title">Support widget</h2>
            <p>Give visitors a way to contact your team from any published page.</p>
        </div>
        <a href="/support/settings/" target="_blank" rel="noopener noreferrer">Manage support workspaces and widget sites
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 3H2v11h11v-4M7 9l7-7M8 2h6v6"/></svg>
        </a>
    </header>
    <div class="visitor-grid">
        <div class="visitor-preview">
            <svg class="visitor-scene" aria-hidden="true" viewBox="0 0 286 133" fill="none">
                <g stroke="currentColor" opacity=".24">
                    <path d="M11 89l47-54 22 81zM215 94l36-65 30 65z" stroke-dasharray="4 4"/>
                    <circle cx="55" cy="54" r="34"/><circle cx="244" cy="91" r="26"/>
                </g>
                <rect x="51" y="12" width="188" height="110" rx="9" fill="currentColor" opacity=".12"/>
                <rect x="46" y="7" width="188" height="110" rx="9" fill="var(--widget-paper)" stroke="currentColor" stroke-width="1.5"/>
                <path stroke="currentColor" opacity=".35" d="M46 23h188"/>
                <path stroke="currentColor" stroke-width="4" stroke-linecap="round" d="M56 15h.2M64 15h.2M72 15h.2"/>
                <rect x="60" y="35" width="160" height="64" rx="5" fill="currentColor" opacity=".075"/>
                <path d="M72 50h56M72 58h43" stroke="currentColor" stroke-linecap="round" stroke-width="4"/>
                <path d="M71 69h47M71 74h53" stroke="currentColor" opacity=".45" stroke-linecap="round" stroke-width="2"/>
                <rect x="70" y="82" width="28" height="8" rx="3" fill="var(--widget-accent)"/>
                <circle cx="177" cy="57" r="12" fill="var(--widget-accent)" opacity=".68"/>
                <path d="m132 99 28-34 16 18 21-30 23 31v15" fill="currentColor" opacity=".22"/>
                <g class="visitor-launcher">
                    <circle cx="218" cy="100" r="23" fill="#bc2538" stroke="var(--widget-paper)" stroke-width="3"/>
                    <path d="M208 95q0-4 4-4h12q4 0 4 4v8q0 4-4 4h-7l-6 5v-5q-3-1-3-4z" fill="white"/>
                    <path d="M213 97h10M213 101h6" stroke="#bc2538" stroke-width="2" stroke-linecap="round"/>
                    <path d="m235 80 6-8m1 16 11-3m-6 12 7 2" stroke="var(--widget-accent)" stroke-width="2.5" stroke-linecap="round"/>
                </g>
            </svg>
            <p id="builder-support-origin" dir="auto"></p>
            <strong id="builder-support-outcome"></strong>
            <p id="builder-support-detail"></p>
        </div>
        <form id="builder-support-form" method="post">
            <div class="visitor-saved">
                <span>Saved setting</span>
                <strong id="builder-support-saved" dir="auto">Checking…</strong>
            </div>
            <div id="builder-support-options" hidden>
                <label for="builder-support-site">Widget site</label>
                <select class="form-select" id="builder-support-site" aria-describedby="builder-support-outcome builder-support-detail" disabled><option value="0">Off</option></select>
                <p id="builder-support-more" hidden>Only the first 100 matching sites are shown. Ask your administrator for help finding another site.</p>
            </div>
            <div id="builder-support-confirm" hidden>
                <label for="builder-support-password">Confirm your current password</label>
                <input class="form-control" id="builder-support-password" type="password" autocomplete="current-password" aria-describedby="builder-support-note" maxlength="1024" required disabled>
                <p id="builder-support-note">We clear this field after each attempt. Save here, then publish to update your pages.</p>
            </div>
            <p id="builder-support-status" role="status" aria-live="polite">Loading current widget settings…</p>
            <div class="visitor-actions">
                <button type="submit" id="builder-support-save" disabled hidden>Save widget setting</button>
                <button type="button" id="builder-support-revert" hidden>Revert choice</button>
                <button type="button" id="builder-support-reload">Reload current widget settings</button>
                <button type="button" id="builder-support-clear" hidden>Clear uncertain retry record</button>
            </div>
        </form>
    </div>
    <noscript><p>Enable JavaScript to configure the Builder widget.</p></noscript>
</section>
<script type="module" src="/support/builder.js"></script>
