<style>
.site-setup-recovery { display: grid; gap: 1rem 1.5rem; align-items: start; }
.site-setup-recovery > * { min-width: 0; overflow-wrap: anywhere; }
.site-setup-note { padding: .25rem 1rem; background: var(--dash-next); border: 1px solid var(--dash-edge); border-radius: .875rem; }
.site-setup-note summary { padding-block: .75rem; font-weight: 650; }
.site-setup-note[open] summary { margin-bottom: .5rem; }
.site-setup-note summary::marker { color: var(--dash-action); }
.site-setup-note textarea { resize: vertical; min-height: 7rem; font-size: 1rem; }
.site-setup-note .btn { min-height: 44px; }
@container launch (max-width: 20rem) {
    .site-setup-note {
        padding-inline: 0;
        border: 0;
        border-block-start: 1px solid var(--dash-edge);
        background: transparent;
        border-radius: 0;
    }
    .site-setup-note textarea { padding-inline: .25rem; min-height: 10rem; field-sizing: content; }
}
@container launch (min-width: 46rem) {
    .site-setup-recovery { grid-template-columns: minmax(0, 1fr) minmax(19rem, 42%); }
}
</style>
<div class="site-setup-recovery">
    <div>
        <h2><?= e($setupTitle) ?></h2>
        <?php if ($setupProgress === \App\Services\WebsiteSetupProgress::Stopped): ?>
            <p>Automatic setup stopped before your website was ready. The saved service status still shows <?= $setupStatus === 'queued' ? 'Queued' : 'Provisioning' ?>. Keep your current domain settings.</p>
        <?php endif; ?>
        <p>Website service <strong>#<?= $setupServiceId ?></strong> needs support. You don’t need to place another order.</p>
        <div class="site-launch-links">
            <a class="btn btn-primary" href="#service-activity">View service activity</a>
            <a href="/services/<?= $setupServiceId ?>">Check status</a>
            <?php if (isset($publicSupportContact)): ?>
                <a href="<?= e($publicSupportContact['href']) ?>">Email SiteCritter support</a>
            <?php endif; ?>
        </div>
        <?php if (isset($publicSupportContact)): ?>
            <p class="small mt-2 text-break">Support email: <?= e($publicSupportContact['address']) ?>. Share the message below only if you choose to contact support.</p>
        <?php else: ?>
            <p class="small mt-2">No public support email is listed here. Use your existing SiteCritter contact if you have one.</p>
        <?php endif; ?>
    </div>
    <details class="site-setup-note" id="website-setup-note">
        <summary>Support message</summary>
        <p class="small">Nothing is sent here. Copy the message when contacting SiteCritter. Never include passwords or sign-in codes.</p>
        <label class="visually-hidden" for="website-setup-message">Message for support</label>
        <textarea readonly class="form-control mb-2" rows="5" id="website-setup-message">Please check website service #<?= $setupServiceId ?>. Setup could not finish. What should I do next?</textarea>
        <button type="button" class="btn btn-outline-primary mb-2" hidden>Copy message</button>
        <p role="status" class="small mb-2"></p>
    </details>
</div>
<script defer src="/assets/website-setup-recovery.js?v=1"></script>
