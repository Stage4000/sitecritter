<?php
use App\Services\BlogLayoutSnapshot;

if (($template ?? null) === 'customer/blog-website-change' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$service, $website, $authUser, $canEdit] = $scope('service', 'website', 'authUser', 'canEdit');
    [$workspaceSection, $workspaceArticleIndex, $workspaceHasSiteRecord] = $scope('workspaceSection', 'workspaceArticleIndex', 'workspaceHasSiteRecord');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$approval, $candidate, $notice] = $scope('approval', 'candidate', 'notice');
}
$articlesPath = '/services/' . (int) $service['id'] . '/articles';
?>
<div class="site-workspace">
    <p><?= e($website['name']) ?></p>
    <h1>Review with approved articles</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <style>
        .blog-change { max-width: 62rem; overflow-wrap: anywhere; color: var(--dash-ink); }
        .blog-change :is(a, button, input, summary):focus-visible { outline: 3px solid var(--dash-action, currentColor); outline-offset: 3px; }
        .blog-change a { display: inline-flex; min-height: 44px; align-items: center; }
        .blog-change .change-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 21rem), 1fr)); gap: 1rem; }
        .blog-change section, .blog-change form {
            background: var(--dash-surface); border: 1px solid var(--dash-edge);
            padding: clamp(.9rem, 2vw, 1.5rem); border-radius: 1rem; min-width: 0;
        }
        .blog-change h2 { font-size: 1.2rem; font-weight: 700; margin: .75rem 0 .5rem; }
        .blog-change .change-mark {
            display: inline-grid; width: 2.5rem; height: 2.5rem; border-radius: .8rem; place-items: center;
            color: var(--dash-action); background: var(--dash-next);
        }
        .blog-change .change-mark svg { width: 1.4rem; height: 1.4rem; }
        .blog-change .change-swatch { width: 1.1rem; height: 1.1rem; margin-inline-end: .4rem; vertical-align: -.18em; }
        .blog-change > p { margin-block: 1rem; max-width: 68ch; }
        .blog-change summary { padding: .7rem 0; min-height: 44px; font-weight: 600; color: var(--dash-action); }
        .blog-change dl { margin-bottom: 0; }
        .blog-change :is(dd, li span) { font-size: .94rem; }
        .blog-change form p { max-width: 65ch; }
        .blog-change li { padding: .7rem 0; border-top: 1px solid var(--dash-edge); }
        .blog-change li span { display: block; color: var(--dash-muted); }
        .blog-change dd { margin-bottom: .85rem; }
        .blog-change form { margin-top: 1rem; background: var(--dash-next); }
        .blog-change label { display: flex; gap: .75rem; align-items: baseline; min-height: 44px; cursor: pointer; }
        .blog-change input { flex: none; width: 1.15rem; height: 1.15rem; accent-color: var(--dash-action); }
        .blog-change button { min-height: 44px; max-width: 100%; white-space: normal; }
    </style>
    <div class="blog-change">
        <a class="site-link" href="<?= e($articlesPath) ?>?check_release=1#article-selected-release">Back to the selected Blog release</a>
        <?php if ($notice !== null): ?>
            <p role="alert" class="alert alert-warning"><?= e($notice) ?></p>
            <a class="site-link" href="<?= e($articlesPath) ?>/website-change">Review again</a>
        <?php elseif ($candidate !== null && $approval !== null): ?>
            <?php $layout = $candidate['layout']; $appearance = $candidate['websiteAppearance']; ?>
            <p>Keep the writing, photos and layout from your last Blog release. Newer drafts and layout edits stay private.</p>
            <div class="change-grid">
                <section aria-labelledby="approved-writing">
                    <span class="change-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                            <path d="M12 6C9 4 5 4 2 4v14c3 0 7 0 10 2 3-2 7-2 10-2V4c-3 0-7 0-10 2Zm0 0v14"/>
                        </svg>
                    </span>
                    <h2 id="approved-writing">What stays</h2>
                    <p><?= e(BlogLayoutSnapshot::LABELS[$layout['layout']]) ?> layout · <?= $layout['showDetails'] ? 'Author and topic shown' : 'Author and topic hidden' ?></p>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($candidate['articles'] as $item): ?>
                            <li>
                                <strong><?= e($item['title']) ?></strong> · Version <?= (int)$item['revision'] ?>
                                <span><?= e($item['path']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($candidate['topics'] !== []): ?>
                        <details>
                            <summary>Topic archives (<?= count($candidate['topics']) ?>)</summary>
                            <ul class="list-unstyled">
                                <?php foreach ($candidate['topics'] as $path => $topic): ?>
                                    <li><?= e($topic['label']) ?><span><?= e($path) ?></span></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                </section>
                <section aria-labelledby="selected-appearance">
                    <span class="change-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                            <rect x="2" y="4" width="20" height="16" rx="3"/>
                            <path d="M2 9h20M6 14l3 2 4-5"/>
                        </svg>
                    </span>
                    <h2 id="selected-appearance">From the selected website</h2>
                    <p>The Blog pages will be rebuilt with these settings.</p>
                    <dl>
                        <dt>Website name</dt><dd><?= e($appearance['name']) ?></dd>
                        <dt>Accent color</dt>
                        <dd><svg class="change-swatch" aria-hidden="true" viewBox="0 0 20 20">
                            <circle cx="10" cy="10" r="9" stroke="currentColor" fill="<?= e($appearance['accent']) ?>"/>
                        </svg><?= e($appearance['accent']) ?></dd>
                        <dt>Footer</dt><dd><?= $appearance['footer_text'] === '' ? 'No footer text' : e($appearance['footer_text']) ?></dd>
                        <dt>Blog address</dt><dd><?= e($candidate['origin'] . '/blog/') ?></dd>
                    </dl>
                </section>
            </div>
            <form method="post" action="<?= e($articlesPath) ?>/website-change">
                <?= csrf_input() ?>
                <input type="hidden" name="approval" value="<?= e($approval) ?>">
                <input type="hidden" name="release_action" value="keep">
                <label><input type="checkbox" name="confirm" value="1" autocomplete="off" required>
                    I approve this Blog release with the articles and photos already selected.</label>
                <p>Live delivery still depends on hosting. Check any scheduled articles again after changing releases.</p>
                <button type="submit" class="btn btn-primary">Keep approved articles</button>
            </form>
        <?php endif; ?>
    </div>
</div>
