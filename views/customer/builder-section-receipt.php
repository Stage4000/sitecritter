<?php $sectionTitle='Section request recorded';$sectionDescription='This is the saved result of your original request. It does not change a page or publish anything.'; ?>
<section class="site-workspace section-library">
<?php require __DIR__.'/partials/builder-sections-header.php'; ?>
<section class="section-card"><h2><?= e(match($receipt['action']){'capture'=>'Section saved to My sections','rename'=>'Section name saved','delete'=>'Library entry deleted',default=>'Request recorded'}) ?></h2><p><strong><?= e($receipt['name']) ?></strong></p><p>Recorded <?= e($receipt['recordedAt']) ?> UTC</p><?php if(!empty($receipt['unchanged'])): ?><p>The requested name was already saved. No section change was needed.</p><?php endif; ?><p>This receipt keeps the original result. The library may have changed since it was recorded. Page copies remain independent.</p></section>
<div class="section-actions"><?php if($receipt['action']!=='delete'): ?><a class="btn btn-primary" href="<?= e($basePath.'/'.(int)$receipt['sectionId']) ?>">Open saved section</a><?php endif; ?><a class="section-link" href="<?= e($basePath) ?>">Return to My sections</a></div>
</section>
