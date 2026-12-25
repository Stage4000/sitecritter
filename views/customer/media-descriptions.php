<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/media-descriptions' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$assets, $authUser, $basePath, $canEdit, $defaultDescription] = $scope('assets', 'authUser', 'basePath', 'canEdit', 'defaultDescription');
    [$descriptionAsset, $descriptionId, $descriptionRow, $descriptionTitle, $filterLabel] = $scope('descriptionAsset', 'descriptionId', 'descriptionRow', 'descriptionTitle', 'filterLabel');
    [$filterValue, $hasMessage, $isolatedSiteNavigationSection, $message, $mode] = $scope('filterValue', 'hasMessage', 'isolatedSiteNavigationSection', 'message', 'mode');
    [$nextBefore, $notice, $operationKey, $rows, $search] = $scope('nextBefore', 'notice', 'operationKey', 'rows', 'search');
    [$before, $carriedImages, $carriedImage] = $scope('before', 'carriedImages', 'carriedImage');
    [$selected, $selectedIds, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('selected', 'selectedIds', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$visibleIds, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('visibleIds', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><section class="site-workspace media-descriptions">
<?php require __DIR__.'/partials/media-descriptions-header.php';require __DIR__.'/partials/media-description-impact.php'; ?>
<?php if(($mode??'picker')==='picker'):
    $selectedIds=array_column($selected,'id');$visibleIds=array_column($assets,'id');
    $carriedImages=array_filter($selected,static fn(array $row):bool=>!in_array($row['id'],$visibleIds,true));
?>
<h2>Choose up to 24 existing images</h2><p>Search and browse while keeping your selection. The next step captures the current defaults before you start editing.</p>
<form method="post" action="<?= e($basePath) ?>"><?= csrf_input() ?>
<?php foreach($carriedImages as $carriedImage): ?><input type="hidden" name="selected[]" value="<?= (int)$carriedImage['id'] ?>"><?php endforeach; ?>
<div class="description-search">
    <label for="description-search">Search image names and descriptions</label>
    <input class="form-control" id="description-search" name="q" value="<?= e($search) ?>">
    <label for="description-default-filter">Default description</label>
    <select class="form-select" id="description-default-filter" name="default_description" aria-describedby="description-default-filter-help">
        <?php foreach ([''=>'All defaults','blank'=>'Blank defaults','written'=>'Written defaults'] as $filterValue=>$filterLabel): ?>
            <option value="<?= e($filterValue) ?>"<?= ($defaultDescription??'')===$filterValue?' selected':'' ?>><?= e($filterLabel) ?></option>
        <?php endforeach; ?>
    </select>
    <p class="small mb-0" id="description-default-filter-help">This checks the library default, not every use of an image. A blank default can be right for a decorative image.</p>
    <button class="btn btn-outline-primary" name="action" value="browse">Find images</button>
</div>
<p role="status"><?= count($selectedIds) ?> selected on this website.</p>
<?php if($carriedImages!==[]): ?>
<section aria-labelledby="description-carried-heading">
    <h3 class="h5" id="description-carried-heading">Selected outside these results</h3>
    <p>Removing an image here only removes it from this description batch.</p>
    <input type="hidden" name="selection_search" value="<?= e($search) ?>">
    <input type="hidden" name="selection_default" value="<?= e($defaultDescription??'') ?>">
    <input type="hidden" name="selection_before" value="<?= e((string)($before??'')) ?>">
    <ul class="list-unstyled">
    <?php foreach($carriedImages as $carriedImage): ?>
        <li class="d-flex flex-wrap gap-2 align-items-center mb-2">
            <span class="text-break"><?= e($carriedImage['name']) ?></span>
            <button type="submit" class="btn btn-outline-secondary" style="min-height:44px" name="remove_selection" value="<?= (int)$carriedImage['id'] ?>">Remove<span class="visually-hidden"> <?= e($carriedImage['name']) ?> from the batch</span></button>
        </li>
    <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<ul class="description-grid"><?php foreach($assets as $descriptionAsset): ?><li class="description-card"><?php if($descriptionAsset['available']): ?><img src="<?= e('/services/'.(int)$service['id'].'/media/'.(int)$descriptionAsset['id'].'/image') ?>" width="320" height="200" alt="" loading="lazy"><?php else: ?><p>Image preview unavailable</p><?php endif; ?><label class="description-select"><input type="checkbox" name="selected[]" value="<?= (int)$descriptionAsset['id'] ?>"<?= in_array($descriptionAsset['id'],$selectedIds,true)?' checked':'' ?>> <?= e($descriptionAsset['original_name']) ?></label><p>Default: <?= e($descriptionAsset['alt_text']!==''?$descriptionAsset['alt_text']:'Blank (decorative default)') ?></p></li><?php endforeach; ?></ul>
<?php if($assets===[]): ?><p>No images match these filters. Try a shorter search or choose All defaults.</p><?php endif; ?>
<div class="description-actions"><button class="btn btn-primary" name="action" value="edit">Edit selected descriptions</button><?php if($nextBefore!==null): ?><button class="btn btn-outline-secondary" name="before" value="<?= (int)$nextBefore ?>">Older images</button><?php endif; ?><button class="btn btn-outline-secondary" name="action" value="browse">Newest images</button></div>
</form>
<?php else: ?>
<h2>Edit the captured defaults</h2><p>Leave an unchanged description as it is. Clear a field only if you intend a blank decorative default. New descriptions use the existing 255-byte UTF-8 limit; longer legacy descriptions may stay unchanged.</p>
<form method="post" action="<?= e($basePath.'/review') ?>" data-description-edit><?= csrf_input() ?><input type="hidden" name="operation_key" value="<?= e($operationKey) ?>">
<div class="description-grid"><?php foreach($rows as $descriptionRow): $descriptionId=(int)$descriptionRow['id']; ?><section class="description-card"><h3><?= e($descriptionRow['name']) ?></h3><?php if(!empty($descriptionRow['available'])): ?><img src="<?= e('/services/'.(int)$service['id'].'/media/'.$descriptionId.'/image') ?>" width="320" height="200" alt="" loading="lazy"><?php elseif(array_key_exists('available',$descriptionRow)): ?><p>Image preview unavailable; correcting its default does not repair its file.</p><?php endif; ?><p class="description-before">Captured default: <?= e((string)($descriptionRow['before']??'')) ?><span><?= ($descriptionRow['before']??'')===''?'Blank (decorative default)':'' ?></span></p><?php if(array_key_exists('verified',$descriptionRow)&&!$descriptionRow['verified']): ?><p>Currently saved: <?= e((string)($descriptionRow['current']??'')) ?>. The original captured baseline is retained.</p><?php endif; ?>
<?php
    $descriptionBefore = (string) ($descriptionRow['before'] ?? '');
    $descriptionValue = (string) $descriptionRow['value'];
    $descriptionBytes = strlen($descriptionValue);
    $descriptionTooLong = $descriptionBytes > 255 && $descriptionValue !== $descriptionBefore;
    $descriptionMeter = $descriptionBytes <= 255
        ? $descriptionBytes . ' of 255 UTF-8 bytes.'
        : ($descriptionTooLong
            ? $descriptionBytes . ' bytes — shorten by ' . ($descriptionBytes - 255) . ($descriptionBytes === 256 ? ' byte' : ' bytes') . ' before review.'
            : $descriptionBytes . ' bytes — this captured default can stay unchanged.');
?>
<input type="hidden" name="rows[<?= $descriptionId ?>][digest]" value="<?= e($descriptionRow['digest']) ?>">
<input type="hidden" name="rows[<?= $descriptionId ?>][before]" value="<?= e($descriptionBefore) ?>" data-description-before>
<label for="description-<?= $descriptionId ?>">Default description for <?= e($descriptionRow['name']) ?></label>
<input class="form-control" type="text" id="description-<?= $descriptionId ?>" name="rows[<?= $descriptionId ?>][value]"
       value="<?= e($descriptionValue) ?>" data-description-value aria-describedby="description-limit-<?= $descriptionId ?>"<?= $descriptionTooLong ? ' aria-invalid="true"' : '' ?>>
<p class="small mt-2 mb-0" id="description-limit-<?= $descriptionId ?>" role="status" data-description-limit>At page load: <?= e($descriptionMeter) ?></p>
</section><?php endforeach; ?></div>
<button class="btn btn-primary">Review description changes</button></form>
<script src="/assets/media-descriptions-edit.js?v=1" defer></script>
<?php endif; ?>
</section>
