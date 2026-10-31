<?php
$content=(array)($article['content']??[]);$theme=(new \App\Services\BuilderSiteSettings())->hydrate($website['theme_json']??null);$accent=(string)($theme['accent']??'#124a83');if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$accent)){$accent='#124a83';}
$photo=$selectedAsset??null;$photoPath=is_array($photo)?(string)($photo['public_path']??''):'';
if(!preg_match('~^/[A-Za-z0-9/_.,-]+$~D',$photoPath)||str_starts_with($photoPath,'//')||str_contains($photoPath,'..')){$photoPath='';}
?>
<div class="site-workspace"><p><?= e($website['name']) ?></p><h1>Preview saved draft</h1><?php require __DIR__.'/partials/site-navigation.php';require __DIR__.'/partials/article-style.php'; ?>
<p class="article-notice"><strong>Private preview — not published.</strong> This shows the last saved version, not unsaved changes in another tab. The final blog layout will be configured separately.</p>
<a class="site-link" href="/services/<?= e((string)$service['id']) ?>/articles/<?= e((string)$article['id']) ?>">Back to draft</a>
<article style="border-top:4px solid <?= e($accent) ?>;margin-top:24px;padding-top:16px"><h2><?= e((string)($content['title']??'')) ?></h2>
<?php if(($content['author_name']??'')!==''): ?><p>By <?= e((string)$content['author_name']) ?></p><?php endif; ?><?php if(($content['category']??'')!==''): ?><p>Topic: <?= e((string)$content['category']) ?></p><?php endif; ?>
<?php if($photoPath!==''): ?><img class="article-photo" src="<?= e($photoPath) ?>" alt="<?= e((string)($content['alt_text']??$photo['alt_text']??'')) ?>"><?php endif; ?>
<?php if(($content['summary']??'')!==''): ?><p><?= e((string)$content['summary']) ?></p><?php endif; ?><div class="article-preview-body"><?= e((string)($content['body']??'')) ?></div></article>
<details><summary>Search appearance preview</summary><p>This is a preview, not a promise of how search engines will display it.</p><strong><?= e((string)(($content['seo_title']??'')?:($content['title']??''))) ?></strong><p><?= e((string)(($content['seo_description']??'')?:($content['summary']??''))) ?></p></details></div>
