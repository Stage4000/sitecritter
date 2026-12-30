<section class="site-builder-release-stage release-checks" aria-labelledby="saved-link-checks">
    <header class="release-check-heading">
        <div>
            <h2 id="saved-link-checks" tabindex="-1">Saved link checks</h2>
            <?php if ($issueCount > 0): ?>
                <p><?= count($linkGroups) ?> <?= count($linkGroups) === 1 ? 'destination' : 'destinations' ?> across
                    <?= count($pageLinks) ?> saved <?= count($pageLinks) === 1 ? 'page' : 'pages' ?></p>
            <?php endif; ?>
        </div>
        <?php if ($savedPages !== [] && !$stale && !$addressHelp): ?>
            <button class="btn btn-outline-secondary" type="submit" name="action" value="recheck" form="release-edit" formnovalidate
                formaction="<?= self::escape($basePath) ?>/releases#saved-link-checks">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 10a8 8 0 1 0-.2 5M20 4v6h-6"/>
                </svg>
                Recheck saved pages
            </button>
        <?php endif; ?>
    </header>

    <?php if (($context['rechecked'] ?? false) === true && isset($report) && $report['complete'] && !$report['hasErrors']): ?>
        <p role="status">Saved pages rechecked. Your release selection hasn’t changed.</p>
    <?php endif; ?>
    <?php if ($submitted !== null): ?>
        <p>The check uses saved redirects and exclusions. <a href="#redirect-draft">Return to unsaved edits</a></p>
    <?php endif; ?>
    <?php if (isset($report) && !$report['complete']): ?>
        <p>The link check did not finish. It may have missed issues.</p>
    <?php elseif (isset($report) && !$report['hasErrors'] && $report['issues'] === []): ?>
        <?php if (($report['scanned_pages'] ?? null) === 0): ?>
            <p>No pages were checked. Save a public page in Builder and make sure it’s not left out of the next release.</p>
            <a class="d-inline-flex align-items-center" href="/services/<?= self::escape((string) $serviceId) ?>/builder">Open this site’s Builder</a>
        <?php elseif (($release_error === null || $photoReview !== null || $addressHelp) && ($report['scanned_pages'] ?? 0) > 0): ?>
            <p class="release-check-clear">
                <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.6 2.6L16 9"/></svg>
                No link issues found on the <?= $report['scanned_pages'] ?> saved <?= $report['scanned_pages'] === 1 ? 'page' : 'pages' ?> checked. This is not a check of the live site.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($release_error !== null && $photoReview === null): ?>
        <?php if (!$addressHelp): ?><p class="release-check-error" role="alert"><?= self::escape($release_error) ?></p><?php endif; ?>
        <?php if ($missingDomain): ?>
            <div class="release-check-guide" id="release-domain-help" tabindex="-1">
                <p class="mb-1">This website has no connected domain. Your saved pages are still here. Connect a domain, then return to recheck your pages.</p>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" href="/services/<?= $serviceId ?>#primary-domain"
                   target="_blank" rel="noopener">Connect a domain (new tab)</a>
            </div>
        <?php endif; ?>
    <?php elseif ($checked && $issueCount > 0): ?>
        <p class="release-check-advice">Saved redirects cover these links. Updating them to point directly to the destination is optional.</p>
    <?php endif; ?>

    <?php if ($showCover && $report !== null && $report['complete'] && !$report['hasErrors']): ?>
        <?= \App\View\BuilderVisitorPathsView::render(self::map($context['report'] ?? null)['paths'] ?? null,
            $serviceId, $linkRevisions, $reviewPageBindings) ?>
    <?php endif; ?>

    <?php if ($linkGroups !== []): ?>
        <p class="release-check-guide" id="release-edit-help">Edit opens a new tab. Save your changes there, then recheck here.</p>
        <ol class="release-check-list" role="list">
            <?php foreach ($linkGroups as $group):
                $destination = $group['destination'];
                $move = $group['move'];
                $nextDestination = $move['to'] ?? $nextRedirects[$destination] ?? null;
            ?>
                <li class="release-link-group" id="<?= self::escape($group['id']) ?>" tabindex="-1">
                    <div class="release-link-route">
                        <h3>
                            <code><?= self::escape($destination) ?></code>
                            <?php if ($nextDestination !== null): ?>
                                <svg aria-hidden="true" viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                                    <path d="M2 10h15m-6-6 6 6-6 6"/>
                                </svg>
                                <span class="visually-hidden"><?= $move ? 'Proposed redirect to' : 'Redirects to' ?></span>
                                <code><?= self::escape($nextDestination) ?></code>
                            <?php endif; ?>
                        </h3>
                        <?php if ($move !== null): ?>
                            <p>This page moved. One redirect can cover every link listed here. You can review it before saving.</p>
                            <button class="btn btn-outline-primary" form="release-edit" formnovalidate name="stage_move" type="submit"
                                formaction="<?= self::escape($basePath) ?>/releases#redirect-draft" value="<?= self::escape($move['token']) ?>">
                                Draft redirect<span class="visually-hidden"> from <?= self::escape($destination) ?></span> to <?= self::escape($move['to']) ?>
                            </button>
                        <?php elseif ($group['optional']): ?>
                            <?php if (!$checked): ?><p class="release-optional">Optional update · A saved redirect covers this link.</p><?php endif; ?>
                            <p><?= self::escape($group['repair']) ?></p>
                        <?php else: ?>
                            <p><?= self::escape($group['reason']) ?> <?= self::escape($group['repair']) ?></p>
                        <?php endif; ?>
                    </div>
                    <ul class="release-link-sources" role="list">
                        <?php foreach ($group['sources'] as $issue):
                            $revision = $linkRevisions[$issue['page_id']] ?? 0;
                            $block = $revision > 0 ? $issue['block'] : null;
                            $fragment = $block === null ? '' : '#design-' . $block . '-link-' . $revision;
                            if ($fragment !== '' && $issue['text_link'] !== null) {
                                $fragment .= '-words-' . $issue['text_link'];
                            }
                        ?>
                            <li>
                                <div>
                                    <span class="visually-hidden">Link text</span>
                                    <bdi><?= self::escape($issue['label']) ?></bdi>
                                    <small><?= self::escape($issue['page_title']) ?> · <code><?= self::escape($issue['path']) ?></code></small>
                                </div>
                                <a target="_blank" rel="noopener noreferrer" aria-describedby="release-edit-help"
                                   href="<?= self::escape($basePath) ?>/pages/<?= self::escape((string) $issue['page_id'] . $fragment) ?>">
                                    <?= $block === null ? 'Edit' : 'Edit block ' . $block ?><span class="visually-hidden"> <?= self::escape($issue['page_title']) ?> (<?= self::escape($issue['path']) ?>) in a new tab</span>
                                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 3h6v6m0-6-7 7M6 4H3v11h11v-3"/></svg>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if (count($linkGroups) > 1): ?>
            <a href="#saved-link-checks">Back to link checks</a>
        <?php endif; ?>
    <?php endif; ?>
    <p class="release-check-scope">Only saved public pages in this review are checked. External websites are not fetched.</p>
</section>
