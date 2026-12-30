<?php
if (($template ?? null) === 'public/learning' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$articles, $articleKey, $authUser] = $scope('articles', 'articleKey', 'authUser');
}
$article = $articleKey !== null ? $articles[$articleKey] : null;
?>
<link rel="stylesheet" href="/assets/public-learning.css?v=1">
<div class="learning-page">
    <div class="container">
        <nav class="learning-crumb" aria-label="Breadcrumb">
            <a href="/"><?= $authUser ? 'Workspace' : 'Home' ?></a><span aria-hidden="true">/</span>
            <?php if ($article !== null): ?>
                <a href="/learn">Field notes</a><span aria-hidden="true">/</span><span aria-current="page"><?= e($article['title']) ?></span>
            <?php else: ?>
                <span aria-current="page">Field notes</span>
            <?php endif; ?>
        </nav>
        <?php if ($article === null): ?>
            <header class="learning-masthead">
                <div>
                    <p class="learning-kicker">The SiteCritter blog · Field notes</p>
                    <h1>Make your next page better.</h1>
                    <p>Short, practical guides for people building real websites. Start with writing, photos, planning, preparing a website move or checking your site before you share it.</p>
                </div>
                <aside class="learning-index-mark">
                    <svg viewBox="0 0 160 124" fill="none" aria-hidden="true">
                        <rect x="13" y="16" width="113" height="90" rx="12" stroke="currentColor" stroke-width="3"/>
                        <path d="M28 39h81M28 49h51M28 67h50M28 78h32M28 89h44" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                        <rect x="87" y="61" width="58" height="46" rx="9" fill="var(--learning-paper)" stroke="currentColor" stroke-width="3"/>
                        <path d="m99 83 9 9 24-25" stroke="var(--learning-accent)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <p><?= count($articles) ?> practical guides.<br>One useful idea at a time.</p>
                </aside>
            </header>
            <section class="learning-library" aria-labelledby="learning-library-heading">
                <h2 id="learning-library-heading">Explore the guides</h2>
                <div class="learning-card-grid">
                    <?php foreach ($articles as $key => $item): ?>
                        <article class="learning-card">
                            <div class="learning-meta"><span><?= e($item['category']) ?></span><span><?= (int) $item['minutes'] ?> min read</span></div>
                            <h3><?= e($item['title']) ?></h3>
                            <p><?= e($item['description']) ?></p>
                            <a class="learning-card-link" href="/learn/<?= e($key) ?>" aria-label="Read guide: <?= e($item['title']) ?>">Read guide <span aria-hidden="true">↗</span></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php else: ?>
            <article class="learning-article">
                <header class="learning-article-header">
                    <div class="learning-meta"><span><?= e($article['category']) ?></span><span><?= (int) $article['minutes'] ?> min read</span></div>
                    <h1><?= e($article['title']) ?></h1>
                    <p><?= e($article['intro']) ?></p>
                </header>
                <div class="learning-article-grid">
                    <nav class="learning-on-page" aria-label="On this page">
                        <p class="learning-kicker">On this page</p>
                        <?php foreach ($article['sections'] as $i => $section): ?>
                            <a href="#lesson-<?= (int) ($i + 1) ?>"><?= e($section['title']) ?></a>
                        <?php endforeach; ?>
                        <a href="#guide-checklist">Your checklist</a>
                    </nav>
                    <div class="learning-reading">
                        <?php foreach ($article['sections'] as $i => $section): ?>
                            <section id="lesson-<?= (int) ($i + 1) ?>" tabindex="-1">
                                <p class="learning-kicker">0<?= (int) ($i + 1) ?></p>
                                <h2><?= e($section['title']) ?></h2>
                                <p><?= e($section['body']) ?></p>
                                <aside class="learning-example"><p class="learning-kicker">In practice</p><p><?= e($section['example']) ?></p></aside>
                            </section>
                        <?php endforeach; ?>
                        <section id="guide-checklist" class="learning-checklist" tabindex="-1">
                            <p class="learning-kicker">Before you move on</p>
                            <h2>Your checklist</h2>
                            <ul>
                                <?php foreach ($article['checklist'] as $item): ?>
                                    <li><?= e($item) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    </div>
                </div>
            </article>
            <section class="learning-library" aria-labelledby="related-learning-heading">
                <h2 id="related-learning-heading">Keep learning</h2>
                <div class="learning-card-grid">
                    <?php foreach (array_diff_key($articles, [$articleKey => true]) as $key => $item): ?>
                        <article class="learning-card">
                            <div class="learning-meta"><span><?= e($item['category']) ?></span><span><?= (int) $item['minutes'] ?> min read</span></div>
                            <h3><a href="/learn/<?= e($key) ?>"><?= e($item['title']) ?></a></h3>
                            <p><?= e($item['description']) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
        <aside class="learning-footer">
            <div><p class="learning-kicker">Find your workspace</p><h2>Ready to put your ideas to work?</h2><p><?= $authUser ? 'Apply these ideas to your own website. The tools you can use depend on your service and access.' : 'Explore current plans and designs, or sign in to your existing account. Account creation alone does not place an order.' ?></p></div>
            <div><?php if ($authUser): ?><a class="learning-primary" href="/">Return to your workspace</a><?php else: ?><a class="learning-primary" href="/#website-plans">Explore SiteCritter</a><a href="/login">Sign in</a><?php endif; ?></div>
        </aside>
    </div>
</div>
