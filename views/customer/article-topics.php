<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/article-topics' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$actionsAllowed, $article, $articleBase, $articleCount, $articles] = $scope('actionsAllowed', 'article', 'articleBase', 'articleCount', 'articles');
    [$authUser, $canEdit, $change, $destination, $entry] = $scope('authUser', 'canEdit', 'change', 'destination', 'entry');
    [$fields, $key, $label, $matchingCount, $message] = $scope('fields', 'key', 'label', 'matchingCount', 'message');
    [$nextBefore, $nextTopicAfter, $notice, $query, $review] = $scope('nextBefore', 'nextTopicAfter', 'notice', 'query', 'review');
    [$selectedId, $selection, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('selectedId', 'selection', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$topicAction, $topicCount, $topicHidden, $topicName, $topics] = $scope('topicAction', 'topicCount', 'topicHidden', 'topicName', 'topics');
    [$topicsBase, $unclassifiedCount, $value, $website, $workspaceArticleIndex] = $scope('topicsBase', 'unclassifiedCount', 'value', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$articleBase = '/services/' . (int)$service['id'] . '/articles';
$topicsBase = $articleBase . '/topics';
$topicHidden = static function(array $fields): void {
    foreach ($fields as $key=>$value) {
        echo '<input type="hidden" name="' . e($key) . '" value="' . e((string)$value) . '">';
    }
};
$topicName = static fn(string $label): string=>$label === '' ? 'No topic' : $label;
?>
<div class="site-workspace article-topics-workspace">
<p><?= e($website['name']) ?></p>
<h1>Organize article topics</h1>
<?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
<link rel="stylesheet" href="/assets/article-topics.css?v=article-topics-1">
<p class="article-notice"><strong>Group your saved drafts.</strong> Choose drafts, review their new topic, then confirm.
Every changed draft gets a new saved version. Active private time plans are cancelled and pending release approvals need a fresh review.
Your published articles stay as they are.</p>
<nav class="article-actions" aria-label="Article organization workflow">
<a class="site-link" href="<?= e($articleBase) ?>">Saved drafts</a>
<a class="site-link" href="<?= e($articleBase . '/new') ?>" target="_blank" rel="noopener">Write an article (new tab)</a>
<a class="site-link" href="#topic-drafts">Choose drafts to organize</a>
</nav>
<?php if ($notice !== ''): ?>
<div class="article-notice" role="alert"><?= e($notice) ?>
<a class="site-link" href="<?= e($query->url((int)$service['id'], ['before'=>null])) ?>" target="_blank" rel="noopener">Open current topics in a new tab</a>
</div>
<?php endif; ?>
<section aria-labelledby="topic-directory-heading" class="topic-directory">
<h2 id="topic-directory-heading">Topics used by this website</h2>
<p><?= (int)$articleCount ?> saved drafts · <?= (int)$topicCount ?> exact topics · <?= (int)$unclassifiedCount ?> drafts without a topic.</p>
<p>These counts use current saved drafts across the whole website. Published and older saved versions are not counted. Spelling, accents and capitalization distinguish topics.</p>
<nav class="article-actions" aria-label="Topic groups">
<a class="site-link" href="<?= e($query->url((int)$service['id'], ['topic'=>null, 'unclassified'=>null, 'before'=>null])) ?>#topic-drafts">All saved drafts</a>
<a class="site-link" href="<?= e($query->url((int)$service['id'], ['topic'=>null, 'unclassified'=>'1', 'before'=>null])) ?>#topic-drafts">Drafts without a topic (<?= (int)$unclassifiedCount ?>)</a>
</nav>
<?php if ($topics === []): ?>
<p class="article-notice"><?= $topicCount > 0 ? 'No more topics are on this page. Open the first topic page to start again.' : 'No named topics yet. Choose a saved draft below and enter its first topic.' ?></p>
<?php endif; ?>
<ul class="topic-catalog" aria-label="Saved topic directory">
<?php foreach ($topics as $entry): ?>
<li><a class="site-link" href="<?= e($query->url((int)$service['id'], ['topic'=>$entry['label'], 'unclassified'=>null, 'before'=>null])) ?>#topic-drafts">
<span><?= e($entry['label']) ?></span><span><?= (int)$entry['count'] ?> saved drafts</span></a></li>
<?php endforeach; ?>
</ul>
<p>Showing <?= count($topics) ?> topics, up to 50 at a time, ordered by their exact saved text. Topic suggestions below use this page; you can also type another exact topic.</p>
<nav class="article-actions" aria-label="Topic directory pages">
<?php if ($nextTopicAfter !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'], ['topic_after'=>$nextTopicAfter])) ?>#topic-directory-heading">More saved topics</a><?php endif; ?>
<?php if ($query->topicAfter !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'], ['topic_after'=>null])) ?>#topic-directory-heading">First topic page</a><?php endif; ?>
</nav>
<form class="article-form topic-filter" method="get" action="<?= e($topicsBase) ?>">
<?php $topicHidden($query->title === '' ? [] : ['q'=>$query->title]); ?>
<label for="topic-exact">Open an exact topic</label>
<input id="topic-exact" name="topic" maxlength="80" value="<?= e($query->topic ?? '') ?>" aria-describedby="topic-exact-help">
<small id="topic-exact-help">Use its exact spelling and capitalization. Leave this empty to show all topics.</small>
<button type="submit">Show exact topic</button>
</form>
</section>
<?php if ($review !== null): ?>
<section class="topic-review" aria-labelledby="topic-review-heading">
<h2 id="topic-review-heading">Review <?= count($review['changes']) ?> topic changes</h2>
<p><strong>No draft has changed yet.</strong> The new topic is <?= e($topicName($review['topic'])) ?>.
Review every draft and its planning changes before confirming.</p>
<div class="topic-review-list">
<?php foreach ($review['changes'] as $change): ?>
<article class="topic-review-card">
<h3><?= e($change['title']) ?></h3>
<p>Saved version <?= (int)$change['revision'] ?> will become version <?= (int)$change['revision'] + 1 ?>. The previous version stays in saved versions.</p>
<dl><dt>Current topic</dt><dd><?= e($topicName($change['oldTopic'])) ?></dd>
<dt>New topic</dt><dd><?= e($topicName($review['topic'])) ?></dd></dl>
<?php if ($change['activePlan']): ?>
<p class="article-notice"><strong>This private time plan will be cancelled.</strong>
<?= e(str_replace('T', ' ', $change['localTime'])) ?> in <?= e($change['timezone']) ?>
(<?= e($change['plannedUtc']) ?> UTC), plan version <?= (int)$change['planVersion'] ?>.
The old time stays recorded. Check a new plan from the saved article after organizing it.</p>
<?php endif; ?>
<?php if ($change['pendingApproval']): ?><p class="article-notice"><strong>A pending release approval will need review.</strong> It cannot publish the old approved draft after this change.</p><?php endif; ?>
<a class="site-link" href="<?= e($articleBase . '/' . (int)$change['id'] . '/preview') ?>" target="_blank" rel="noopener">Review saved text in a new tab</a>
</article>
<?php endforeach; ?>
</div>
<?php if ($actionsAllowed): ?>
<form class="article-form" method="post" action="<?= e($topicsBase . '/confirm') ?>">
<?= csrf_input() ?><?php $topicHidden($query->values()); ?>
<input type="hidden" name="website_id" value="<?= (int)$review['website'] ?>">
<input type="hidden" name="review_hash" value="<?= e($review['hash']) ?>">
<input type="hidden" name="topic_action" value="<?= $review['topic'] === '' ? 'clear' : 'assign' ?>">
<input type="hidden" name="destination_topic" value="<?= e($review['topic']) ?>">
<?php foreach ($selection as $selectedId): ?><input type="hidden" name="articles[]" value="<?= (int)$selectedId ?>"><?php endforeach; ?>
<label class="topic-check"><input type="checkbox" name="confirm_topics" value="1" required>
Save these topic changes as new draft versions, cancel their active private time plans and hold pending release approvals for review.</label>
<div class="article-actions"><button type="submit">Confirm topic changes</button>
<a class="site-link" href="<?= e($query->url((int)$service['id'])) ?>">Keep the current topics</a></div>
</form>
<?php endif; ?>
</section>
<?php endif; ?>
<section id="topic-drafts" aria-labelledby="topic-drafts-heading">
<h2 id="topic-drafts-heading"><?= $query->unclassified ? 'Drafts without a topic' : ($query->topic === null ? 'All saved drafts' : 'Drafts for ' . e($query->topic)) ?></h2>
<form class="article-form topic-filter" method="get" action="<?= e($topicsBase) ?>">
<?php $topicHidden($query->values(['q'=>null, 'before'=>null])); ?>
<label for="topic-title-search">Saved title contains</label><input id="topic-title-search" name="q" type="search" maxlength="80" value="<?= e($query->title) ?>">
<button type="submit">Find saved drafts</button>
<?php if ($query->title !== ''): ?><a class="site-link" href="<?= e($query->url((int)$service['id'], ['q'=>null, 'before'=>null])) ?>#topic-drafts">Clear title search</a><?php endif; ?>
</form>
<p><?= (int)$matchingCount ?> matching saved drafts. Showing <?= count($articles) ?> on this page, up to 25 at a time.</p>
<?php if ($articles === []): ?><p class="article-notice">No matching saved drafts are on this page. Open the newest page, choose another topic, clear the title search, or write a new article.</p><?php endif; ?>
<form class="article-form" method="post" action="<?= e($topicsBase . '/review') ?>">
<?= csrf_input() ?><?php $topicHidden($query->values()); ?>
<fieldset class="topic-selection"<?= !$actionsAllowed ? ' disabled' : '' ?>><legend>Choose saved drafts to organize</legend>
<div class="topic-drafts">
<?php foreach ($articles as $article): ?>
<article class="topic-draft" aria-labelledby="topic-draft-<?= (int)$article['id'] ?>">
<h3 id="topic-draft-<?= (int)$article['id'] ?>"><?= e($article['title']) ?></h3>
<p>Topic: <strong><?= e($topicName($article['topic'])) ?></strong> · Saved version <?= (int)$article['revision'] ?></p>
<?php if ($article['summary'] !== ''): ?><p><?= e($article['summary']) ?></p><?php endif; ?>
<?php if ($article['activePlan']): ?><p>An active private time plan will be cancelled if this draft changes topic.</p><?php endif; ?>
<?php if ($article['stalePlan']): ?><p>A recorded plan belongs to an earlier saved version.</p><?php endif; ?>
<?php if ($article['pendingApproval']): ?><p>A pending release approval will need a fresh review.</p><?php endif; ?>
<label class="topic-check"><input type="checkbox" name="articles[]" value="<?= (int)$article['id'] ?>"<?= in_array($article['id'], $selection, true) ? ' checked' : '' ?><?= !$article['selectable'] ? ' disabled' : '' ?>> Select <?= e($article['title']) ?> to organize</label>
<div class="topic-draft-links"><a class="site-link" href="<?= e($articleBase . '/' . (int)$article['id'] . '/preview') ?>" target="_blank" rel="noopener">Preview saved draft (new tab)</a>
<a class="site-link" href="<?= e($articleBase . '/' . (int)$article['id']) ?>" target="_blank" rel="noopener">Open draft editor (new tab)</a></div>
</article>
<?php endforeach; ?>
</div>
<fieldset class="topic-destination"><legend>Choose the new topic</legend>
<p>Choose up to 20 drafts from this page. You will review every change before saving. Drafts already in the chosen topic must stay unselected.</p>
<label class="topic-check"><input type="radio" name="topic_action" value="assign"<?= $topicAction === 'assign' ? ' checked' : '' ?>> Assign an existing or new topic</label>
<label for="topic-destination">Exact new topic</label><input id="topic-destination" name="destination_topic" maxlength="80" list="topic-suggestions" value="<?= e($destination) ?>" aria-describedby="topic-destination-help">
<datalist id="topic-suggestions"><?php foreach ($topics as $entry): ?><option value="<?= e($entry['label']) ?>"></option><?php endforeach; ?></datalist>
<small id="topic-destination-help">Up to 80 bytes. Some characters use more than one byte. Keep the spelling and capitalization you want to save.</small>
<label class="topic-check"><input type="radio" name="topic_action" value="clear"<?= $topicAction === 'clear' ? ' checked' : '' ?>> Remove topics from the selected drafts</label>
<p>To remove topics, leave Exact new topic empty. The drafts and their saved history will remain.</p>
<button type="submit">Review topic changes</button>
</fieldset>
</fieldset>
</form>
<nav class="article-actions" aria-label="Saved draft pages">
<?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'], ['before'=>$nextBefore])) ?>#topic-drafts">Older saved drafts</a><?php endif; ?>
<?php if ($query->before !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'], ['before'=>null])) ?>#topic-drafts">Newest saved drafts</a><?php endif; ?>
</nav>
</section>
</div>
