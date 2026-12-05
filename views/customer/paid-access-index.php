<?php use App\Services\PaidAccessOffers; ?>
<div class="site-workspace">
    <p class="text-muted mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Paid access</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Prepare one-time and subscription offers for pages on this website. Saving a draft does not publish it or enable checkout.</p>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= e($offersPath) ?>/members">Manage members and access</a>
        <?php if ($offers !== [] || $before !== null): ?>
            <a class="site-link" href="<?= e($offersPath) ?>/new">New offer</a>
        <?php endif; ?>
        <a class="site-link" href="<?= e($offersPath) ?>/member-downloads">Member downloads</a>
        <a class="site-link" href="<?= e($offersPath) ?>/private-pages">Private pages</a>
    </div>
    <?php if ($offers === []): ?>
        <?php if ($before === null): ?>
            <section class="card card-body p-3 mb-3" aria-labelledby="first-offer-heading">
                <h2 class="h4" id="first-offer-heading">Create your first offer draft</h2>
                <p>Choose the pages to include, set a price, and decide whether members would pay once or subscribe. You can review the draft before sharing anything.</p>
                <div><a class="site-link" href="<?= e($offersPath) ?>/new">New offer</a></div>
            </section>
        <?php else: ?>
            <p>There are no older offer drafts.</p>
        <?php endif; ?>
    <?php else: ?>
        <h2 class="h4">Offer drafts</h2>
        <ul class="list-unstyled">
            <?php foreach ($offers as $row): ?>
                <li class="card card-body p-3 mb-3">
                    <h3 class="h5 mb-1"><a href="<?= e($offersPath . '/' . $row['id']) ?>/review"><?= e((string) $row['name']) ?></a></h3>
                    <p class="mb-0"><?= e(PaidAccessOffers::formatPrice((int) $row['amount_minor']) . ' ' . $row['currency']) ?> &middot; <?= e(PaidAccessOffers::TERMS[$row['term']]) ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav aria-label="Offer drafts pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($offersPath) ?>">Newest offers</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($offersPath . '?before=' . $nextBefore) ?>">Older offers</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
