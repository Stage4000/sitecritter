<?php $sectionTitle='Save a section';$sectionDescription='Choose one section from a saved public page. This does not change or publish the page.';$retained=$retained??[]; ?>
<section class="site-workspace section-library">
<?php require __DIR__.'/partials/builder-sections-header.php'; ?>
<?php if (($mode??'')==='paused'): ?>
<section class="section-card"><h2>Keep your original section request</h2><p>No replacement request has been started. The displayed name and original saved section reference are retained; a missing response does not establish whether saving completed.</p><h3 class="h6">Your retained section name</h3><p><?= e((string)($retained['name']??'')) ?></p><p>Check the original receipt first. Compare the fresh saved page in another tab before deciding whether to retry this same request.</p></section>
<div class="section-actions"><?php if(preg_match('/^[a-f0-9]{64}$/D',(string)($retained['operation_key']??''))): ?><a class="section-link" target="_blank" rel="noopener noreferrer" href="<?= e($basePath.'/receipts/'.$retained['operation_key']) ?>">Check this request’s receipt</a><?php endif; ?><a class="section-link" target="_blank" rel="noopener noreferrer" href="<?= e($basePath.'/capture?'.http_build_query(['page'=>$retained['source_page']??''])) ?>">Compare the fresh saved page</a></div>
<form method="post" action="<?= e($basePath.'/capture') ?>" class="section-form"><?= csrf_input() ?>
<?php foreach(['source_page','source_revision','position','source_hash','name','operation_key'] as $captureField): ?><input type="hidden" name="<?= e($captureField) ?>" value="<?= e((string)($retained[$captureField]??'')) ?>"><?php endforeach; ?>
<label class="section-confirm"><input type="checkbox" name="confirm" value="1" required> I checked the receipt and want to retry this original save request.</label><button class="btn btn-outline-primary">Retry original save request</button></form>
<?php else: ?>
<ol class="section-steps" aria-label="Save a section steps"><li<?= $source===null?' aria-current="step"':'' ?>>Choose a saved page</li><li<?= $source!==null&&$candidate===null?' aria-current="step"':'' ?>>Choose a section</li><li<?= $candidate!==null?' aria-current="step"':'' ?>>Review and save</li></ol>
<?php if($source===null): ?>
<h2>Which page has the section?</h2><p>Only saved public pages with structured blocks can be used. Save newer edits in Builder first; members-only pages are not available here.</p>
<?php if($sourcePages===[]): ?><p>No eligible saved pages on this page of results.</p><a class="section-link" href="<?= e('/services/'.(int)$service['id'].'/builder') ?>">Return to Builder pages</a><?php else: ?><ul class="section-grid"><?php foreach($sourcePages as $sourcePage): ?><li class="section-card"><h2><?= e($sourcePage['title']) ?></h2><p>Saved revision <?= e((string)$sourcePage['revisionNumber']) ?></p><?php if(!empty($sourcePage['eligible'])): ?><a class="section-link" href="<?= e($basePath.'/capture?'.http_build_query(['page'=>$sourcePage['id']])) ?>">Choose sections<span class="visually-hidden"> from <?= e($sourcePage['title']) ?></span></a><?php else: ?><p class="section-muted"><?= e((string)($sourcePage['issue']??'This page is not an eligible saved public block page.')) ?></p><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if(($nextPageBefore??null)!==null): ?><a class="section-link" href="<?= e($basePath.'/capture?'.http_build_query(['page_before'=>$nextPageBefore])) ?>">Older saved pages</a><?php endif; ?>
<?php else: ?>
<p class="section-muted">Saved page: <strong><?= e($source['title']) ?></strong> · revision <?= e((string)$source['revisionNumber']) ?></p>
<a class="section-link" href="<?= e($basePath.'/capture') ?>">Choose a different page</a>
<?php if($candidate===null): ?>
<h2>Which section would you like to keep?</h2><ul class="section-grid"><?php foreach($blocks as $sourceBlock): ?><li class="section-card"><p class="section-kicker">Section <?= (int)$sourceBlock['position']+1 ?> · <?= e(ucfirst($sourceBlock['type'])) ?></p><h2><?= e($sourceBlock['heading']!==''?$sourceBlock['heading']:'Untitled section') ?></h2><a class="section-link" href="<?= e($basePath.'/capture?'.http_build_query(['page'=>$source['id'],'position'=>$sourceBlock['position']])) ?>">Review this section<span class="visually-hidden"> <?= (int)$sourceBlock['position']+1 ?></span></a></li><?php endforeach; ?></ul>
<?php else: ?>
<h2>Review your saved section</h2><p>This preview uses the saved section, its authored images and this site’s theme. The library is private; saving it does not publish anything.</p>
<iframe class="section-preview" title="Saved section preview" src="<?= e($basePath.'/capture?'.http_build_query(['page'=>$source['id'],'position'=>$candidate['position'],'source_revision'=>$source['currentRevisionId'],'source_hash'=>$candidate['hash'],'format'=>'preview'])) ?>" sandbox="allow-same-origin" loading="lazy"></iframe>
<form method="post" action="<?= e($basePath.'/capture') ?>" class="section-form">
<?= csrf_input() ?><input type="hidden" name="source_page" value="<?= e((string)($retained['source_page']??$source['id'])) ?>"><input type="hidden" name="source_revision" value="<?= e((string)($retained['source_revision']??$source['currentRevisionId'])) ?>"><input type="hidden" name="position" value="<?= e((string)($retained['position']??$candidate['position'])) ?>"><input type="hidden" name="source_hash" value="<?= e((string)($retained['source_hash']??$candidate['hash'])) ?>"><input type="hidden" name="operation_key" value="<?= e((string)($retained['operation_key']??$operationKey)) ?>">
<label for="section-name">Section name</label><input class="form-control" id="section-name" name="name" required value="<?= e((string)($retained['name']??$candidate['heading'])) ?>"><p class="section-muted">A short name makes it easier to find later, such as “Our service cards”.</p>
<label class="section-confirm"><input type="checkbox" name="confirm" value="1" required> I want to save this section from the displayed saved revision.</label><button class="btn btn-primary">Save section to library</button>
</form>
<?php $sectionOperationKey=(string)($retained['operation_key']??$operationKey);$sectionOperationAction='save';require __DIR__.'/partials/builder-section-operation-help.php'; ?>
<?php endif; endif; ?>
<?php endif; ?>
</section>
