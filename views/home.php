<?php $websitePlans = array_values(array_filter($plans, static fn(array $plan): bool => ($plan['service_type'] ?? '') === 'website_hosting')); ?>
<div class="site-home">
    <div class="container">
        <section class="site-home-hero" aria-labelledby="home-heading">
            <div class="site-home-intro">
                <p class="site-home-eyebrow">Hosting, domains, and business email</p>
                <h1 id="home-heading">Your website.<br><span>Everything in reach.</span></h1>
                <p class="site-home-lead">Find a hosting plan, add business email, and keep your website’s setup and billing together in one workspace.</p>
                <div class="site-home-actions">
                    <a class="site-home-button" href="#website-plans">Explore website plans <span aria-hidden="true">↗</span></a>
                    <a class="site-home-text-link" href="/register">Create an account</a>
                </div>
                <p class="site-home-note">Account first. Review your plan before you order. <a href="#home-start-heading">See how setup works</a>.</p>
            </div>
            <div class="site-home-illustration" aria-hidden="true">
                <div class="site-home-orbit"></div>
                <div class="site-home-workspace">
                    <div class="site-home-workspace-top"><span class="site-home-dots">● ● ●</span><span>Your workspace</span></div>
                    <p class="site-home-workspace-title">Room for your next idea.</p>
                    <div class="site-home-workspace-row"><span class="site-home-glyph">↗</span><span><strong>Website</strong><small>Your site, your domain</small></span></div>
                    <div class="site-home-workspace-row"><span class="site-home-glyph">@</span><span><strong>Business email</strong><small>Inboxes for your team</small></span></div>
                    <div class="site-home-workspace-row"><span class="site-home-glyph">≡</span><span><strong>Billing</strong><small>Plans and invoices together</small></span></div>
                </div>
                <img class="site-home-critter" src="/assets/sitecritter-guide-mascot.webp" width="136" height="136" alt="" fetchpriority="high">
            </div>
        </section>

        <section class="site-home-features" aria-label="A connected website workspace">
            <article><span class="site-home-feature-number" aria-hidden="true">01</span><h2>Your site, your way</h2><p>Choose hosting for your own website, or use the builder when your plan includes it.</p></article>
            <article><span class="site-home-feature-number" aria-hidden="true">02</span><h2>Email that belongs</h2><p>Add business email to an active website hosting service. Choose the inboxes you need.</p></article>
            <article><span class="site-home-feature-number" aria-hidden="true">03</span><h2>One place to check in</h2><p>Keep plans, invoices, service status, and website setup steps together in your dashboard.</p></article>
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
