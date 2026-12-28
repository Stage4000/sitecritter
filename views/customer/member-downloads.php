<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/member-downloads' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$active, $activeMembers, $app, $asset, $assets] = $scope('active', 'activeMembers', 'app', 'asset', 'assets');
    [$authUser, $canEdit, $downloadsPath, $grant, $grants] = $scope('authUser', 'canEdit', 'downloadsPath', 'grant', 'grants');
    [$issuedCode, $member, $memberWorkspace, $members, $message] = $scope('issuedCode', 'member', 'memberWorkspace', 'members', 'message');
    [$notice, $portalKey, $portalPath, $portalUrl, $post] = $scope('notice', 'portalKey', 'portalPath', 'portalUrl', 'post');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $website, $workspaceArticleIndex] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$post = e($downloadsPath);
$memberWorkspace = '/services/' . (int) $service['id'] . '/paid-access/members';
$activeMembers = array_filter($members, static fn (array $member): bool => $member['revoked_at'] === null);
$portalPath = $portalKey === null ? null : '/my-access/' . $portalKey;
$portalUrl = $portalPath === null ? null : rtrim((string) $app->config('url'), '/') . $portalPath;
?>
<link rel="stylesheet" href="/assets/member-downloads.css?v=1">
<div class="site-workspace member-downloads">
    <p class="text-body-secondary mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Member downloads</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <a class="site-link mb-3" href="/services/<?= (int) $service['id'] ?>/paid-access/members">Manage members and access</a>
    <p>Add a member and a private PDF, then choose which member can download it.</p>
    <?php if ($notice !== ''): ?><p class="alert alert-warning" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($portalPath !== null): ?>
        <section class="card card-body mb-4" aria-labelledby="member-link-heading">
            <h2 id="member-link-heading" class="h5">Member sign-in link</h2>
            <p>Share this link with the member. Send their code separately.</p>
            <label class="visually-hidden" for="member-sign-in-link">Member sign-in link</label>
            <input class="form-control mb-2" id="member-sign-in-link" value="<?= e($portalUrl) ?>" readonly>
            <?php if ($issuedCode !== null): ?>
                <div class="alert alert-success mb-0 mt-2" role="status">
                    <label class="form-label fw-semibold" for="member-issued-code">New sign-in code</label>
                    <textarea class="form-control font-monospace mb-2" id="member-issued-code" rows="2" readonly><?= e($issuedCode) ?></textarea>
                    <p class="mb-0">Copy this code now. It is shown only here and expires after 30 minutes or one use.</p>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <div class="row g-4 mb-4 member-downloads__setup">
        <section class="col-lg-6" aria-labelledby="add-download-member">
            <form class="card card-body h-100" method="post" action="<?= $post ?>">
                <h2 id="add-download-member" class="h5">Add a member</h2>
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="add_member">
                <label class="form-label" for="download-member-name">Member name</label>
                <input class="form-control mb-3" id="download-member-name" name="name" maxlength="120" required>
                <div><button class="btn btn-primary py-2" type="submit">Add member</button></div>
            </form>
        </section>
        <?php if ($portalKey !== null): ?>
            <section class="col-lg-6" aria-labelledby="add-private-pdf">
                <form class="card card-body h-100" method="post" action="<?= $post ?>" enctype="multipart/form-data">
                    <h2 id="add-private-pdf" class="h5">Add a private PDF</h2>
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="add_pdf">
                    <label class="form-label" for="private-pdf-title">Download title</label>
                    <input class="form-control mb-3" id="private-pdf-title" name="title" maxlength="120" required>
                    <label class="form-label" for="private-pdf-file">PDF file</label>
                    <input class="form-control" id="private-pdf-file" name="pdf" type="file" accept="application/pdf,.pdf" aria-describedby="private-pdf-limit" required>
                    <p id="private-pdf-limit" class="form-text">Up to 1 MB.</p>
                    <div><button class="btn btn-primary py-2" type="submit">Add PDF</button></div>
                </form>
            </section>
        <?php endif; ?>
    </div>
    <section class="mb-4" aria-labelledby="download-members-heading">
        <h2 id="download-members-heading" class="h4">Members</h2>
        <?php if ($members === []): ?><p>No members yet.</p><?php endif; ?>
        <ul class="list-unstyled d-grid gap-2 member-downloads__entries">
            <?php foreach ($members as $member): ?>
                <li class="card card-body d-flex flex-lg-row gap-2 justify-content-between">
                    <div>
                        <h3 class="h5 mb-0"><?= e((string) $member['name']) ?><?php if ($member['revoked_at'] !== null): ?> <span class="badge text-bg-secondary">Access removed</span><?php endif; ?></h3>
                        <a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                            href="<?= e($memberWorkspace . '/' . (int) $member['id']) ?>"
                            aria-label="<?= e('Review saved access for ' . $member['name'] . ', member #' . (int) $member['id']) ?>">Review saved access · Member #<?= (int) $member['id'] ?></a>
                    </div>
                    <?php if ($member['revoked_at'] === null): ?>
                        <div class="d-flex gap-2 flex-wrap">
                            <form method="post" action="<?= $post ?>">
                                <?= csrf_input() ?>
                                <input type="hidden" name="member" value="<?= (int) $member['id'] ?>">
                                <button class="btn btn-outline-primary py-2" type="submit" name="action" value="issue_code" aria-label="<?= e('Issue sign-in code for ' . $member['name'] . ', member #' . (int) $member['id']) ?>">Issue sign-in code</button>
                            </form>
                            <details>
                                <summary class="btn btn-outline-secondary py-2" aria-label="<?= e('Remove ' . $member['name'] . ', member #' . (int) $member['id']) ?>">Remove member</summary>
                                <p class="mt-2">Remove all of this member’s downloads and invalidate their sign-in.</p>
                                <form method="post" action="<?= $post ?>">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="member" value="<?= (int) $member['id'] ?>">
                                    <button class="btn btn-danger py-2" type="submit" name="action" value="revoke_member">Confirm removal</button>
                                </form>
                            </details>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php if ($activeMembers !== [] && $assets !== []): ?>
        <section class="mb-4" aria-labelledby="grant-download-heading">
            <form class="card card-body" method="post" action="<?= $post ?>">
                <h2 id="grant-download-heading" class="h5">Give download access</h2>
                <p class="small text-muted">Check the member and PDF numbers when names or titles are similar.</p>
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="grant">
                <div class="row g-3 mb-3 member-downloads__grant-fields">
                    <div class="col-sm-4">
                        <label class="form-label" for="grant-download-member">Member</label>
                        <select class="form-select" style="min-height:44px;min-width:0" name="member" id="grant-download-member" required>
                            <option value="">Choose a member</option>
                            <?php foreach ($activeMembers as $member): ?><option value="<?= (int) $member['id'] ?>"><?= e('Member #' . (int) $member['id'] . ' · ' . $member['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="grant-download-file">Download</label>
                        <select class="form-select" style="min-height:44px;min-width:0" name="asset" id="grant-download-file" required>
                            <option value="">Choose a PDF</option>
                            <?php foreach ($assets as $asset): ?><option value="<?= (int) $asset['id'] ?>"><?= e('PDF #' . (int) $asset['id'] . ' · ' . $asset['label']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="grant-download-days">Access duration</label>
                        <select class="form-select" style="min-height:44px" name="days" id="grant-download-days" required>
                            <option value="0">Until removed</option><option value="7">7 days</option><option value="30">30 days</option>
                        </select>
                    </div>
                </div>
                <div><button class="btn btn-primary py-2" type="submit">Give access</button></div>
            </form>
        </section>
    <?php endif; ?>
    <section aria-labelledby="download-grants-heading">
        <h2 id="download-grants-heading" class="h4">Download access</h2>
        <?php if ($grants === []): ?><p>No download access has been granted.</p><?php endif; ?>
        <ul class="list-unstyled d-grid gap-2 member-downloads__entries">
            <?php foreach ($grants as $grant): ?>
                <?php $active = $grant['revoked_at'] === null && ($grant['expires_at'] === null || (int) $grant['expires_at'] > time()); ?>
                <li class="card card-body d-flex flex-lg-row gap-2 justify-content-between">
                    <div>
                        <h3 class="h5 mb-1" style="overflow-wrap:anywhere"><?= e((string) $grant['label']) ?></h3>
                        <p class="small text-muted mb-1"><span>PDF #<?= (int) $grant['asset_id'] ?></span> · <span>Member #<?= (int) $grant['member_id'] ?></span></p>
                        <p class="mb-0" style="overflow-wrap:anywhere"><?= e((string) $grant['name']) ?> · <?php if ($grant['revoked_at'] !== null): ?>Access removed<?php elseif (!$active): ?>Access expired<?php elseif ($grant['expires_at'] === null): ?>Until removed<?php else: ?>Ends <?= e(gmdate('M j, Y H:i', (int) $grant['expires_at'])) ?> UTC<?php endif; ?></p>
                    </div>
                    <details>
                        <summary class="btn btn-outline-secondary py-2" aria-label="<?= e(($active ? 'Remove access' : 'Restore access') . ' to PDF #' . (int) $grant['asset_id'] . ' for member #' . (int) $grant['member_id']) ?>"><?= $active ? 'Remove access' : 'Restore access' ?></summary>
                        <form method="post" action="<?= $post ?>">
                            <?= csrf_input() ?>
                            <input type="hidden" name="member" value="<?= (int) $grant['member_id'] ?>">
                            <input type="hidden" name="asset" value="<?= (int) $grant['asset_id'] ?>">
                            <input type="hidden" name="revision" value="<?= (int) $grant['revision'] ?>">
                            <?php if ($active): ?>
                                <p class="mt-2">This member will lose access to this PDF.</p>
                                <button class="btn btn-danger py-2" type="submit" name="action" value="revoke_grant">Confirm removal</button>
                            <?php else: ?>
                                <label class="form-label mt-2 mb-3">Access duration
                                    <select class="form-select" name="days" required>
                                        <option value="0">Until removed</option><option value="7">7 days</option><option value="30">30 days</option>
                                    </select>
                                </label>
                                <button class="btn btn-primary py-2" type="submit" name="action" value="restore_grant">Confirm restoration</button>
                            <?php endif; ?>
                        </form>
                    </details>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>
