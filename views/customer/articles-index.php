<div class="site-workspace">
<p><?= e($website['name']) ?></p><h1>Articles</h1><?php require __DIR__.'/partials/site-navigation.php'; ?>
<p>Write and save articles here without changing your website’s design.</p><p>Articles in this workspace are private drafts. Publishing is not available in this version.</p>
<a class="site-link" href="/services/<?= e((string)$service['id']) ?>/articles/new">Write an article</a>
<?php if($articles===[]): ?><h2><?= $before===null?'Your first article starts here':'No older articles' ?></h2><p>Choose Write an article, add a title and your story, then save your draft. You can preview it before anything goes live.</p>
<?php else: ?><h2>Saved drafts</h2><?php foreach($articles as $item): ?><a class="message-card" href="/services/<?= e((string)$service['id']) ?>/articles/<?= e((string)$item['id']) ?>"><strong><?= e((string)$item['title']) ?></strong><span>Draft · Not published</span><span>Saved <?= e((string)$item['updated_at']) ?> (server time)</span><span>Open draft</span></a><?php endforeach; endif; ?>
<nav aria-label="Article pages"><?php if($before!==null): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/articles">Newest articles</a><?php endif; ?><?php if(($nextBefore??null)!==null): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/articles?before=<?= e((string)$nextBefore) ?>">Older articles</a><?php endif; ?></nav>
</div>
