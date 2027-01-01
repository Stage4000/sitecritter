<section class="ds-section ds-link" id="website-link" tabindex="-1" aria-labelledby="ds-link-heading">
    <div>
        <p class="ds-label">Website setup</p>
        <h2 id="ds-link-heading"><?= !empty($link['linked']) ? 'Saved website link' : 'Link a website' ?></h2>
        <p class="ds-note">This test link keeps the website and domain together in your account. It won’t publish a site, replace the primary address or change DNS, email or renewal terms.</p>
    </div>
    <div>
        <?php if ($link === null): ?>
            <p role="status">We couldn’t check the saved link. Your registration terms are still available.</p>
            <a href="/domains/<?= (int) $record['service_id'] ?>#website-link">Check again</a>
        <?php elseif (!$link['linked'] && $link['expired']): ?>
            <p>This test term has ended. A new link requires a current registration.</p>
        <?php elseif (!$link['linked'] && !$link['choices']): ?>
            <p>No active website is available to link. You can keep this registration on its own.</p>
            <a href="/dashboard#websites">Review your websites</a>
        <?php else: ?>
            <form method="post" action="/domains/<?= (int) $record['service_id'] ?>/website">
                <?= csrf_input() ?>
                <input type="hidden" name="revision" value="<?= (int) $link['revision'] ?>">
                <input type="hidden" name="intent" value="<?= $link['linked'] ? 'unlink' : 'link' ?>">
                <?php if ($link['linked']): ?>
                    <?php if ($link['site'] === null): ?>
                        <p>The original website is unavailable. Remove this link before choosing another site.</p>
                    <?php else: ?>
                        <strong><bdi><?= e($link['site']['name']) ?></bdi> · Service #<?= (int) $link['site']['service'] ?></strong>
                        <?php if (!$link['site']['active']): ?>
                            <p>Hosting is unavailable. The domain’s saved dates and renewal choice are unchanged.</p>
                        <?php elseif (!$link['expired']): ?>
                            <p>Linked for setup. DNS and HTTPS still require separate checks.</p>
                        <?php endif; ?>
                        <a href="/services/<?= (int) $link['site']['service'] ?>#domains">Review website domains</a>
                    <?php endif; ?>
                    <?php if ($link['expired']): ?><p>This registration term has ended.</p><?php endif; ?>
                    <label class="ds-accept">
                        <input name="confirm" type="checkbox" value="yes" required>
                        <span>Remove only this link. Keep my registration and website.</span>
                    </label>
                    <button class="btn btn-outline-secondary" type="submit">Remove website link</button>
                <?php else: ?>
                    <fieldset>
                        <legend>Choose an active website</legend>
                        <?php foreach ($link['choices'] as $site): ?>
                            <label class="ds-option">
                                <input type="radio" name="website" value="<?= (int) $site['service'] ?>.<?= (int) $site['id'] ?>" required>
                                <span><strong><bdi><?= e($site['name']) ?></bdi></strong>Hosting service #<?= (int) $site['service'] ?></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label class="ds-accept">
                        <input name="confirm" type="checkbox" value="yes" required>
                        <span>Link <bdi><?= e($record['domain_name']) ?></bdi> to this website. No new purchase.</span>
                    </label>
                    <button class="btn btn-primary" type="submit">Save website link</button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</section>
