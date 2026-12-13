<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'home' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$plan, $plans, $websitePlans] = $scope('plan', 'plans', 'websitePlans');
}
?><?php $websitePlans = array_values(array_filter($plans, static fn(array $plan): bool => ($plan['service_type'] ?? '') === 'website_hosting')); ?>
<div class="site-home">
    <div class="container">
        <section class="site-home-hero" aria-labelledby="home-heading">
            <div class="site-home-intro">
                <p class="site-home-eyebrow">Hosting, domains, and business email</p>
                <h1 id="home-heading">Hosting without<br><span>the handcuffs.</span></h1>
                <p class="site-home-lead">Bring your own website. Use Builder when your plan includes it. Keep your hosting, domains, business email, and billing in one workspace.</p>
                <div class="site-home-actions">
                    <a class="site-home-button" href="#website-plans">Explore website plans <span aria-hidden="true">↗</span></a>
                    <a class="site-home-text-link" href="/register">Create an account</a>
                </div>
                <p class="site-home-note">Account first. Review your plan before you order. <a href="#home-start-heading">See how setup works</a>.</p>
            </div>
            <figure class="site-home-illustration" aria-hidden="true">
                <img class="site-home-scene" src="/assets/scenes/sitecritter-breakthrough-red-v1-512.webp"
                     srcset="/assets/scenes/sitecritter-breakthrough-red-v1-512.webp 512w, /assets/scenes/sitecritter-breakthrough-red-v1-1024.webp 1024w, /assets/scenes/sitecritter-breakthrough-red-v1-1536.webp 1536w"
                     sizes="(min-width: 48rem) 45vw, calc(100vw - 3rem)" width="1536" height="1024" alt="" fetchpriority="high" decoding="async">
            </figure>
        </section>

        <section class="site-home-features" aria-label="A connected website workspace">
            <article><span class="site-home-feature-number" aria-hidden="true">01</span><h2>Bring your own site</h2><p>Choose hosting for your own website, or use Builder when your plan includes it. The editor is your choice.</p></article>
            <article><span class="site-home-feature-number" aria-hidden="true">02</span><h2>Add email on your terms</h2><p>Add business email to an active website hosting service. Choose the inboxes you need.</p></article>
            <article><span class="site-home-feature-number" aria-hidden="true">03</span><h2>Keep it all in reach</h2><p>Plans, invoices, service status, and website setup steps. One dashboard to keep track of what’s next.</p></article>
        </section>

        <section class="site-home-plans" id="website-plans" aria-labelledby="website-plans-heading">
            <div class="site-home-section-heading">
                <div><p class="site-home-eyebrow">Start with a home for your site</p><h2 id="website-plans-heading">Choose your website plan.</h2></div>
                <p>Business email is added to an active hosting service separately. You’ll review the current details before creating an order.</p>
            </div>
            <?php if ($websitePlans === []): ?>
                <div class="site-home-empty"><h3>Website plans aren’t available right now.</h3><p>You can still create an account and return to review plans later.</p><a class="site-home-button" href="/register">Create an account</a></div>
            <?php else: ?>
                <div class="site-home-plan-grid">
                    <?php foreach ($websitePlans as $plan): ?>
                        <article class="site-home-plan">
                            <p class="site-home-eyebrow"><?= e($plan['product_name']) ?></p>
                            <h3><?= e($plan['name']) ?></h3>
                            <p class="site-home-price"><strong><?= format_money($plan['price_monthly']) ?></strong><span> / month</span></p>
                            <ul>
                                <li><?= e((string) $plan['storage_gb']) ?> GB site storage</li>
                                <li><?= $plan['builder_enabled'] ? 'Site builder available' : 'Hosting for your own website' ?></li>
                                <li>Website setup and billing dashboard</li>
                            </ul>
                            <a class="site-home-button" href="/register?plan=<?= e((string) $plan['id']) ?>">Choose <?= e($plan['name']) ?></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="site-home-start" aria-labelledby="home-start-heading">
            <div><p class="site-home-eyebrow">Know what comes next</p><h2 id="home-start-heading" tabindex="-1">A clear path to your workspace.</h2><p>Creating an account does not place an order, charge you, or activate hosting.</p></div>
            <ol><li><strong>Create your account.</strong><span>Use your name, business name, and email.</span></li><li><strong>Review your plan.</strong><span>Check the current price and details before continuing.</span></li><li><strong>Follow your setup.</strong><span>Track service setup and any invoice in the dashboard.</span></li></ol>
        </section>
        <footer class="site-home-footer"><span>SiteCritter · A workspace for your website.</span><a href="/login">Already have an account? Sign in</a></footer>
    </div>
</div>
