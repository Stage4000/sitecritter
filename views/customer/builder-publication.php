<div class="container py-4 site-workspace publication-workspace" data-workspace-unsaved="<?= ($submitted ?? null) !== null ? 'true' : 'false' ?>" data-redirect-revision="<?= e((string) $redirect_state['revision']) ?>">
    <style>
        .publication-workspace{overflow-wrap:anywhere}
        .publication-workspace :is(button,input,textarea,a,select){min-height:44px}
        .publication-workspace :focus-visible{outline:3px solid #124a83;outline-offset:3px}
        .publication-workspace code{white-space:normal;color:#124a83}
        .publication-workspace form{margin-block:1.5rem}
        .publication-workspace h2{margin-top:1.5rem}
        .publication-workspace label{display:block;margin-block:.5rem}
        .publication-workspace label:has(input[type=checkbox]){display:flex!important;align-items:center;gap:.5rem;min-height:44px}
        .publication-workspace input[type=checkbox]{min-height:20px;height:20px;width:20px;flex-shrink:0}
        .publication-workspace button{margin-block:.25rem}
    </style>
    <?php $workspaceSection = 'redirects'; $canEdit = true; require __DIR__ . '/partials/site-navigation.php'; ?>
    <header class="site-module-header site-builder-release-header">
        <div>
            <p class="site-module-eyebrow">Builder · <?= e($website['name']) ?></p>
            <h1>Redirects and publish review</h1>
            <p class="site-module-description">Save redirect drafts, review saved pages, then explicitly select a checked release.</p>
        </div>
        <a class="btn btn-outline-secondary" href="/services/<?= e((string) $service['id']) ?>/builder">Back to Builder</a>
    </header>
    <?php if ($publication_error !== null): ?><div role="alert" class="alert alert-danger"><?= e($publication_error) ?> Your submitted edits are below when they could be retained safely. Compare them with the saved draft before retrying.</div><?php endif; ?>
    <?php if ($publication_notice !== null): ?><p role="status" class="alert alert-info"><?= e($publication_notice) ?></p><?php endif; ?>
    <section class="site-builder-release-summary" aria-labelledby="builder-release-state">
        <h2 id="builder-release-state">Release on record</h2>
        <p>Selected release: <code><?= e(substr((string) ($redirect_state['selected_release_id'] ?? 'None'), 0, 12)) ?></code></p>
        <p>Saving a draft never changes selected routes. Production activation remains held.</p>
        <nav aria-label="Publishing steps">
            <ol>
                <li><a href="#redirect-draft">Edit redirect draft</a></li>
                <li><a href="#saved-link-checks">Jump to saved link checks</a></li>
                <li><?php if (($candidate ?? null) !== null): ?><a href="#checked-release-confirmation">Review checked release</a><?php else: ?><span>No checked release ready</span><?php endif; ?></li>
            </ol>
        </nav>
    </section>
    <?php if (($selected_error ?? null) !== null): ?><p role="alert" class="alert alert-danger">The selected release failed verification: <?= e($selected_error) ?> Its bytes must not be served. Select a prior verified release below.</p><?php endif; ?>
    <?php if ($suggestions !== []): ?><section><h2>Changed page addresses</h2><p>Review these suggestions before adding them to your redirect draft. Nothing is added automatically.</p><ul><?php foreach ($suggestions as $suggestion): ?><li><code><?= e($suggestion) ?></code></li><?php endforeach; ?></ul></section><?php endif; ?>
    <?php $omitted = $submitted['omitted'] ?? json_decode($redirect_state['omitted_json'], true); ?>
    <form class="site-builder-release-stage" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/releases" aria-labelledby="redirect-draft">
        <?= csrf_input() ?><input type="hidden" name="revision" value="<?= e((string) $redirect_state['revision']) ?>">
        <h2 id="redirect-draft" tabindex="-1">Redirect draft</h2><label for="redirect-rules">Same-site redirects</label>
        <textarea class="form-control" id="redirect-rules" name="redirects" rows="5" maxlength="8192" aria-describedby="redirect-help"><?= e((string) ($submitted['rules'] ?? $redirect_state['rules_text'])) ?></textarea>
        <p id="redirect-help">One rule per line, such as /old-page -&gt; /new-page. Up to 20 rules and five hops. Loops, occupied, reserved or foreign addresses are refused. Remove a rule here to stop it in the next release.</p>
        <fieldset><legend>Pages to leave out of the next release</legend><p>Editor drafts are retained. A removed address needs a redirect to a remaining public page if old links should continue working.</p>
        <?php foreach ($website['pages'] as $page): ?><label class="d-block"><input type="checkbox" name="omitted[]" value="<?= e((string) $page['id']) ?>" <?= in_array((int) $page['id'], $omitted, true) ? 'checked' : '' ?>> Leave out <?= e($page['title']) ?> (<?= e($page['slug']) ?>)</label><?php endforeach; ?></fieldset>
        <button class="btn btn-primary" type="submit" name="action" value="save">Save redirect draft</button>
        <?php if (($redirect_state['selected_release_id'] ?? null) !== null && ($selected_error ?? null) === null): ?>
            <button class="btn btn-outline-secondary" type="submit" name="action" value="revert">Restore selected redirect draft</button>
        <?php else: ?>
            <p class="text-muted small mb-0">There is no verified selected release to restore from. Your saved redirect draft is still editable.</p>
        <?php endif; ?>
    </form>
    <section class="site-builder-release-stage" aria-labelledby="saved-link-checks"><h2 id="saved-link-checks" tabindex="-1">Saved link checks</h2><p>Only saved, selected public Builder pages are checked. External websites are not fetched.</p>
        <?php if (isset($report) && ($report['complete'] ?? false) !== true): ?>
            <p>The link check did not finish. It may have missed issues.</p>
        <?php elseif (isset($report) && ($report['errors'] ?? null) === [] && ($report['issues'] ?? null) === []): ?>
            <?php if (($report['scanned_pages'] ?? null) === 0): ?>
                <p>No pages were checked. Save a public page in Builder and make sure it’s not left out of the next release.</p>
                <a class="d-inline-flex align-items-center" href="/services/<?= e((string) $service['id']) ?>/builder">Open this site’s Builder</a>
            <?php elseif (($release_error ?? null) === null && ($report['scanned_pages'] ?? 0) > 0): ?>
                <p>No link issues found on the <?= (int) $report['scanned_pages'] ?> saved <?= $report['scanned_pages'] === 1 ? 'page' : 'pages' ?> checked. This is not a check of the live site.</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (($report['issues'] ?? []) !== []): ?>
            <ul class="list-unstyled" role="list">
                <?php foreach ($report['issues'] as $issue): ?>
                    <li class="alert alert-warning">
                        <p class="mb-1"><strong><?= e($issue['page_title']) ?></strong> (<code><?= e($issue['path']) ?></code>)</p>
                        <p class="mb-1">Link: <code><?= e($issue['destination']) ?></code></p>
                        <p class="mb-1"><?= e($issue['reason']) ?> <?= e($issue['repair']) ?></p>
                        <a class="d-inline-flex align-items-center" href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $issue['page_id']) ?>">Edit <?= e($issue['page_title']) ?> (<?= e($issue['path']) ?>)</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (($release_error ?? null) !== null): ?><p role="alert" class="alert alert-warning"><?= e($release_error) ?></p><?php endif; ?>
    </section>
    <?php if (($candidate ?? null) !== null): ?><form class="site-builder-release-stage site-builder-release-commit" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/releases" aria-labelledby="checked-release-confirmation">
        <h2 id="checked-release-confirmation" tabindex="-1">Publish reviewed saved content</h2><p>Review the pages and redirect draft above. Unsaved editor changes are not included. This selects the exact immutable release for the bound destination.</p>
        <?= csrf_input() ?><input type="hidden" name="revision" value="<?= e((string) $redirect_state['revision']) ?>"><input type="hidden" name="candidate" value="<?= e($candidate['id']) ?>">
        <label><input type="checkbox" name="confirm" value="1" required> I approve selecting this reviewed release.</label>
        <button type="submit" name="action" value="publish" class="btn btn-primary">Publish checked release</button>
    </form><?php endif; ?>
    <?php if ($releases !== []): ?><form class="site-builder-release-stage" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/releases">
        <h2>Return to a verified release</h2><p>Rollback selects the preserved files and redirects together. It does not replace editor drafts. Changed ownership, origin or invalid bytes block selection.</p>
        <?= csrf_input() ?><input type="hidden" name="revision" value="<?= e((string) $redirect_state['revision']) ?>">
        <label for="release-choice">Release</label><select id="release-choice" class="form-select" name="release" required><option value="" disabled selected>Choose a prior release</option><?php foreach ($releases as $release): ?><option value="<?= e($release['id']) ?>"><?= e($release['created_at'] . ' · ' . substr($release['id'], 0, 12)) ?></option><?php endforeach; ?></select>
        <label><input type="checkbox" name="confirm" value="1" required> I approve selecting this previous release.</label><button type="submit" name="action" value="rollback" class="btn btn-outline-primary">Select previous release</button>
    </form><?php endif; ?>
    <?php if ($redirect_state['selected_release_id'] !== null): ?><form class="site-builder-release-stage" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/releases">
        <h2>Withdraw selected release</h2><p>This removes the release selection. It preserves drafts and release history.</p>
        <?= csrf_input() ?><input type="hidden" name="revision" value="<?= e((string) $redirect_state['revision']) ?>">
        <label><input type="checkbox" name="confirm" value="1" required> I approve withdrawing this release.</label><button name="action" value="withdraw" type="submit" class="btn btn-outline-secondary">Withdraw release</button>
    </form><?php endif; ?>
</div>
