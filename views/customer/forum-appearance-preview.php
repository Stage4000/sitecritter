<?php
$forumPath = '/services/' . (int)$service['id'] . '/forum';
$categorySample = ['id'=>1,'name'=>'Introductions','description'=>"A place to meet and ask questions.\nSample text, not a saved category.",'archived'=>false,'revision'=>1];
$archivedSample = ['id'=>2,'name'=>'Past events','description'=>'A sample archived topic.','archived'=>true,'revision'=>1];
$threadSample = ['id'=>1,'title'=>'Welcome to the community','locked'=>false,'category'=>$categorySample];
$categoryRenderer = new \App\Services\ForumCategoryRenderer();
$threadRenderer = new \App\Services\ForumThreadRenderer();
?>
<div class="site-workspace forum-workspace forum-appearance-preview" style="--accent:<?= e($forumAccent) ?>">
    <?php
    $forumWorkspaceTitle = 'Forum appearance preview';
    $forumWorkspaceDescription = 'Preview sample discussion screens with the saved website accent. Nothing is saved or published here.';
    $forumWorkspaceSection = 'appearance';
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <p class="forum-section-context">Sample discussions only. No actual categories, threads, replies, reports or members are shown.</p>
    <nav aria-label="Appearance preview actions">
        <a class="site-link" href="/services/<?= (int)$service['id'] ?>/builder" target="_blank" rel="noopener">Edit design in Builder (new tab)</a>
        <a class="site-link" href="<?= e($forumPath) ?>">Manage community</a>
        <a class="site-link" href="<?= e($forumPath) ?>">Close preview</a>
    </nav>
    <details class="forum-opening-message">
        <summary>About this preview</summary>
        <p>Builder controls appearance and layout. Manage community handles saved discussion data. Sample links jump between component examples, not saved records.</p>
        <p>Font and reading colors follow the shared workspace styles. Broader site typography and background customization are not included.</p>
    </details>
    <nav aria-label="Sample screens">
        <a class="site-link" href="#sample-index">Sample index</a>
        <a class="site-link" href="#sample-category">Sample category</a>
        <a class="site-link" href="#sample-thread">Sample thread</a>
    </nav>
    <section id="sample-index" tabindex="-1" aria-labelledby="sample-index-heading" class="my-4">
        <h2 class="h4" id="sample-index-heading">Sample forum index</h2>
        <ul class="forum-categories">
            <?= $categoryRenderer->render((int)$service['id'], $categorySample, true) ?>
            <?= $categoryRenderer->render((int)$service['id'], $archivedSample, true) ?>
        </ul>
    </section>
    <section id="sample-category" tabindex="-1" aria-labelledby="sample-category-heading" class="my-4">
        <h2 class="h4" id="sample-category-heading">Sample category view</h2>
        <ul class="forum-threads">
            <?= $threadRenderer->render((int)$service['id'], $threadSample, true) ?>
            <?= $threadRenderer->render((int)$service['id'], array_replace($threadSample, ['id'=>2,'title'=>'An earlier conversation','locked'=>true]), true) ?>
        </ul>
    </section>
    <section id="sample-thread" tabindex="-1" aria-labelledby="sample-thread-heading" class="my-4">
        <h2 class="h4" id="sample-thread-heading">Sample thread: Welcome to the community</h2>
        <div class="card card-body">
            <h3 class="h5">Sample opening message</h3>
            <p class="forum-description mb-0">Introduce yourself and share a question. This is sample text, with no participation or moderation actions.</p>
        </div>
        <a class="site-link mt-3" href="#sample-category">Back to sample category</a>
    </section>
</div>
