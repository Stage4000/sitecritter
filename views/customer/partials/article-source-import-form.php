<?php
$sourceAction = '/services/' . (int) $serviceId . '/articles/import-source';
?>
<form method="post" enctype="multipart/form-data" action="<?= e($sourceAction) ?>">
    <?= csrf_input() ?>
    <div class="mb-3">
        <label class="form-label" for="article-source-file">SiteCritter article source file</label>
        <input class="form-control" id="article-source-file" type="file" name="article_source" accept=".json,application/json" aria-describedby="article-source-help" required>
        <p class="form-text" id="article-source-help">Choose a JSON source downloaded from a saved SiteCritter article (up to 128 KB). Text and supported sections carry over; photos, publication and schedules do not.</p>
    </div>
    <div class="mb-3">
        <label class="form-label" for="article-source-destination">Destination article web address ending</label>
        <input class="form-control" id="article-source-destination" name="destination_slug" value="<?= e($destination ?? '') ?>" maxlength="150"
            pattern="[a-z0-9]+(-[a-z0-9]+)*" aria-describedby="article-source-destination-help" required>
        <p class="form-text" id="article-source-destination-help">For example, garden-notes. The old address isn’t reused automatically. No existing draft or live article is replaced.</p>
    </div>
    <button class="btn btn-primary" type="submit">Open in new draft editor</button>
</form>
