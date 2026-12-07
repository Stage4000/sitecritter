<?php
use App\Services\PaidAccessOffers;

$pageTitles = array_column($pages, 'title', 'id');
?>
<div class="site-workspace">
    <p class="text-muted mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Review offer draft</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p class="mb-4">This offer is private.<?= $canAcceptPayments ? '' : ' Checkout is unavailable.' ?></p>
    <article class="card card-body p-3 p-md-4">
        <h2 class="h3"><?= e((string) $offer['name']) ?></h2>
        <p class="h4"><?= e(PaidAccessOffers::formatPrice((int) $offer['amount_minor']) . ' ' . $offer['currency']) ?></p>
        <p><?= e(PaidAccessOffers::TERMS[$offer['term']]) ?></p>
        <h3 class="h5">Pages included</h3>
        <ul class="mb-0">
            <?php foreach ($offer['pages'] as $pageId): ?>
                <li><?= e((string) ($pageTitles[$pageId] ?? 'Unavailable page')) ?></li>
            <?php endforeach; ?>
        </ul>
    </article>
    <div class="d-flex flex-wrap gap-2 my-3">
        <a class="site-link" href="<?= e($offersPath . '/' . $offer['id']) ?>">Edit draft</a>
        <a class="site-link" href="<?= e($offersPath . '/new?copy=' . (int) $offer['id']) ?>">Make a copy</a>
        <a class="site-link" href="<?= e($offersPath) ?>">All offer drafts</a>
    </div>
</div>
