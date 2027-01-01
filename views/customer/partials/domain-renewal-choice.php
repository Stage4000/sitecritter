<section class="ds-section ds-link" id="renewal" tabindex="-1" aria-labelledby="ds-renewal-heading">
    <div>
        <p class="ds-label">Renewal settings</p>
        <h2 id="ds-renewal-heading">Current renewal choice</h2>
        <?php if ($decision !== null): ?>
            <p class="ds-current"><strong><?= $decision['choice'] === 'automatic' ? 'Automatic' : 'Manual' ?></strong>
                <span>Saved <?= e(substr($decision['at'], 0, 10)) ?></span></p>
            <?php if ($decision['expired']): ?>
                <p class="ds-note">This test term has ended. Changing a preference cannot extend it.</p>
            <?php elseif ($record['expiry_window'] === 'soon'): ?>
                <p class="ds-note">The term ends within 30 days on <?= e(substr($record['expires_at'], 0, 10)) ?>. This test won’t renew it.</p>
            <?php else: ?>
                <p class="ds-note">Only this registration changes. Hosting, email and other domains keep their own settings.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <div>
        <?php if ($decision === null): ?>
            <p role="status">We couldn’t confirm your current preference. The checkout choice above may have changed.</p>
            <a href="/domains/<?= (int) $record['service_id'] ?>#renewal">Check renewal settings again</a>
        <?php elseif ($decision['choice'] === 'automatic' || !$decision['expired']): ?>
            <?php $automatic = $decision['choice'] === 'automatic'; ?>
            <details class="ds-change">
                <summary><?= $automatic ? 'Switch to manual renewal' : 'Switch to automatic renewal' ?></summary>
                <form method="post" action="/domains/<?= (int) $record['service_id'] ?>/renewal">
                    <?= csrf_input() ?>
                    <input type="hidden" name="revision" value="<?= (int) $decision['revision'] ?>">
                    <input type="hidden" name="reviewed_terms" value="<?= e($decision['terms']) ?>">
                    <input type="hidden" name="choice" value="<?= $automatic ? 'manual' : 'automatic' ?>">
                    <p class="ds-note">Simulation only. No payment or registrar request will run.</p>
                    <label class="ds-accept">
                        <input type="checkbox" name="confirm" value="yes" required>
                        <span><?php if ($automatic): ?>
                            Turn off automatic renewal for <bdi><?= e($record['domain_name']) ?></bdi>. Keep the current term.
                        <?php else: ?>
                            Choose automatic renewal for <bdi><?= e($record['domain_name']) ?></bdi> for one more year at <?= e(format_money($decision['amount'])) ?> USD.
                        <?php endif; ?></span>
                    </label>
                    <button class="btn btn-primary" type="submit">Save renewal choice</button>
                </form>
            </details>
        <?php else: ?>
            <p>Automatic renewal is unavailable after the term ends.</p>
        <?php endif; ?>
    </div>
</section>
