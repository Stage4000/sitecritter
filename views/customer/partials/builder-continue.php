<?php
use App\View\BuilderTextSearch;

$searchIdentity = BuilderTextSearch::identity($authUser ?? null, $service, $website);
if ($searchIdentity === null) return;
$recentDraft = BuilderTextSearch::latest($website);
$searchBase = '/services/' . (int) $service['id'] . '/builder';
?>
<link rel="stylesheet" href="/assets/builder-find.css?v=saved-prices-2">
<script defer src="/assets/builder-find.js?v=saved-text-1"></script>
<link rel="stylesheet" href="/assets/builder-photos.css?v=uses-1">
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
    <form method="post" action="<?= e($searchBase) ?>/find" class="photo-review-entry">
        <?= csrf_input() ?>
        <input type="hidden" name="identity" value="<?= e($searchIdentity) ?>">
        <button type="submit" name="photos" value="all" aria-describedby="saved-photos-summary">
            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                <rect x="2" y="3" width="20" height="14" rx="3"/><path d="m3 15 5-5 4 4 3-3 6 5M3 21h11m3 0h4"/><circle cx="16.5" cy="7.5" r="1.4"/>
            </svg>
            Review photo descriptions
            <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10h14m-6-6 6 6-6 6"/></svg>
        </button>
        <span id="saved-photos-summary">Check how each photo is described across saved pages.</span>
    </form>
</section>
