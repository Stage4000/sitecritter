<section class="site-builder-release-stage release-address-help" aria-labelledby="release-address-help">
    <h2 id="release-address-help" tabindex="-1">Website preview and publishing</h2>
    <p role="alert"><?= self::escape($release_error) ?></p>
    <p>You can still <a href="#release-saved-pages">preview individual pages</a> and edit drafts.
        This check doesn’t confirm what visitors see.</p>
    <?php if ($primaryHelp): ?>
        <p>Check the domain saved for this website before changing DNS. If it looks right, ask SiteCritter support to review the publishing address.</p>
        <a href="/services/<?= $serviceId ?>#primary-domain" class="btn btn-outline-secondary mb-3"
            target="_blank" rel="noopener noreferrer">Review primary domain (new tab)</a>
    <?php endif; ?>
    <details>
        <summary>Prepare a support note</summary>
        <label for="release-address-note">Message to SiteCritter support</label>
        <textarea readonly id="release-address-note" rows="4" class="form-control" spellcheck="false">Please check the publishing address for service #<?= $serviceId ?>. Builder can’t confirm where to publish the saved website.</textarea>
        <p>Use your usual support channel. Nothing is sent from here.</p>
        <button type="button" class="btn btn-outline-secondary" data-copy-address-note hidden>Copy support note</button>
        <span role="status" aria-live="polite"></span>
    </details>
    <button class="btn btn-outline-secondary mt-3" type="submit" name="action" value="recheck" form="release-edit" formnovalidate
        formaction="<?= self::escape($basePath) ?>/releases#builder-review-result">Recheck saved pages</button>
    <script type="module" src="/assets/builder-release-address.js?v=1"></script>
</section>
