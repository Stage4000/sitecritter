<div class="site-workspace forum-workspace forum-publication">
    <link rel="stylesheet" href="/assets/forum-publication.css">
    <?php
    $forumWorkspaceTitle = 'Review public discussions';
    $forumWorkspaceDescription = 'Check the exact opening messages and visitor address before publishing.';
    $forumWorkspaceSection = 'publication';
    $forumWorkspaceBack = ['href'=>$selectionUrl, 'label'=>'Back to selection'];
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <?php if (($publicationPausedReason ?? null) !== null): ?><p class="alert alert-warning" role="status"><?= e($publicationPausedReason) ?></p><?php endif; ?>
    <section class="card card-body mb-4" aria-labelledby="publication-address-heading">
        <h2 class="h5" id="publication-address-heading">Visitor address</h2>
        <p class="forum-publication-url"><a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($publicUrl) ?></a></p>
        <p>This publication uses the platform address shown here. Reading these discussions on a custom domain and member participation are not included.</p>
        <p class="mb-0"><?= $publication['state'] === 'published' ? 'The current published copy stays unchanged while you review this replacement.' : 'This address does not show this private review until you publish it.' ?></p>
    </section>
    <div class="forum-publication-next mb-4"><a class="btn btn-outline-primary" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener noreferrer">Open private reading preview (new tab)</a><p class="text-muted small mb-0">The preview uses the selected content and saved site typography. It keeps this review open.</p></div>
    <section aria-labelledby="publication-review-content"><h2 class="h4" id="publication-review-content">Content to publish (<?= count($ids) ?> <?= count($ids) === 1 ? 'thread' : 'threads' ?>)</h2>
        <p>Replies, reports and author information are excluded. Changes to the private Forum will require a new review.</p>
        <details class="forum-opening-message" open><summary>Category names and descriptions included</summary>
            <?php foreach ($snapshot['categories'] as $reviewCategory): ?><section class="mb-3"><h3 class="h5"><?= e($reviewCategory['name']) ?></h3><p class="forum-description mb-0"><?= e($reviewCategory['description']) ?></p></section><?php endforeach; ?>
        </details>
        <?php foreach ($snapshot['threads'] as $entry): ?>
            <article class="card card-body mb-3"><p class="small text-muted mb-1"><?php foreach ($snapshot['categories'] as $reviewCategory): if ($reviewCategory['id'] === $entry['categoryId']): ?><?= e($reviewCategory['name']) ?><?php break; endif; endforeach; ?></p><h3 class="h5"><?= e($entry['title']) ?></h3><p class="forum-description mb-0"><?= e($entry['body']) ?></p></article>
        <?php endforeach; ?>
    </section>
    <section class="card card-body mt-4" aria-labelledby="publication-confirmation-heading">
        <h2 class="h5" id="publication-confirmation-heading"><?= $publication['state'] === 'published' ? 'Publish this replacement' : 'Publish these discussions' ?></h2>
        <form method="post" action="<?= e($publicationPath) ?>" class="d-grid gap-3">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="publish">
            <input type="hidden" name="expected_revision" value="<?= (int) $expectedRevision ?>">
            <input type="hidden" name="fingerprint" value="<?= e($fingerprint) ?>">
            <input type="hidden" name="q" value="<?= e($search) ?>">
            <?php if ($before !== null): ?><input type="hidden" name="before" value="<?= (int) $before ?>"><?php endif; ?>
            <?php foreach ($ids as $selectedId): ?><input type="hidden" name="selected[]" value="<?= (int) $selectedId ?>"><?php endforeach; ?>
            <label class="forum-publication-choice"><input type="checkbox" name="confirm_publish" value="1" required<?= empty($canPublish) ? ' disabled' : '' ?>><span>I have reviewed this content and visitor address. Make this copy available to anyone with the link.</span></label>
            <div><button class="btn btn-primary" type="submit"<?= empty($canPublish) ? ' disabled' : '' ?>>Publish public discussions</button></div>
            <p class="text-muted small mb-0">Later private edits will stay private until you explicitly review and publish another copy.</p>
        </form>
    </section>
</div>
