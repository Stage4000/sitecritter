<?php
if (($template ?? null) === 'customer/builder-starter-pages' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$base, $path, $plan, $review, $errors, $notice, $selection, $show, $document, $update] = $scope(
        'base', 'path', 'plan', 'review', 'errors', 'notice', 'selection', 'show', 'document', 'update'
    );
}
?>
<link rel="stylesheet" href="/assets/builder-starter-pages.css?v=2">
<?php if (isset($notice)): ?>
    <section class="site-workspace starter-import" aria-labelledby="import-title">
        <h1 id="import-title">Add starter pages</h1>
        <p role="alert"><?= e($notice) ?></p>
        <a class="btn btn-outline-primary" href="<?= e($base) ?>"><?= $base === '/dashboard' ? 'Go to dashboard' : 'Back to Builder' ?></a>
    </section>
    <?php return; ?>
<?php endif; ?>
<?php
$starter = $plan['template'];
$chosen = array_filter($plan['options'], static fn (array $option): bool => $option['selected']);
$initial = reset($chosen) ?: reset($plan['options']);
$count = count($chosen);
$editingLinks = count(array_filter($plan['options'], static fn (array $page): bool => $page['link'] !== '')) > 0;
$previewPath = $base . '/pages/create?design_preview=1&template_page_id=';
?>
<?php if ($review): ?>
    <link rel="stylesheet" href="/assets/builder-starter-review.css?v=1">
    <script src="/assets/builder-starter-review.js?v=1" defer></script>
<?php else: ?>
    <script src="/assets/builder-starter-pages.js?v=1" defer></script>
<?php endif; ?>
<section class="site-workspace starter-import" aria-labelledby="import-title" data-starter-import>
    <div class="si-rail">
        <a href="<?= e($base) ?>#builder-starters"><span aria-hidden="true">←</span> Page starters</a>
        <span>Step <?= $review ? '2' : '1' ?> of 2
            <span class="si-steps" aria-hidden="true"><i></i><i<?= $review ? ' class="si-current"' : '' ?>></i></span>
        </span>
    </div>
    <header class="si-heading">
        <div class="si-art"><?php require __DIR__ . '/partials/builder-starter-art.php'; ?></div>
        <div>
            <p class="si-label"><?= e($starter['name']) ?></p>
            <h1 id="import-title"><?= $review ? 'Review your drafts' : 'Choose pages to add' ?></h1>
            <p><strong><?= e($plan['siteName']) ?></strong> keeps its theme and <?= (int) $plan['existing'] ?> saved <?= $plan['existing'] === 1 ? 'page' : 'pages' ?>. Nothing goes live here.</p>
        </div>
    </header>
    <?php if ($errors): ?>
        <section class="si-errors" tabindex="-1" autofocus aria-labelledby="si-error-heading" role="alert">
            <h2 id="si-error-heading">Check your selection</h2>
            <ul>
                <?php foreach ($errors as $key => $message): ?>
                    <li><a href="#<?= e($key) ?>"><?= e($message) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <?php if ($review): ?>
        <?php require __DIR__ . '/partials/builder-starter-review.php'; ?>
    <?php else: ?>
    <div class="si-layout">
        <form method="post" action="<?= e($path) ?>" autocomplete="off" novalidate>
            <?= csrf_input() ?>
            <input type="hidden" name="design_version" value="<?= e($plan['designVersion']) ?>">
            <div class="si-choices">
                <h2 id="selection" tabindex="-1">Pages in this design</h2>
                <button type="button" class="si-link" data-select-all hidden>Select all</button>
            </div>
            <p class="si-note">Select a page to set its title and web address. We’ll check the buttons between pages before you add them.</p>
            <div class="si-list">
                <?php foreach ($plan['options'] as $option): ?>
                    <?php
                    $id = $option['id'];
                    $name = $option['sample'];
                    $titleKey = 'title_' . $id;
                    $slugKey = 'slug_' . $id;
                    $take = 'take_' . $id;
                    $sample = $previewPath . $id;
                    ?>
                    <section class="si-page" aria-labelledby="si-name-<?= $id ?>">
                        <div class="si-row">
                            <label class="si-pick" for="<?= $take ?>">
                                <input type="checkbox" id="<?= $take ?>" name="<?= $take ?>" value="1" data-pick<?= $option['selected'] ? ' checked' : '' ?>
                                       <?= isset($errors[$take]) ? 'aria-invalid="true" aria-describedby="error-' . $take . '"' : '' ?>>
                                <span>
                                    <span id="si-name-<?= $id ?>"><?= e($name) ?></span>
                                    <small><?= e($option['from']) ?><?= $option['occupied'] ? ' · Address in use' : '' ?></small>
                                </span>
                            </label>
                            <a class="si-open" href="<?= e($sample) ?>" target="_blank" rel="noopener noreferrer"
                               data-sample="<?= e($name) ?>" aria-label="Preview <?= e($name) ?> sample in a new tab">Preview <span aria-hidden="true">↗</span></a>
                            <button type="button" class="si-show" hidden data-show aria-controls="si-preview"
                                    aria-pressed="<?= $initial['id'] === $id ? 'true' : 'false' ?>"
                                    aria-label="Preview <?= e($name) ?> sample here">Preview</button>
                        </div>
                        <?php if (isset($errors[$take])): ?><p class="si-error" id="error-<?= $take ?>"><?= e($errors[$take]) ?></p><?php endif; ?>
                        <div class="si-fields">
                            <div>
                                <label for="<?= $titleKey ?>">Page title<span class="visually-hidden"> for <?= e($name) ?></span></label>
                                <input type="text" id="<?= $titleKey ?>" name="<?= $titleKey ?>" maxlength="255" value="<?= e($option['title']) ?>"
                                       <?= isset($errors[$titleKey]) ? 'aria-invalid="true" aria-describedby="error-' . $titleKey . '"' : '' ?>>
                                <?php if (isset($errors[$titleKey])): ?><p class="si-error" id="error-<?= $titleKey ?>"><?= e($errors[$titleKey]) ?></p><?php endif; ?>
                            </div>
                            <div>
                                <label for="<?= $slugKey ?>">Page address<span class="visually-hidden"> for <?= e($name) ?></span></label>
                                <input type="text" id="<?= $slugKey ?>" name="<?= $slugKey ?>" maxlength="255" autocapitalize="none" spellcheck="false"
                                       value="<?= e($option['slug']) ?>"<?= isset($errors[$slugKey]) ? ' aria-invalid="true"' : '' ?>
                                       aria-describedby="hint-<?= $slugKey ?><?= isset($errors[$slugKey]) ? ' error-' . $slugKey : '' ?>">
                                <small id="hint-<?= $slugKey ?>"><?= $option['occupied'] ? 'Suggested alternative' : 'Suggested' ?> <?= e($option['suggested']) ?></small>
                                <?php if (isset($errors[$slugKey])): ?><p class="si-error" id="error-<?= $slugKey ?>"><?= e($errors[$slugKey]) ?></p><?php endif; ?>
                            </div>
                            <?php require __DIR__ . '/partials/builder-starter-opening.php'; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
            <?php if ($plan['addresses']): ?>
                <details class="si-connect" data-connect<?= $editingLinks ? ' open' : '' ?>>
                    <summary>Link to saved pages instead</summary>
                    <p class="si-note">Skipping part of this design? Send its buttons to a page you already have. Only links to skipped pages change.</p>
                    <?php foreach ($plan['options'] as $option): ?>
                        <?php $key = 'link_' . $option['id']; ?>
                        <div data-destination="take_<?= (int) $option['id'] ?>">
                            <label for="<?= $key ?>">Buttons to <?= e($option['sample']) ?> (<?= e($option['from']) ?>)</label>
                            <?php if (count($plan['addresses']) <= 50): ?>
                                <select id="<?= $key ?>" name="<?= $key ?>"<?= isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="error-' . $key . '"' : '' ?>>
                                    <option value="">Keep <?= e($option['from']) ?></option>
                                    <?php foreach ($plan['addresses'] as $address): ?>
                                        <option value="<?= e($address) ?>"<?= $option['link'] === $address ? ' selected' : '' ?>><?= e($address) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input id="<?= $key ?>" type="text" name="<?= $key ?>" value="<?= e($option['link']) ?>" list="si-addresses" placeholder="Keep <?= e($option['from']) ?>"
                                       maxlength="255" spellcheck="false" autocapitalize="none"<?= isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="error-' . $key . '"' : '' ?>>
                            <?php endif; ?>
                            <?php if (isset($errors[$key])): ?><p class="si-error" id="error-<?= $key ?>"><?= e($errors[$key]) ?></p><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if (count($plan['addresses']) > 50): ?>
                        <datalist id="si-addresses">
                            <?php foreach ($plan['addresses'] as $address): ?><option value="<?= e($address) ?>"></option><?php endforeach; ?>
                        </datalist>
                    <?php endif; ?>
                </details>
            <?php endif; ?>
            <label class="si-hide">
                <input type="checkbox" name="hide" value="1"<?= $plan['hidden'] ? ' checked' : '' ?>>
                <span>Leave these pages out of automatic navigation<small>People with a link can still visit after publication.</small></span>
            </label>
            <div class="si-actions">
                <button type="submit" name="action" value="review" class="btn btn-primary">Review pages <span aria-hidden="true">→</span></button>
                <span class="si-count" role="status" data-count hidden></span>
            </div>
        </form>
        <aside id="si-preview" class="si-preview" aria-label="Sample layout" hidden>
            <div class="si-caption">
                <h2><span class="si-label">Sample</span><span data-sample-title aria-live="polite"><?= e($initial['sample']) ?></span></h2>
                <a href="<?= e($previewPath . $initial['id']) ?>" target="_blank" rel="noopener noreferrer" data-full>Full size <span aria-hidden="true">↗</span><span class="visually-hidden"> in a new tab</span></a>
            </div>
            <div class="si-window">
                <iframe sandbox="" tabindex="-1" inert title="Sample page layout" referrerpolicy="no-referrer"></iframe>
                <span data-loading role="status" hidden>Loading sample…</span>
            </div>
            <p class="si-note">Original sample content. Your titles and addresses are shown in the list.</p>
        </aside>
    </div>
    <?php endif; ?>
</section>
