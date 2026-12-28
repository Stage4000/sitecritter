<?php
$restore = self::map($context['restore_draft'] ?? null);
$previewReady = is_string($restore['rules'] ?? null) && is_array($restore['omitted'] ?? null);
$needsConfirmation = $restoreAttempt && ($context['missing_restore_confirmation'] ?? false) === true;
?>
<details class="redirect-restore" id="redirect-restore-options"<?= $restoreAttempt ? ' open' : '' ?>>
    <summary id="redirect-restore-title">Restore settings from the selected release</summary>
    <?php if ($restoreAttempt && $publication_error !== null): ?>
        <div class="alert alert-danger" id="restore-error" role="alert"><?= self::escape($publication_error) ?></div>
    <?php elseif ($restoreAttempt && $publication_notice !== null): ?>
        <div class="alert alert-success" role="status"><?= self::escape($publication_notice) ?></div>
    <?php endif; ?>
    <?php if (!$previewReady): ?>
        <p>The selected settings could not be checked against your current pages. Review the saved addresses and exclusions above before trying again.</p>
    <?php else: ?>
        <p id="restore-effect">Restoring replaces your saved draft and discards unsaved edits to redirects and exclusions. Your page content and published site stay as they are.</p>
        <div class="restore-compare">
            <?php foreach ([
                'Saved draft' => ['rules' => $draftRules, 'omitted' => $savedOmitted],
                'After restore' => $restore,
            ] as $caption => $settings): ?>
                <section class="restore-settings" aria-label="<?= $caption ?>">
                    <h3><?= $caption ?></h3>
                    <h4>Redirects</h4>
                    <?php if (trim($settings['rules']) === ''): ?>
                        <p>No redirects</p>
                    <?php else: ?>
                        <pre tabindex="0" role="region" aria-label="<?= $caption ?> redirects"><?= self::escape($settings['rules']) ?></pre>
                    <?php endif; ?>
                    <h4>Excluded pages</h4>
                    <?php if ($settings['omitted'] === []): ?>
                        <p>No exclusions</p>
                    <?php else: ?>
                        <ul>
                            <?php foreach ($savedPages as $page): ?>
                                <?php if (in_array($page['id'], $settings['omitted'], true)): ?>
                                    <li><?= self::escape($page['title']) ?> <code><?= self::escape($page['slug']) ?></code></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
        <label class="restore-confirmation">
            <input type="checkbox" name="restore_confirm" value="1"
                aria-describedby="restore-effect<?= $needsConfirmation ? ' restore-error' : '' ?>"<?= $needsConfirmation ? ' aria-invalid="true"' : '' ?>>
            <span>Replace my current redirect draft and page exclusions.</span>
        </label>
        <button class="btn btn-outline-secondary" type="submit" name="action" value="revert" formnovalidate
                formaction="/services/<?= $serviceId ?>/builder/releases#redirect-restore-title">Restore selected redirect draft</button>
    <?php endif; ?>
</details>
