<?php
$photoStartUrl = '/services/' . (int) $service['id'] . '/media/photo-page';
if ($photoPageQuery !== []) { $photoStartUrl .= '?' . http_build_query($photoPageQuery, '', '&', PHP_QUERY_RFC3986); }
?>
<link rel="stylesheet" href="/assets/media-page-start.css?v=1">
<?php if (isset($photoStartId)): ?>
    <form method="post" action="<?= e($photoStartUrl) ?>">
        <?= csrf_input() ?>
        <input type="hidden" name="website_service" value="<?= (int) $service['id'] ?>">
        <input type="hidden" name="title" value="Gallery">
        <input type="hidden" name="photos[]" value="<?= (int) $photoStartId ?>">
        <button class="photo-page-start" aria-labelledby="photo-start-title" aria-describedby="photo-start-help" type="submit" name="action" value="update">
<?php else: ?>
    <a class="photo-page-start" aria-labelledby="photo-start-title" aria-describedby="photo-start-help" href="<?= e($photoStartUrl) ?>">
<?php endif; ?>
    <svg aria-hidden="true" width="40" height="40" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8">
        <path d="M8 24 5 11q-.5-2 2-2.5L26 4"/><rect x="10" y="10" width="25" height="23" rx="4"/>
        <circle cx="18" cy="17" r="2.3"/><path d="m11 28 6-5 4 3 7-8 7 8"/>
    </svg>
    <span><strong id="photo-start-title"><?= isset($photoStartId) ? 'Create a page with this photo' : 'Create a photo page' ?></strong>
        <span id="photo-start-help">Arrange images from Media, then edit the page in Builder.</span>
    </span>
    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
        <path d="M3 10h13m-5-5 5 5-5 5"/>
    </svg>
<?php if (isset($photoStartId)): ?>
        </button>
    </form>
<?php else: ?>
    </a>
<?php endif; ?>
