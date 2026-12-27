<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/private-pages' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$action, $active, $attachment, $attachments, $authUser] = $scope('action', 'active', 'attachment', 'attachments', 'authUser');
    [$available, $canEdit, $createKey, $draft, $existing] = $scope('available', 'canEdit', 'createKey', 'draft', 'existing');
    [$generation, $grant, $grants, $hasNewDraft, $indexPath] = $scope('generation', 'grant', 'grants', 'hasNewDraft', 'indexPath');
    [$label, $member, $members, $message, $notice] = $scope('label', 'member', 'members', 'message', 'notice');
    [$page, $pageBody, $pagePath, $pages, $published] = $scope('page', 'pageBody', 'pagePath', 'pages', 'published');
    [$publishedAttachment, $reloadRequired, $row, $selectedAttachment, $service] = $scope('publishedAttachment', 'reloadRequired', 'row', 'selectedAttachment', 'service');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $title, $website, $workspaceArticleIndex] = $scope('siteNavigationLinks', 'siteNavigationSection', 'title', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$existing = $page !== null;
$draft = (int) ($page['draft_revision'] ?? 0);
$generation = (int) ($page['generation'] ?? 0);
$published = $existing && (bool) $page['is_published'];
$hasNewDraft = $existing && (!$published || (int) $page['published_revision'] !== $draft);
$selectedAttachment = $selectedAttachment ?? (string) ($page['attachment_id'] ?? '');
$publishedAttachment = $page['published_attachment_label'] ?? null;
?>
<div class="site-workspace" data-workspace-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>">
    <p class="text-body-secondary mb-1"><?= e((string) $website['name']) ?></p>
    <h1><?= $existing ? 'Edit private page' : 'Private pages' ?></h1>
    <?php if ($existing): ?><p class="text-muted">Page #<?= (int) $page['id'] ?> · Saved draft revision <?= $draft ?></p><?php endif; ?>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <a class="site-link mb-3" href="/services/<?= (int) $service['id'] ?>/paid-access/members">Manage members and access</a>
    <?php if ($existing): ?><a class="site-link mb-3" href="<?= e($indexPath) ?>">All private pages</a><?php endif; ?>
    <?php if ($notice !== ''): ?>
        <div class="alert alert-warning" role="alert">
            <p class="mb-0"><?= e($notice) ?></p>
            <?php if ($reloadRequired): ?><a class="site-link mt-2" href="<?= e($pagePath) ?>" target="_blank" rel="noopener">Open the saved page in a new tab</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if (!$existing): ?>
        <p>Publish private pages to My access for members you choose.</p>
        <section class="mb-4" aria-labelledby="saved-private-pages">
            <h2 class="h4" id="saved-private-pages">Saved pages</h2>
            <?php if ($pages === []): ?><p>No private pages yet.</p><?php endif; ?>
            <ul class="list-unstyled d-grid gap-2">
                <?php foreach ($pages as $row): ?>
                    <li class="card card-body">
                        <h3 class="h5 mb-1" style="overflow-wrap:anywhere"><a class="d-inline-flex flex-wrap align-items-center gap-1" style="min-height:44px" href="<?= e($indexPath) ?>/<?= (int) $row['id'] ?>">Page #<?= (int) $row['id'] ?> · <?= e((string) $row['title']) ?></a></h3>
                        <p class="mb-1">Saved draft<?= isset($row['draft_revision']) ? ' revision ' . (int) $row['draft_revision'] : '' ?></p>
                        <?php if ((bool) $row['is_published'] && isset($row['published_revision'], $row['published_title'])): ?>
                            <p class="mb-1" style="overflow-wrap:anywhere">Published revision <?= (int) $row['published_revision'] ?> · <strong><?= e((string) $row['published_title']) ?></strong></p>
                            <p class="small text-muted mb-0"><?= (int) $row['published_revision'] !== (int) $row['draft_revision'] ? 'Draft changes are not published.' : 'Saved draft matches the current publication.' ?></p>
                        <?php elseif ((bool) $row['is_published']): ?>
                            <p class="mb-0">Current publication details are unavailable. Open the saved page to review.</p>
                        <?php else: ?>
                            <p class="mb-0">Private draft · Not published</p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <?php if (!$available): ?>
        <p>Add a member before creating a private page.</p>
        <a class="site-link" href="/services/<?= (int) $service['id'] ?>/paid-access/member-downloads">Manage members</a>
    <?php else: ?>
        <form class="card card-body d-grid gap-3 mb-4" method="post" action="<?= e($pagePath) ?>">
            <h2 class="h5 mb-0"><?= $existing ? 'Saved draft' : 'Create a private page' ?></h2>
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="draft" value="<?= $draft ?>">
            <?php if (!$existing): ?><input type="hidden" name="create_key" value="<?= e($createKey) ?>"><?php endif; ?>
            <div>
                <label class="form-label" for="private-page-title">Title</label>
                <input id="private-page-title" class="form-control" name="title" value="<?= e($title) ?>" maxlength="120" required>
            </div>
            <div>
                <label class="form-label" for="private-page-body">Page text</label>
                <textarea class="form-control" id="private-page-body" name="body" rows="9" maxlength="8000" aria-describedby="private-page-body-help" required><?= e($pageBody) ?></textarea>
                <p class="form-text mb-0" id="private-page-body-help">Use up to 8,000 characters of plain text.</p>
            </div>
            <?php if (($attachments ?? []) !== []): ?>
                <div>
                    <label class="form-label" for="private-page-attachment">Private PDF (optional)</label>
                    <select id="private-page-attachment" class="form-select" style="min-height:44px;min-width:0" name="attachment_id" aria-describedby="private-page-attachment-help">
                        <option value=""<?= $selectedAttachment === '' ? ' selected' : '' ?>>No PDF</option>
                        <?php foreach ($attachments as $attachment): ?>
                            <option value="<?= (int) $attachment['id'] ?>"<?= $selectedAttachment === (string) $attachment['id'] ? ' selected' : '' ?>><?= e('PDF #' . (int) $attachment['id'] . ' · ' . $attachment['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-text mb-0" id="private-page-attachment-help">Members with access to this published version can download its PDF. Changes to the draft take effect the next time you publish.</p>
                </div>
            <?php elseif (isset($attachments)): ?>
                <p class="form-text mb-0">To attach a PDF, first add one in <a href="/services/<?= (int) $service['id'] ?>/paid-access/member-downloads">Member downloads</a>.</p>
            <?php endif; ?>
            <div><button class="btn btn-primary py-2" style="min-height:44px" type="submit"<?= $reloadRequired ? ' disabled' : '' ?>>Save draft</button></div>
        </form>
    <?php endif; ?>
    <?php if ($existing): ?>
        <section class="card card-body mb-4" aria-labelledby="page-publication-heading">
            <h2 class="h5" id="page-publication-heading">Publication</h2>
            <?php if ($published && isset($page['published_revision'], $page['published_title'])): ?>
                <p style="overflow-wrap:anywhere">Published revision <?= (int) $page['published_revision'] ?> · <strong><?= e((string) $page['published_title']) ?></strong>.</p>
                <?php if (is_string($publishedAttachment) && $publishedAttachment !== ''): ?>
                    <p style="overflow-wrap:anywhere">This publication includes <strong><?= isset($page['published_attachment_id']) ? 'PDF #' . (int) $page['published_attachment_id'] . ' · ' : 'PDF: ' ?><?= e($publishedAttachment) ?></strong>.</p>
                <?php endif; ?>
                <p class="small text-muted"><?= $hasNewDraft ? 'Draft changes are not published. Members still see the current publication if they have access.' : 'Saved draft matches the current publication.' ?></p>
            <?php elseif ($published): ?>
                <p>Current publication details are unavailable. Reopen the saved page to review.</p>
            <?php else: ?>
                <p>This page is available to the owner as a draft.</p>
            <?php endif; ?>
            <?php if ($hasNewDraft || $published): ?>
                <div class="d-flex flex-wrap gap-3">
                    <?php foreach (['publish' => 'Publish saved draft', 'unpublish' => 'Unpublish page'] as $action => $label): ?>
                        <?php if (($action === 'publish' && !$hasNewDraft) || ($action === 'unpublish' && !$published)) { continue; } ?>
                        <details>
                            <summary class="btn btn-outline-primary py-2"><?= $label ?></summary>
                            <p class="mt-2"><?php if ($action === 'unpublish'): ?>Members will lose access to this publication immediately.<?php elseif ($published): ?>Publishing this draft ends access to the current version. Choose members for the new publication after publishing.<?php else: ?>The saved draft will become the current page in My access. Choose members for this publication after publishing.<?php endif; ?></p>
                            <form method="post" action="<?= e($pagePath) ?>">
                                <?= csrf_input() ?>
                                <input type="hidden" name="draft" value="<?= $draft ?>">
                                <input type="hidden" name="generation" value="<?= $generation ?>">
                                <button class="btn btn-primary py-2" style="min-height:44px" type="submit" name="action" value="<?= $action ?>"<?= $reloadRequired ? ' disabled' : '' ?>><?= $action === 'publish' ? 'Confirm publication' : 'Confirm unpublishing' ?></button>
                            </form>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php if ($published): ?>
            <section aria-labelledby="page-grants-heading">
                <h2 class="h4" id="page-grants-heading">Access to this publication</h2>
                <?php if ($members === []): ?><p>Add a member before granting access.</p><?php else: ?>
                    <form class="card card-body mb-3" method="post" action="<?= e($pagePath) ?>">
                        <?= csrf_input() ?>
                        <input type="hidden" name="generation" value="<?= $generation ?>">
                        <div class="row g-3 mb-3">
                            <div class="col-sm-7">
                                <label class="form-label" for="private-page-member">Member</label>
                                <select id="private-page-member" class="form-select" style="min-height:44px;min-width:0" name="member" required>
                                    <option value="">Choose a member</option>
                                    <?php foreach ($members as $member): ?><option value="<?= (int) $member['id'] ?>"><?= e('Member #' . (int) $member['id'] . ' · ' . $member['name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label" for="private-page-duration">Access duration</label>
                                <select id="private-page-duration" class="form-select" style="min-height:44px" name="days" required>
                                    <option value="0">Until removed</option><option value="7">7 days</option><option value="30">30 days</option>
                                </select>
                            </div>
                        </div>
                        <div><button class="btn btn-primary py-2" style="min-height:44px" type="submit" name="action" value="grant"<?= $reloadRequired ? ' disabled' : '' ?>>Give page access</button></div>
                    </form>
                <?php endif; ?>
                <?php if ($grants === []): ?><p>No members have access to this publication.</p><?php endif; ?>
                <ul class="list-unstyled d-grid gap-2">
                    <?php foreach ($grants as $grant): ?>
                        <?php $active = $grant['revoked_at'] === null && ($grant['expires_at'] === null || (int) $grant['expires_at'] > time()); ?>
                        <li class="card card-body d-flex flex-lg-row gap-2 justify-content-between">
                            <div>
                                <h3 class="h5 mb-1" style="overflow-wrap:anywhere"><?= e((string) $grant['name']) ?></h3>
                                <p class="small text-muted mb-1">Member #<?= (int) $grant['member_id'] ?></p>
                                <p class="mb-0"><?php if ($grant['revoked_at'] !== null): ?>Access removed<?php elseif (!$active): ?>Access expired<?php elseif ($grant['expires_at'] === null): ?>Until removed<?php else: ?>Ends <?= e(gmdate('M j, Y H:i', (int) $grant['expires_at'])) ?> UTC<?php endif; ?></p>
                            </div>
                            <details>
                                <summary class="btn btn-outline-secondary py-2" style="min-height:44px" aria-label="<?= e(($active ? 'Remove page access' : 'Restore page access') . ' to page #' . (int) $page['id'] . ' for member #' . (int) $grant['member_id']) ?>"><?= $active ? 'Remove page access' : 'Restore page access' ?></summary>
                                <p class="mt-2 mb-0" style="overflow-wrap:anywhere">Page #<?= (int) $page['id'] ?> · Member #<?= (int) $grant['member_id'] ?> · <?= e((string) $grant['name']) ?></p>
                                <form class="mt-2" method="post" action="<?= e($pagePath) ?>">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="generation" value="<?= $generation ?>">
                                    <input type="hidden" name="member" value="<?= (int) $grant['member_id'] ?>">
                                    <input type="hidden" name="revision" value="<?= (int) $grant['revision'] ?>">
                                    <?php if (!$active): ?>
                                        <label class="form-label">Access duration
                                            <select class="form-select" name="days"><option value="0">Until removed</option><option value="7">7 days</option><option value="30">30 days</option></select>
                                        </label>
                                    <?php endif; ?>
                                    <div><button class="btn btn-primary py-2" style="min-height:44px" type="submit" name="action" value="<?= $active ? 'revoke' : 'restore' ?>"<?= $reloadRequired ? ' disabled' : '' ?>><?= $active ? 'Confirm removal' : 'Confirm restoration' ?></button></div>
                                </form>
                            </details>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
