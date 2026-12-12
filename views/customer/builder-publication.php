<?php
// These routes pass a data bag; only the declared fields enter the view.
if (isset($workspaceFields)) {
    $submitted = $workspaceFields['submitted'] ?? null;
    $redirect_state = $workspaceFields['redirect_state'] ?? null;
    $candidate = $workspaceFields['candidate'] ?? null;
    $suggestion_tokens = $workspaceFields['suggestion_tokens'] ?? null;
    $selected_only_page_paths = $workspaceFields['selected_only_page_paths'] ?? null;
    $service = $workspaceFields['service'] ?? null;
    $website = $workspaceFields['website'] ?? null;
    $publication_error = $workspaceFields['publication_error'] ?? null;
    $publication_notice = $workspaceFields['publication_notice'] ?? null;
    $selected_error = $workspaceFields['selected_error'] ?? null;
    $selected_page_bindings = $workspaceFields['selected_page_bindings'] ?? null;
    $report = $workspaceFields['report'] ?? null;
    $release_error = $workspaceFields['release_error'] ?? null;
    $suggestions = $workspaceFields['suggestions'] ?? null;
    $releases = $workspaceFields['releases'] ?? null;
    $workspaceBuilderEditor = $workspaceFields['workspaceBuilderEditor'] ?? null;
    $workspaceArticleIndex = $workspaceFields['workspaceArticleIndex'] ?? null;
    $workspaceForumEditor = $workspaceFields['workspaceForumEditor'] ?? null;
    $workspaceProductsIndex = $workspaceFields['workspaceProductsIndex'] ?? null;
    $workspaceOfferIndex = $workspaceFields['workspaceOfferIndex'] ?? null;
    $workspaceHasSiteRecord = $workspaceFields['workspaceHasSiteRecord'] ?? null;
    $message = $workspaceFields['message'] ?? null;
}
$omitted = $submitted['omitted'] ?? json_decode($redirect_state['omitted_json'], true);
$reviewManifest = ($candidate ?? null) !== null ? json_decode($candidate['manifestJson'], true) : null;
$reviewOrigin = is_array($reviewManifest) ? ($reviewManifest['site']['origin'] ?? null) : null;
$reviewPages = is_array($reviewManifest) ? ($reviewManifest['pages'] ?? []) : [];
$reviewPageBindings = [];
foreach ($reviewPages as $reviewPageBinding) { $reviewPageBindings[(int) $reviewPageBinding['page_id']] = $reviewPageBinding; }
$selectedId = $redirect_state['selected_release_id'] ?? null;
$suggestionChoices = $suggestion_tokens ?? [];
$stagedRedirectText = !empty($submitted['stage']);
$selectedOnlyPaths = $selected_only_page_paths ?? [];
$nextPagePaths = array_fill_keys(array_column($reviewPages, 'path'), true);
$nextRedirects = is_array($reviewManifest) ? array_column($reviewManifest['redirects'] ?? [], 'to', 'from') : [];
?>
<div class="container py-4 site-workspace publication-workspace" data-workspace-unsaved="<?= ($submitted ?? null) !== null ? 'true' : 'false' ?>" data-redirect-revision="<?= e((string) $redirect_state['revision']) ?>">
    <style>
        .publication-workspace{overflow-wrap:anywhere}
        .publication-workspace :is(button,input,textarea,a,select){min-height:44px}
        .publication-workspace :focus-visible{outline:3px solid var(--site-link-ink,#124a83);outline-offset:3px}
        .publication-workspace code{white-space:normal;color:inherit}
        .publication-workspace form{margin-block:1.5rem}
        .publication-workspace h2{margin-top:1.5rem}
        .publication-workspace label{display:block;margin-block:.5rem}
        .publication-workspace label:has(input[type=checkbox]){display:flex!important;align-items:center;gap:.5rem;min-height:44px}
        .publication-workspace input[type=checkbox]{min-height:20px;height:20px;width:20px;flex-shrink:0}
        .publication-workspace button{margin-block:.25rem}
        .publication-workspace{max-width:1100px;color:var(--bs-body-color,#182230)}
        .release-review-heading{display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-block:1rem 1.5rem}
        .release-review-heading img{width:176px;height:auto;object-fit:contain;flex:none}
        .release-review-heading h1{margin-top:.5rem}
        .release-review-status{display:grid;grid-template-columns:1fr 1fr;gap:1rem;padding:1.25rem;border:1px solid var(--bs-border-color,#d2dce7);border-radius:16px;background:var(--bs-tertiary-bg,#f4f7fb)}
        .release-review-status dt{font-size:.85rem;font-weight:600;color:var(--bs-secondary-color,#526477)}
        .release-review-status dd{margin:.35rem 0 0;font-weight:600}
        .release-review-pages{list-style:none;padding:0;margin:1rem 0}
        .release-review-pages li{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1rem 0;border-bottom:1px solid var(--bs-border-color,#d2dce7)}
        .release-review-pages p{margin:.25rem 0}
        .release-review-pages a{display:inline-flex;align-items:center;min-height:44px}
        .release-review-select{padding:1.25rem;border:2px solid var(--bs-primary,#176bd1);border-radius:16px}
        .release-review-advanced{margin-block:1.5rem;padding:1rem;border:1px solid var(--bs-border-color,#d2dce7);border-radius:12px}
        .release-review-advanced>summary{font-size:1.125rem;font-weight:600;min-height:44px;cursor:pointer}
        .release-review-advanced h2{font-size:1.25rem}
        .release-review-status small{display:block;font-weight:400;margin-top:.25rem}
        @media(max-width:600px){.release-review-heading img{width:96px;height:auto}.release-review-heading{align-items:flex-start}.release-review-status{grid-template-columns:1fr}.release-review-pages li{align-items:flex-start;flex-direction:column;gap:.25rem}}
    </style>
    <?php $workspaceSection = 'redirects'; $canEdit = true; require __DIR__ . '/partials/site-navigation.php'; ?>
    <header class="site-module-header site-builder-release-header release-review-heading">
        <div><p class="site-module-eyebrow">Builder · Redirects and publish review</p><a href="/services/<?= e((string) $service['id']) ?>/builder">Back to Builder</a><h1>Review saved website</h1><p><?= e($website['name']) ?> · Preview your saved pages, check the release, then choose whether to select it.</p></div>
        <img src="/assets/scenes/sitecritter-release-scene-v1-640.webp" width="640" height="427" alt="" loading="lazy">
    </header>
    <?php if ($publication_error !== null): ?><div role="alert" class="alert alert-danger"><?= e($publication_error) ?> Your submitted edits are below when they could be retained safely. Compare them with the saved draft before retrying.</div><?php endif; ?>
    <?php if ($publication_notice !== null): ?><p role="status" class="alert alert-info"><?= e($publication_notice) ?></p><?php endif; ?>
    <?php if (($selected_error ?? null) !== null): ?><p role="alert" class="alert alert-danger">The selected release failed verification: <?= e($selected_error) ?> Its bytes must not be served. Select a prior verified release below.</p><?php endif; ?>
    <section class="site-builder-release-summary" aria-labelledby="builder-release-state">
        <h2 id="builder-release-state">Release on record</h2>
        <p>Selected release: <code><?= e(substr((string) ($selectedId ?? 'None'), 0, 12)) ?></code></p>
        <p>Saving a draft never changes selected routes. Production activation remains held.</p>
    <dl class="release-review-status" aria-label="Website release status">
        <div><dt>Bound destination</dt><dd><span><?= $reviewOrigin !== null ? e($reviewOrigin) : 'Unavailable until the saved release passes review' ?></span><small>The configured destination is checked with this website’s ownership. No external site is fetched.</small></dd></div>
        <div><dt>Current selection</dt><dd><span><?= $selectedId === null ? 'No release selected' : (($selected_error ?? null) !== null ? 'Selection needs attention' : (($candidate ?? null) === null ? 'A saved release is selected' : ($candidate['id'] !== $selectedId ? 'A different saved release is selected' : 'The reviewed release is selected'))) ?></span><small>Host activation and production deployment remain held. This review does not verify a live site.</small></dd></div>
    </dl>
        <nav aria-label="Publishing steps">
            <ol>
                <li><a href="#redirect-draft">Edit redirect draft</a></li>
                <li><a href="#saved-link-checks">Jump to saved link checks</a></li>
                <li><?php if ($stagedRedirectText): ?><a href="#redirect-draft">Save or discard unsaved redirects</a><?php elseif (($candidate ?? null) !== null): ?><a href="#checked-release-confirmation">Review checked release</a><?php else: ?><span>No checked release ready</span><?php endif; ?></li>
            </ol>
        </nav>
    </section>
    <section aria-labelledby="release-saved-pages">
        <h2 id="release-saved-pages">Saved pages in this review</h2>
        <p>Open a saved preview before selecting. Saving another edit will require a fresh release review.</p>
        <?php if (isset($selected_page_bindings)): ?><p>The selected release is shown separately from the next review. This does not check what a public server is serving.</p><?php endif; ?>
        <?php if ($website['pages'] === []): ?><p>No saved pages yet. Start in Builder to add your first page.</p><?php else: ?>
        <ul class="release-review-pages">
            <?php foreach ($website['pages'] as $page):
                $id = (int) $page['id'];
                $leftOut = in_array($id, json_decode($redirect_state['omitted_json'], true), true);
                $pageBinding = $reviewPageBindings[$id] ?? null;
                $previewRevision = (int) ($pageBinding['revision_id'] ?? $page['current_revision_id'] ?? 0);
                $selectedPage = $selected_page_bindings[$id] ?? null;
                $savedMatches = $selectedPage !== null && $selectedPage['revision'] === (int) ($page['current_revision_id'] ?? 0)
                    && $selectedPage['path'] === $page['slug'];
            ?>
            <li>
                <div>
                    <strong><?= e($page['title']) ?></strong>
                    <p><code><?= e($page['slug']) ?></code> · <?= $leftOut ? 'Left out of the next release' : 'Included saved page' ?></p>
                    <?php if ($pageBinding !== null): ?><p class="small text-muted">Saved revision <?= e((string) $pageBinding['revision_id']) ?></p><?php endif; ?>
                    <?php if (isset($selected_page_bindings)): ?>
                        <p class="small" data-release-page-state="<?= $selectedPage === null ? 'absent' : ($savedMatches ? 'matches' : 'different') ?>">
                            <?php if ($selectedPage === null): ?>Not in the selected release.
                            <?php elseif ($savedMatches): ?>This saved draft matches the selected release.
                            <?php else: ?>The selected release uses a different saved version at <code><?= e($selectedPage['path']) ?></code>.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>
                <?php if ($previewRevision > 0): ?>
                    <a href="/services/<?= (int) $service['id'] ?>/builder/pages/<?= $id ?>/preview?reviewed_revision=<?= $previewRevision ?>" target="_blank" rel="noopener noreferrer">Preview saved <?= e($page['title']) ?><span class="visually-hidden"> (new tab)</span></a>
                <?php else: ?><p>No saved revision to preview.</p><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul><?php endif; ?>
        <?php if ($selectedOnlyPaths !== []): ?>
            <section class="release-review-advanced" aria-labelledby="release-selected-old-pages">
                <h3 class="h6" id="release-selected-old-pages">Previous pages still in the selected release</h3>
                <p>These pages are no longer in the saved draft. They remain in the selected release until you select a different one. This does not check the live site.</p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($selectedOnlyPaths as $selectedOnlyPath): ?>
                        <li class="mb-2"><code><?= e($selectedOnlyPath) ?></code>:
                            <?php if ($reviewManifest === null): ?>No checked replacement is ready to review.
                            <?php elseif (isset($nextPagePaths[$selectedOnlyPath])): ?>The next checked release includes a different page at this address.
                            <?php elseif (isset($nextRedirects[$selectedOnlyPath])): ?>The next checked release redirects to <code><?= e($nextRedirects[$selectedOnlyPath]) ?></code>.
                            <?php else: ?>The next checked release has no page or redirect at this address.
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <a class="d-inline-flex align-items-center" href="#redirect-draft">Review redirect options</a>
            </section>
        <?php endif; ?>
    </section>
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
    <?php if (($candidate ?? null) !== null && !$stagedRedirectText): ?><form class="release-review-select site-builder-release-stage site-builder-release-commit" aria-labelledby="checked-release-confirmation" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/releases">
        <h2 id="checked-release-confirmation" tabindex="-1">Select this saved website release</h2><p>Only the saved pages listed above and the saved redirect draft are included. Unsaved editor changes are not included. This preserves the reviewed files and selects them together; it does not activate hosting or deploy a live site.</p>
        <?= csrf_input() ?><input type="hidden" name="revision" value="<?= e((string) $redirect_state['revision']) ?>"><input type="hidden" name="candidate" value="<?= e($candidate['id']) ?>">
        <label><input type="checkbox" name="confirm" value="1" required> I approve selecting this reviewed release.</label>
        <button type="submit" name="action" value="publish" class="btn btn-primary">Publish checked release</button>
    </form><?php endif; ?>
    <details class="release-review-advanced" id="redirect-draft-options" <?= ($submitted ?? null) !== null || $suggestions !== [] ? 'open' : '' ?>>
        <summary>Redirect draft and page exclusions</summary>
        <p>Use these settings when a page address changes or a page should be left out. Changes apply only after you save the draft and select a fresh reviewed release.</p>
    <?php if ($suggestions !== [] && $suggestionChoices === []): ?><section><h2>Changed page addresses</h2><p>No current verified suggestions are available. Review saved addresses before entering a redirect.</p></section><?php endif; ?>
    <form class="site-builder-release-stage" aria-labelledby="redirect-draft" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/releases">
        <?= csrf_input() ?><input type="hidden" name="revision" value="<?= e((string) ($submitted['revision'] ?? $redirect_state['revision'])) ?>">
        <h2 id="redirect-draft" tabindex="-1">Redirect draft</h2>
        <?php if ($suggestionChoices !== []): ?>
        <div class="mb-3">
            <label for="redirect-suggestion">Suggested address change</label>
            <select class="form-select" name="suggestion" id="redirect-suggestion" aria-describedby="redirect-suggestion-help">
                <option value="">Choose an address change</option>
                <?php foreach ($suggestionChoices as $suggestionToken=>$suggestionLine): ?><option value="<?= e($suggestionToken) ?>"><?= e($suggestionLine) ?></option><?php endforeach; ?>
            </select>
            <p class="small mb-1" id="redirect-suggestion-help">Add a checked address change to the text below. Nothing is saved or published by this step.</p>
            <button class="btn btn-secondary" type="submit" name="action" value="stage_suggestion" formaction="/services/<?= (int) $service['id'] ?>/builder/releases#redirect-draft">Add to unsaved redirects</button>
        </div>
        <?php endif; ?>
        <label for="redirect-rules">Same-site redirects</label>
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
    </details>
    <details class="release-review-advanced" id="release-history"><summary>Previous releases and withdrawal</summary>
        <p>Return to preserved files or remove the current selection. These actions leave your current editor drafts in place.</p>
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
        <?php if ($releases === [] && $selectedId === null): ?><p>There is no selected release or release history yet.</p><?php endif; ?>
    </details>
    <?php if ($selectedId !== null || ($candidate ?? null) !== null): ?><details class="release-review-advanced"><summary>Release identifiers</summary><dl><?php if ($selectedId !== null): ?><dt>Selected release</dt><dd><code><?= e((string) $selectedId) ?></code></dd><?php endif; ?><?php if (($candidate ?? null) !== null): ?><dt>Reviewed release</dt><dd><code><?= e($candidate['id']) ?></code></dd><?php endif; ?></dl></details><?php endif; ?>
</div>
