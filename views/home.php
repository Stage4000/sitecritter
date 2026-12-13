<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'home' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$plan, $plans, $websitePlans] = $scope('plan', 'plans', 'websitePlans');
}
$comparison = \App\Services\PublicPlanComparison::fromPlans($plans);
$websitePlans = $comparison['websites'];
$hasBuilder = in_array(true, array_column($websitePlans, 'builder'), true);
?>
<link rel="stylesheet" href="/assets/public-showcase.css">
<script defer src="/assets/public-showcase.js"></script>
<div class="site-home">
    <div class="container">
        <section class="site-home-hero" aria-labelledby="home-heading">
            <div class="site-home-intro">
                <p class="site-home-eyebrow">Websites · Hosting · Business email</p>
                <h1 id="home-heading">Hosting without<br><span>the handcuffs.</span></h1>
                <p class="site-home-lead">Bring a website you already own<?= $hasBuilder ? ' or design one block by block' : '' ?>. Manage your site, domains and business email from one workspace.</p>
                <div class="site-home-actions">
                    <a class="site-home-button" href="#website-plans">Explore website plans <span aria-hidden="true">↓</span></a>
                    <?php if ($hasBuilder): ?>
                        <a class="site-home-text-link" href="#builder-sample">Try a design</a>
                    <?php else: ?>
                        <a class="site-home-text-link" href="/register">Create an account</a>
                    <?php endif; ?>
                </div>
                <p class="site-home-note">Review your plan before you order. <a href="#home-start-heading">See how setup works</a></p>
            </div>
            <figure class="site-home-illustration" aria-hidden="true">
                <img class="site-home-scene" src="/assets/scenes/sitecritter-breakthrough-red-v1-512.webp"
                     srcset="/assets/scenes/sitecritter-breakthrough-red-v1-512.webp 512w, /assets/scenes/sitecritter-breakthrough-red-v1-1024.webp 1024w, /assets/scenes/sitecritter-breakthrough-red-v1-1536.webp 1536w"
                     sizes="(min-width: 48rem) 45vw, calc(100vw - 3rem)" width="1536" height="1024" alt="" fetchpriority="high" decoding="async">
            </figure>
        </section>

        <?php if ($hasBuilder) require __DIR__ . '/public/partials/home-design-sample.php'; ?>

        <section class="site-home-plans" id="website-plans" tabindex="-1" aria-labelledby="website-plans-heading">
            <div class="site-home-section-heading">
                <div><p class="site-home-eyebrow">Plans and pricing</p><h2 id="website-plans-heading">Choose your website plan.</h2></div>
                <p>Prices are monthly in USD. Domain registration and business email are separate. Review current prices before ordering.</p>
            </div>
            <?php if ($websitePlans === []): ?>
                <div class="site-home-empty"><h3>Website plans aren’t available right now.</h3><p>You can still create an account and return to review plans later.</p><a class="site-home-button" href="/register">Create an account</a></div>
            <?php else: ?>
                <?php if ($comparison['email'] || $hasBuilder): ?>
                    <div class="home-price-tools" data-price-tools hidden>
                        <?php if ($hasBuilder && in_array(false, array_column($websitePlans, 'builder'), true)): ?>
                            <label class="home-builder-filter"><input type="checkbox" data-builder-filter> Only plans with Builder</label>
                        <?php endif; ?>
                        <?php if ($comparison['email']): ?>
                            <label>Monthly email estimate
                                <select data-mail-offer class="form-select">
                                    <option value="">No email added</option>
                                    <?php foreach ($comparison['email'] as $offer): ?>
                                        <option value="<?= $offer['id'] ?>" data-cents="<?= $offer['cents'] ?>" data-limit="<?= $offer['maximum'] ?>"><?= e($offer['name']) ?> · <?= format_money($offer['price']) ?> <?= $offer['maximum'] ? 'per inbox' : 'flat rate' ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label data-inbox-field hidden>Inboxes
                                <input class="form-control" data-inbox-count type="number" min="1" step="1" inputmode="numeric" value="1" required aria-describedby="home-estimate-note">
                            </label>
                        <?php endif; ?>
                        <p id="home-estimate-note" role="status"></p>
                    </div>
                <?php endif; ?>
                <div class="site-home-plan-grid">
                    <?php foreach ($websitePlans as $plan): ?>
                        <article class="site-home-plan" data-host-cents="<?= $plan['cents'] ?>" data-builder="<?= (int) $plan['builder'] ?>">
                            <p class="site-home-eyebrow"><?= e($plan['product']) ?></p>
                            <h3><?= e($plan['name']) ?></h3>
                            <p class="site-home-price"><strong><?= format_money($plan['price']) ?></strong><span> / month</span></p>
                            <p class="home-plan-total" hidden></p>
                            <ul>
                                <li><?= $plan['storage'] ?> GB site storage</li>
                                <li><?= $plan['builder'] ? 'Visual Builder included' : 'Bring your own site · No Builder' ?></li>
                                <li>Website setup and billing dashboard</li>
                            </ul>
                            <a class="site-home-button" href="/register?plan=<?= e((string) $plan['id']) ?>">Choose <?= e($plan['name']) ?></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($comparison['approval']): ?>
                <p class="home-approval">Free website plans require account approval. <a href="/login">Sign in to check your access</a></p>
            <?php endif; ?>
        </section>

        <section class="site-home-start" aria-labelledby="home-start-heading">
            <div><p class="site-home-eyebrow">Know what comes next</p><h2 id="home-start-heading" tabindex="-1">A clear path to your workspace.</h2><p>Creating an account does not place an order, charge you, or activate hosting.</p></div>
            <ol><li><strong>Create your account.</strong><span>Use your name, business name, and email.</span></li><li><strong>Review your plan.</strong><span>Check the current price and details before continuing.</span></li><li><strong>Follow your setup.</strong><span>Track service setup and any invoice in the dashboard.</span></li></ol>
        </section>
        <footer class="site-home-footer"><span>SiteCritter · A workspace for your website.</span><a href="/login">Already have an account? Sign in</a></footer>
    </div>
</div>
