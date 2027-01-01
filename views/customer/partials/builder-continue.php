<?php
use App\View\BuilderTextSearch;

$searchIdentity = BuilderTextSearch::identity($authUser ?? null, $service, $website);
if ($searchIdentity === null) return;
$recentDraft = BuilderTextSearch::latest($website);
$searchBase = '/services/' . (int) $service['id'] . '/builder';
?>
<link rel="stylesheet" href="/assets/builder-find.css?v=saved-prices-2">
<script defer src="/assets/builder-find.js?v=saved-text-1"></script>
<section class="builder-continue" aria-label="Work on saved pages">
    <?php if ($recentDraft !== null): ?>
        <a class="builder-resume" href="<?= e($searchBase) ?>/pages/<?= (int) $recentDraft['id'] ?>#design">
            <span class="builder-resume-copy">
                <small>Recently updated</small>
                <strong dir="auto"><?= e($recentDraft['title']) ?></strong>
                <bdi dir="ltr"><?= e($recentDraft['slug']) ?></bdi>
            </span>
            <span class="builder-resume-action">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 15-1 6 6-1L21 8a2 2 0 0 0 0-3l-2-2a2 2 0 0 0-3 0ZM14 5l5 5"/></svg>
                Edit now
            </span>
        </a>
    <?php endif; ?>
    <?php require __DIR__ . '/builder-find-form.php'; ?>
</section>
