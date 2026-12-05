<div class="site-workspace store-variant-batch">
    <?php $storePageTitle='Saved variant batch';$storePageDescription='The original creation record for '.$product['name'].'.';$storePageAction=null;require __DIR__.'/partials/store-workspace.php'; ?>
    <link rel="stylesheet" href="/assets/store-variant-batch.css">
    <p role="status"><?= count($receipt['rows']) ?> variants were added at <?= e($receipt['createdAt']) ?> UTC, unavailable with zero stock.</p>
    <p>This receipt keeps the original names and codes. Later edits to those options are shown in their saved editors. No payment, order or publication was created.</p>
    <ol class="list-group list-group-numbered mb-4"><?php foreach($receipt['rows'] as $row): ?><li class="list-group-item text-break"><strong><?= e($row['name']) ?></strong> · <?= e($row['sku']) ?><br><a class="site-link" href="<?= e($variantsPath.'/'.$row['id']) ?>">Open saved variant <?= e($row['name']) ?></a></li><?php endforeach; ?></ol>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="<?= e($variantsPath) ?>">View variants and stock</a><a class="site-link" href="<?= e($basePath.'/new') ?>">Add another batch or find recent receipts</a></div>
</div>
