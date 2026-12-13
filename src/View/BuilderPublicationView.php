<?php

declare(strict_types=1);

namespace App\View;

use App\Support\CsrfToken;
use RuntimeException;

/** The release workspace binds presentation fields without importing a context into scope. */
final class BuilderPublicationView
{
    /**
     * @param array<mixed> $context
     * @param array<mixed>|null $actor
     * @param array{rules:string,omitted:list<int>,stage?:bool,revision?:int}|null $submitted
     */
    public static function body(array $context, ?array $actor, ?string $publication_error, ?string $publication_notice, ?array $submitted): string
    {
        $service = self::map($context['service'] ?? null);
        $website = self::map($context['website'] ?? null);
        $draft = self::map($context['redirect_state'] ?? null);
        $serviceId = self::integer($service['id'] ?? null);
        if ($serviceId < 1 || !is_string($website['name'] ?? null) || !is_string($draft['rules_text'] ?? null)
            || !is_string($draft['omitted_json'] ?? null)) {
            throw new RuntimeException('The saved release workspace details are unavailable.');
        }
        $websiteName = $website['name'];
        $serviceType = self::text($service['service_type'] ?? null);
        $draftRevision = self::integer($draft['revision'] ?? null);
        $draftRules = $draft['rules_text'];
        $selectedId = self::text($draft['selected_release_id'] ?? null);
        $savedOmitted = self::omissions($draft['omitted_json']);
        $omitted = $submitted['omitted'] ?? $savedOmitted;
        $stagedRedirectText = ($submitted['stage'] ?? false) === true;
        $savedPages = self::savedPages($website['pages'] ?? null);
        $candidate = self::map($context['candidate'] ?? null);
        $candidateId = self::text($candidate['id'] ?? null);
        $reviewManifest = self::decode(self::text($candidate['manifestJson'] ?? null));
        $reviewSite = self::map($reviewManifest['site'] ?? null);
        $reviewOrigin = self::text($reviewSite['origin'] ?? null);
        $reviewPageBindings = self::bindings($reviewManifest['pages'] ?? null, 'page_id', 'revision_id');
        $nextPagePaths = array_fill_keys(array_column($reviewPageBindings, 'path'), true);
        $nextRedirects = self::redirects($reviewManifest['redirects'] ?? null);
        $selected_page_bindings = is_array($context['selected_page_bindings'] ?? null)
            ? self::bindings($context['selected_page_bindings'], null, 'revision') : null;
        $selectedOnlyPaths = self::strings($context['selected_only_page_paths'] ?? null);
        $suggestions = self::strings($context['suggestions'] ?? null);
        $suggestionChoices = self::choices($context['suggestion_tokens'] ?? null);
        $selected_error = self::text($context['selected_error'] ?? null);
        $release_error = self::text($context['release_error'] ?? null);
        $releases = self::releases($context['releases'] ?? null);
        $report = self::report($context['report'] ?? null);
        $releaseIssues = $report['issues'] ?? [];
        $canSelect = $candidateId !== null && !$stagedRedirectText;
        $pageCount = count($reviewPageBindings);
        $redirectCount = count($nextRedirects);
        // Compare only verified manifests. An unchecked draft is not an empty replacement.
        $comparePages = $candidateId !== null && $selected_page_bindings !== null;
        $added = $updated = $removed = 0;
        if ($comparePages) {
            $removed = count(array_diff_key($selected_page_bindings, $reviewPageBindings));
            foreach ($reviewPageBindings as $pageId => $binding) {
                if (!isset($selected_page_bindings[$pageId])) {
                    ++$added;
                } elseif ($selected_page_bindings[$pageId] !== $binding) {
                    ++$updated;
                }
            }
        }

        ob_start();
        try {
?>
<div class="container py-4 site-workspace publication-workspace" data-workspace-unsaved="<?= $submitted !== null ? 'true' : 'false' ?>" data-redirect-revision="<?= self::escape((string) $draftRevision) ?>">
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
        .release-page-actions{display:flex;flex-wrap:wrap;gap:.5rem 1rem;justify-content:flex-end}
        .release-page-actions a{max-width:100%}
        .publication-workspace .release-next{display:flex;flex-wrap:wrap;gap:.5rem 1rem;align-items:center;justify-content:space-between}
        .publication-workspace .release-next h2{margin:0}
        .publication-workspace .site-builder-release-summary .release-next a{font-weight:650;padding:.5rem 1rem;border-radius:.65rem;background:var(--dash-action,#b42332);color:var(--dash-on-action,#fff);text-decoration:none}
        .publication-workspace .release-next a:hover{text-decoration:underline}
        .publication-workspace .release-review-status{background:var(--builder-stage-surface);padding:1rem;gap:.75rem}
        .publication-workspace .release-review-status dd span{min-height:0}
        .publication-workspace .release-review-status small{color:var(--dash-muted)}
        .publication-workspace .release-steps{display:flex;align-items:center;flex-wrap:wrap;justify-content:space-between;gap:.25rem 1rem;font-size:.9rem}
        .publication-workspace .release-steps ol{gap:.25rem 1.75rem}
        .release-steps li::marker{font-weight:700}
        .release-steps>a{font-size:.85rem}
        .publication-workspace .release-counts{display:flex;flex-wrap:wrap;gap:.4rem 1rem;margin-block:.75rem;list-style:none;padding:0}
        .release-counts strong{font-variant-numeric:tabular-nums;color:var(--builder-stage-accent)}
        .publication-workspace #release-saved-pages{scroll-margin-top:1rem}
        @media(max-width:600px){
            .release-page-actions{justify-content:flex-start}
            .publication-workspace .release-steps ol{display:grid;gap:0;width:100%}
            .publication-workspace .release-next a{width:100%;justify-content:center}
        }
        .release-review-select{padding:1.25rem;border:2px solid var(--bs-primary,#176bd1);border-radius:16px}
        .release-review-advanced{margin-block:1.5rem;padding:1rem;border:1px solid var(--bs-border-color,#d2dce7);border-radius:12px}
        .release-review-advanced>summary{font-size:1.125rem;font-weight:600;min-height:44px;cursor:pointer}
        .release-review-advanced h2{font-size:1.25rem}
        .release-review-status small{display:block;font-weight:400;margin-top:.25rem}
        @media(max-width:600px){.release-review-heading img{width:96px;height:auto}.release-review-heading{align-items:flex-start}.release-review-status{grid-template-columns:1fr}.release-review-pages li{align-items:flex-start;flex-direction:column;gap:.25rem}}
    </style>
    <?= SiteNavigationView::render($serviceId, $serviceType, $actor, 'redirects', true, false, false, false, false, false, null, false) ?>
    <header class="site-module-header site-builder-release-header release-review-heading">
        <div><p class="site-module-eyebrow">Builder · Publish review</p><a href="/services/<?= self::escape((string) $serviceId) ?>/builder">Back to Builder</a><h1>Review saved website</h1><p><?= self::escape($websiteName) ?> · Only saved changes appear here. Selecting a release does not activate hosting.</p></div>
        <img src="/assets/scenes/sitecritter-release-scene-v1-640.webp" width="640" height="427" alt="" loading="lazy">
    </header>
    <?php if ($publication_error !== null): ?><div role="alert" class="alert alert-danger"><?= self::escape($publication_error) ?> Your submitted edits are below when they could be retained safely. Compare them with the saved draft before retrying.</div><?php endif; ?>
    <?php if ($publication_notice !== null): ?><p role="status" class="alert alert-info"><?= self::escape($publication_notice) ?></p><?php endif; ?>
    <?php if ($selected_error !== null): ?><p role="alert" class="alert alert-danger">The selected release failed verification: <?= self::escape($selected_error) ?> Its bytes must not be served. Select a prior verified release below.</p><?php endif; ?>
    <section class="site-builder-release-summary" aria-labelledby="builder-release-state">
        <div class="release-next">
            <?php if ($selected_error !== null): ?>
                <h2 id="builder-release-state">Check your release history</h2>
                <a href="#release-history">See recovery options</a>
            <?php elseif ($submitted !== null): ?>
                <h2 id="builder-release-state">Your redirect edits are unsaved</h2>
                <a href="#redirect-draft">Return to your edits</a>
            <?php elseif ($savedPages === []): ?>
                <h2 id="builder-release-state">Start with a homepage</h2>
                <a href="/services/<?= $serviceId ?>/builder/pages/create">Create your first page</a>
            <?php elseif ($candidateId === null || $release_error !== null): ?>
                <h2 id="builder-release-state">Review needs attention</h2>
                <a href="#saved-link-checks">See what needs fixing</a>
            <?php elseif ($releaseIssues !== []): ?>
                <h2 id="builder-release-state">Check the flagged links</h2>
                <a href="#saved-link-checks">Inspect links</a>
            <?php elseif ($candidateId === $selectedId): ?>
                <h2 id="builder-release-state">This version is already selected</h2>
                <a href="#release-saved-pages">Inspect saved pages</a>
            <?php else: ?>
                <h2 id="builder-release-state">Ready for your review</h2>
                <a href="#release-saved-pages">Preview pages first</a>
            <?php endif; ?>
        </div>
        <?php if ($candidateId !== null): ?>
            <ul class="release-counts" aria-label="Checked release contents">
                <li><strong><?= $pageCount ?></strong> <?= $pageCount === 1 ? 'page' : 'pages' ?> included</li>
                <li><strong><?= $redirectCount ?></strong> <?= $redirectCount === 1 ? 'redirect' : 'redirects' ?></li>
                <?php if ($comparePages): ?>
                    <li>Page changes vs. selection · <?= $added ?> added · <?= $updated ?> updated · <?= $removed ?> removed</li>
                <?php endif; ?>
            </ul>
        <?php endif; ?>
    <dl class="release-review-status" aria-label="Website release status">
        <div><dt>Website address</dt><dd><span><?= $reviewOrigin !== null ? self::escape($reviewOrigin) : 'Available after checks pass' ?></span><small>This review does not check the live site.</small></dd></div>
        <div><dt>Current selection</dt><dd><span><?= $selectedId === null ? 'No release selected' : ($selected_error !== null ? 'Selection needs attention' : ($candidateId === null ? 'A saved release is selected' : ($candidateId !== $selectedId ? 'A different saved release is selected' : 'The reviewed release is selected'))) ?></span><small>Hosting and deployment remain on hold.</small></dd></div>
    </dl>
        <nav class="release-steps" aria-label="Publishing steps">
            <ol>
                <li><a href="#release-saved-pages">Saved pages</a></li>
                <li><a href="#saved-link-checks">Jump to saved link checks</a></li>
                <li><?php if ($stagedRedirectText): ?><a href="#redirect-draft">Save or discard unsaved redirects</a><?php elseif ($candidateId !== null): ?><a href="#checked-release-confirmation">Review checked release</a><?php else: ?><span>No checked release ready</span><?php endif; ?></li>
            </ol>
            <a href="#redirect-draft">Edit redirect draft</a>
        </nav>
    </section>
    <section aria-labelledby="release-saved-pages">
        <h2 id="release-saved-pages" tabindex="-1">Saved pages in this review</h2>
        <p>Open a saved preview before selecting. Saving another edit will require a fresh release review.</p>
        <?php if (isset($selected_page_bindings)): ?><p>The selected release is shown separately from the next review. This does not check what a public server is serving.</p><?php endif; ?>
        <?php if ($savedPages === []): ?><p>No saved pages yet. Start in Builder to add your first page.</p><?php else: ?>
        <ul class="release-review-pages">
            <?php foreach ($savedPages as $page):
                $id = $page['id'];
                $leftOut = in_array($id, $savedOmitted, true);
                $pageBinding = $reviewPageBindings[$id] ?? null;
                $previewRevision = ($pageBinding['revision'] ?? $page['current_revision_id']);
                $selectedPage = $selected_page_bindings[$id] ?? null;
                $savedMatches = $selectedPage !== null && $selectedPage['revision'] === $page['current_revision_id']
                    && $selectedPage['path'] === $page['slug'];
            ?>
            <li>
                <div>
                    <strong><?= self::escape($page['title']) ?></strong>
                    <p><code><?= self::escape($page['slug']) ?></code> · <?= $leftOut ? 'Left out of the next release' : 'Included saved page' ?></p>
                    <?php if ($pageBinding !== null): ?><p class="small text-muted">Saved revision <?= self::escape((string) $pageBinding['revision']) ?></p><?php endif; ?>
                    <?php if (isset($selected_page_bindings)): ?>
                        <p class="small" data-release-page-state="<?= $selectedPage === null ? 'absent' : ($savedMatches ? 'matches' : 'different') ?>">
                            <?php if ($selectedPage === null): ?>Not in the selected release.
                            <?php elseif ($savedMatches): ?>This saved draft matches the selected release.
                            <?php else: ?>The selected release uses a different saved version at <code><?= self::escape($selectedPage['path']) ?></code>.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="release-page-actions">
                <?php if ($previewRevision > 0): ?>
                    <a href="/services/<?= $serviceId ?>/builder/pages/<?= $id ?>/preview?reviewed_revision=<?= $previewRevision ?>" target="_blank" rel="noopener noreferrer">Preview saved <?= self::escape($page['title']) ?><span class="visually-hidden"> (new tab)</span></a>
                <?php else: ?><p>No saved revision to preview.</p><?php endif; ?>
                    <a href="/services/<?= $serviceId ?>/builder/pages/<?= $id ?>" target="_blank" rel="noopener noreferrer">Edit page<span class="visually-hidden"> <?= self::escape($page['title']) ?> (new tab)</span></a>
                </div>
            </li>
            <?php endforeach; ?>
        </ul><?php endif; ?>
        <?php if ($selectedOnlyPaths !== []): ?>
            <section class="release-review-advanced" aria-labelledby="release-selected-old-pages">
                <h3 class="h6" id="release-selected-old-pages">Previous pages still in the selected release</h3>
                <p>These pages are no longer in the saved draft. They remain in the selected release until you select a different one. This does not check the live site.</p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($selectedOnlyPaths as $selectedOnlyPath): ?>
                        <li class="mb-2"><code><?= self::escape($selectedOnlyPath) ?></code>:
                            <?php if ($reviewManifest === null): ?>No checked replacement is ready to review.
                            <?php elseif (isset($nextPagePaths[$selectedOnlyPath])): ?>The next checked release includes a different page at this address.
                            <?php elseif (isset($nextRedirects[$selectedOnlyPath])): ?>The next checked release redirects to <code><?= self::escape($nextRedirects[$selectedOnlyPath]) ?></code>.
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
        <?php if (isset($report) && !$report['complete']): ?>
            <p>The link check did not finish. It may have missed issues.</p>
        <?php elseif (isset($report) && !$report['hasErrors'] && $report['issues'] === []): ?>
            <?php if (($report['scanned_pages'] ?? null) === 0): ?>
                <p>No pages were checked. Save a public page in Builder and make sure it’s not left out of the next release.</p>
                <a class="d-inline-flex align-items-center" href="/services/<?= self::escape((string) $serviceId) ?>/builder">Open this site’s Builder</a>
            <?php elseif ($release_error === null && ($report['scanned_pages'] ?? 0) > 0): ?>
                <p>No link issues found on the <?= $report['scanned_pages'] ?> saved <?= $report['scanned_pages'] === 1 ? 'page' : 'pages' ?> checked. This is not a check of the live site.</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($releaseIssues !== []): ?>
            <ul class="list-unstyled" role="list">
                <?php foreach ($releaseIssues as $issue): ?>
                    <li class="alert alert-warning">
                        <p class="mb-1"><strong><?= self::escape($issue['page_title']) ?></strong> (<code><?= self::escape($issue['path']) ?></code>)</p>
                        <p class="mb-1">Link: <code><?= self::escape($issue['destination']) ?></code></p>
                        <p class="mb-1"><?= self::escape($issue['reason']) ?> <?= self::escape($issue['repair']) ?></p>
                        <a class="d-inline-flex align-items-center" href="/services/<?= self::escape((string) $serviceId) ?>/builder/pages/<?= self::escape((string) $issue['page_id']) ?>">Edit <?= self::escape($issue['page_title']) ?> (<?= self::escape($issue['path']) ?>)</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($release_error !== null): ?><p role="alert" class="alert alert-warning"><?= self::escape($release_error) ?></p><?php endif; ?>
    </section>
    <?php if ($canSelect): ?><form class="release-review-select site-builder-release-stage site-builder-release-commit" aria-labelledby="checked-release-confirmation" method="post" action="/services/<?= self::escape((string) $serviceId) ?>/builder/releases">
        <h2 id="checked-release-confirmation" tabindex="-1">Select this saved website release</h2><p>Only the saved pages listed above and the saved redirect draft are included. Unsaved editor changes are not included. This preserves the reviewed files and selects them together; it does not activate hosting or deploy a live site.</p>
        <?php if ($nextRedirects !== []): ?>
            <details class="release-review-advanced">
                <summary>Check address changes (<?= $redirectCount ?>)</summary>
                <ul>
                    <?php foreach ($nextRedirects as $from => $to): ?>
                        <li><code><?= self::escape((string) $from) ?></code> redirects to <code><?= self::escape($to) ?></code></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
        <?= CsrfToken::input() ?><input type="hidden" name="revision" value="<?= self::escape((string) $draftRevision) ?>"><input type="hidden" name="candidate" value="<?= self::escape($candidateId) ?>">
        <label><input type="checkbox" name="confirm" value="1" required> I approve selecting this reviewed release.</label>
        <button type="submit" name="action" value="publish" class="btn btn-primary">Publish checked release</button>
    </form><?php endif; ?>
    <details class="release-review-advanced" id="redirect-draft-options" <?= $submitted !== null || $suggestions !== [] ? 'open' : '' ?>>
        <summary>Redirect draft and page exclusions</summary>
        <p>Use these settings when a page address changes or a page should be left out. Changes apply only after you save the draft and select a fresh reviewed release.</p>
    <?php if ($suggestions !== [] && $suggestionChoices === []): ?><section><h2>Changed page addresses</h2><p>No current verified suggestions are available. Review saved addresses before entering a redirect.</p></section><?php endif; ?>
    <form class="site-builder-release-stage" aria-labelledby="redirect-draft" method="post" action="/services/<?= self::escape((string) $serviceId) ?>/builder/releases">
        <?= CsrfToken::input() ?><input type="hidden" name="revision" value="<?= self::escape((string) ($submitted['revision'] ?? $draftRevision)) ?>">
        <h2 id="redirect-draft" tabindex="-1">Redirect draft</h2>
        <?php if ($suggestionChoices !== []): ?>
        <div class="mb-3">
            <label for="redirect-suggestion">Suggested address change</label>
            <select class="form-select" name="suggestion" id="redirect-suggestion" aria-describedby="redirect-suggestion-help">
                <option value="">Choose an address change</option>
                <?php foreach ($suggestionChoices as $suggestionToken=>$suggestionLine): ?><option value="<?= self::escape($suggestionToken) ?>"><?= self::escape($suggestionLine) ?></option><?php endforeach; ?>
            </select>
            <p class="small mb-1" id="redirect-suggestion-help">Add a checked address change to the text below. Nothing is saved or published by this step.</p>
            <button class="btn btn-secondary" type="submit" name="action" value="stage_suggestion" formaction="/services/<?= $serviceId ?>/builder/releases#redirect-draft">Add to unsaved redirects</button>
        </div>
        <?php endif; ?>
        <label for="redirect-rules">Same-site redirects</label>
        <textarea class="form-control" id="redirect-rules" name="redirects" rows="5" maxlength="8192" aria-describedby="redirect-help"><?= self::escape(($submitted['rules'] ?? $draftRules)) ?></textarea>
        <p id="redirect-help">One rule per line, such as /old-page -&gt; /new-page. Up to 20 rules and five hops. Loops, occupied, reserved or foreign addresses are refused. Remove a rule here to stop it in the next release.</p>
        <fieldset><legend>Pages to leave out of the next release</legend><p>Editor drafts are retained. A removed address needs a redirect to a remaining public page if old links should continue working.</p>
        <?php foreach ($savedPages as $page): ?><label class="d-block"><input type="checkbox" name="omitted[]" value="<?= self::escape((string) $page['id']) ?>" <?= in_array($page['id'], $omitted, true) ? 'checked' : '' ?>> Leave out <?= self::escape($page['title']) ?> (<?= self::escape($page['slug']) ?>)</label><?php endforeach; ?></fieldset>
        <button class="btn btn-primary" type="submit" name="action" value="save">Save redirect draft</button>
        <?php if (($selectedId ?? null) !== null && $selected_error === null): ?>
            <button class="btn btn-outline-secondary" type="submit" name="action" value="revert">Restore selected redirect draft</button>
        <?php else: ?>
            <p class="text-muted small mb-0">There is no verified selected release to restore from. Your saved redirect draft is still editable.</p>
        <?php endif; ?>
    </form>
    </details>
    <details class="release-review-advanced" id="release-history"><summary>Previous releases and withdrawal</summary>
        <p>Return to preserved files or remove the current selection. These actions leave your current editor drafts in place.</p>
    <?php if ($releases !== []): ?><form class="site-builder-release-stage" method="post" action="/services/<?= self::escape((string) $serviceId) ?>/builder/releases">
        <h2>Return to a verified release</h2><p>Rollback selects the preserved files and redirects together. It does not replace editor drafts. Changed ownership, origin or invalid bytes block selection.</p>
        <?= CsrfToken::input() ?><input type="hidden" name="revision" value="<?= self::escape((string) $draftRevision) ?>">
        <label for="release-choice">Release</label><select id="release-choice" class="form-select" name="release" required><option value="" disabled selected>Choose a prior release</option><?php foreach ($releases as $release): ?><option value="<?= self::escape($release['id']) ?>"><?= self::escape($release['created_at'] . ' · ' . substr($release['id'], 0, 12)) ?></option><?php endforeach; ?></select>
        <label><input type="checkbox" name="confirm" value="1" required> I approve selecting this previous release.</label><button type="submit" name="action" value="rollback" class="btn btn-outline-primary">Select previous release</button>
    </form><?php endif; ?>
    <?php if ($selectedId !== null): ?><form class="site-builder-release-stage" method="post" action="/services/<?= self::escape((string) $serviceId) ?>/builder/releases">
        <h2>Withdraw selected release</h2><p>This removes the release selection. It preserves drafts and release history.</p>
        <?= CsrfToken::input() ?><input type="hidden" name="revision" value="<?= self::escape((string) $draftRevision) ?>">
        <label><input type="checkbox" name="confirm" value="1" required> I approve withdrawing this release.</label><button name="action" value="withdraw" type="submit" class="btn btn-outline-secondary">Withdraw release</button>
    </form><?php endif; ?>
        <?php if ($releases === [] && $selectedId === null): ?><p>There is no selected release or release history yet.</p><?php endif; ?>
    </details>
    <?php if ($selectedId !== null || $candidateId !== null): ?><details class="release-review-advanced"><summary>Release identifiers</summary><dl><?php if ($selectedId !== null): ?><dt>Selected release</dt><dd><code><?= self::escape($selectedId) ?></code></dd><?php endif; ?><?php if ($candidateId !== null): ?><dt>Reviewed release</dt><dd><code><?= self::escape($candidateId) ?></code></dd><?php endif; ?></dl></details><?php endif; ?>
</div>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @return array<array-key,mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function integer(mixed $value): int
    {
        return is_int($value) ? $value : (is_string($value) && ctype_digit($value) ? (int) $value : 0);
    }

    /** @return array<array-key,mixed>|null */
    private static function decode(?string $json): ?array
    {
        if ($json === null) {
            return null;
        }
        /** @var mixed $value */
        $value = json_decode($json, true);
        return is_array($value) ? $value : null;
    }

    /** @return list<int> */
    private static function omissions(string $json): array
    {
        $ids = [];
        $decoded = self::decode($json) ?? [];
        foreach (array_keys($decoded) as $key) {
            if (is_int($decoded[$key]) && $decoded[$key] > 0) {
                $ids[] = $decoded[$key];
            }
        }
        return $ids;
    }

    /** @return list<array{id:int,title:string,slug:string,current_revision_id:int}> */
    private static function savedPages(mixed $value): array
    {
        $pages = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            $id = self::integer($row['id'] ?? null);
            if ($id < 1 || !is_string($row['title'] ?? null) || !is_string($row['slug'] ?? null)) {
                throw new RuntimeException('A saved release page could not be checked.');
            }
            $pages[] = ['id' => $id, 'title' => $row['title'], 'slug' => $row['slug'],
                'current_revision_id' => self::integer($row['current_revision_id'] ?? null)];
        }
        return $pages;
    }

    /** @return array<int,array{path:string,revision:int}> */
    private static function bindings(mixed $value, ?string $idField, string $revisionField): array
    {
        $bindings = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            $id = self::integer($idField === null ? $key : ($row[$idField] ?? null));
            if ($id > 0 && is_string($row['path'] ?? null)) {
                $bindings[$id] = ['path' => $row['path'], 'revision' => self::integer($row[$revisionField] ?? null)];
            }
        }
        return $bindings;
    }

    /** @return array<string,string> */
    private static function redirects(mixed $value): array
    {
        $redirects = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            if (is_string($row['from'] ?? null) && is_string($row['to'] ?? null)) {
                $redirects[$row['from']] = $row['to'];
            }
        }
        return $redirects;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return array_values(array_filter(self::map($value), is_string(...)));
    }

    /** @return array<string,string> */
    private static function choices(mixed $value): array
    {
        $choices = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $token) {
            if (is_string($token) && is_string($rows[$token])) {
                $choices[$token] = $rows[$token];
            }
        }
        return $choices;
    }

    /** @return list<array{id:string,created_at:string}> */
    private static function releases(mixed $value): array
    {
        $releases = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            if (is_string($row['id'] ?? null) && is_string($row['created_at'] ?? null)) {
                $releases[] = ['id' => $row['id'], 'created_at' => $row['created_at']];
            }
        }
        return $releases;
    }

    /** @return array{complete:bool,hasErrors:bool,issues:list<array{page_id:int,page_title:string,path:string,destination:string,reason:string,repair:string}>,scanned_pages:?int}|null */
    private static function report(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $issues = [];
        $rows = self::map($value['issues'] ?? null);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            $id = self::integer($row['page_id'] ?? null);
            if ($id < 1 || !is_string($row['page_title'] ?? null) || !is_string($row['path'] ?? null)
                || !is_string($row['destination'] ?? null) || !is_string($row['reason'] ?? null) || !is_string($row['repair'] ?? null)) {
                return ['complete' => false, 'hasErrors' => true, 'issues' => $issues, 'scanned_pages' => null];
            }
            $issues[] = ['page_id' => $id, 'page_title' => $row['page_title'], 'path' => $row['path'],
                'destination' => $row['destination'], 'reason' => $row['reason'], 'repair' => $row['repair']];
        }
        return ['complete' => ($value['complete'] ?? false) === true,
            'hasErrors' => ($value['errors'] ?? null) !== [] || !is_array($value['issues'] ?? null),
            'issues' => $issues, 'scanned_pages' => is_int($value['scanned_pages'] ?? null) ? $value['scanned_pages'] : null];
    }

    private static function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
