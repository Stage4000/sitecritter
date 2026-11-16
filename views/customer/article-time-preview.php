<?php
$articleId = isset($article['id']) ? (int) $article['id'] : null;
$base = '/services/' . (int) $service['id'] . '/articles/time-preview';
$cancel = $base . ($articleId === null ? '' : '?article=' . $articleId);
?>
<div class="site-workspace">
<p><?= e($website['name']) ?></p><h1>Check a publication time</h1>
<?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
<p><strong>Time preview only — nothing is scheduled or published.</strong></p>
<p>Your article edits stay in the original editor tab. This check does not save the article or a publication time. Return to that tab to continue writing.</p>
<?php if ($notice !== ''): ?><div class="article-notice" role="alert"><?= e($notice) ?><?php if ($localTime !== ''): ?><p>Entered date and time: <?= e($localTime) ?></p><?php endif; ?></div><?php endif; ?>
<?php if ($timeResult !== null): ?>
<section class="article-notice" aria-labelledby="time-result-heading" role="status">
<h2 id="time-result-heading">Time check result</h2>
<p>Entered time: <strong><?= e($localTime) ?></strong> in <strong><?= e($timezone) ?></strong>.</p>
<?php if ($timeResult['status'] === 'unique'): ?>
<p>This time has one UTC interpretation: <time datetime="<?= e($timeResult['instants'][0]['utc']) ?>"><?= e($timeResult['instants'][0]['utc']) ?></time>.</p>
<p><?= e(match ($timeResult['relativeToNow']) {
    'past' => 'This time is in the past.',
    'present' => 'This time matches the reference clock.',
    default => 'This time is in the future.',
}) ?> This is a preview, not a saved schedule.</p>
<?php elseif ($timeResult['status'] === 'nonexistent'): ?>
<p><strong>This local time does not exist because the clocks change.</strong> Choose another time and check again. We have not moved your time forward.</p>
<?php else: ?>
<p><strong>This local time happens more than once because the clocks change.</strong> No occurrence has been selected. Choose a time outside the repeated period and check again.</p>
<ul><?php foreach ($timeResult['instants'] as $instant): ?><li><time datetime="<?= e($instant['utc']) ?>"><?= e($instant['utc']) ?></time></li><?php endforeach; ?></ul>
<?php endif; ?>
</section>
<?php endif; ?>
<form class="article-form" method="get" action="<?= e($base) ?>">
<?php if ($articleId !== null): ?><input type="hidden" name="article" value="<?= $articleId ?>"><?php endif; ?>
<input type="hidden" name="check" value="1">
<label for="publication-local-time">Date and local time</label>
<input type="datetime-local" id="publication-local-time" name="local_time" required value="<?= e($localTime) ?>" aria-describedby="publication-time-help">
<small id="publication-time-help">Enter the time as shown on a clock in the timezone you choose below.</small>
<label for="publication-timezone">Timezone for this check</label>
<select id="publication-timezone" name="timezone" required aria-describedby="publication-zone-help">
<option value="">Choose a timezone</option>
<?php if ($timezone !== '' && !in_array($timezone, $timezones, true)): ?><option selected value="<?= e($timezone) ?>"><?= e($timezone) ?> (choose a listed timezone)</option><?php endif; ?>
<?php foreach ($timezones as $zone): ?><option value="<?= e($zone) ?>"<?= $zone === $timezone ? ' selected' : '' ?>><?= e(str_replace('_', ' ', $zone)) ?></option><?php endforeach; ?>
</select>
<small id="publication-zone-help">Choose UTC or a named area and city. This choice is only for this check; no website timezone is saved.</small>
<div class="article-actions"><button type="submit">Check time</button><a class="site-link" href="<?= e($cancel) ?>">Cancel time check</a></div>
</form>
<p>Cancel clears this check. You can also use Back in this tab or close it. Your article remains in its original tab; save your draft there when ready.</p>
</div>
