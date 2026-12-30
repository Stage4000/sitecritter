<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'home' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$comparison, $publicSupportContact] = $scope('comparison', 'publicSupportContact');
}
$websitePlans = $comparison['websites'];
$hasBuilder = in_array(true, array_column($websitePlans, 'builder'), true);
$startingDesigns = $hasBuilder ? \App\Services\BuilderPageDesigns::directory(includeSections: true) : [];
$hasHostingOnly = in_array(false, array_column($websitePlans, 'builder'), true);
$mixedHosting = $hasBuilder && $hasHostingOnly;
$capacities = array_unique(array_column($websitePlans, 'storage'));
sort($capacities, SORT_NUMERIC);
?>
<link rel="stylesheet" href="/assets/public-showcase.css?v=7">
<script defer src="/assets/public-showcase.js?v=6"></script>
<div class="site-home">
    <div class="container">
        <section class="site-home-hero" aria-labelledby="home-heading">
            <div class="site-home-intro">
                <?php if ($hasHostingOnly): ?>
                    <p class="site-home-eyebrow">Website hosting<?= $hasBuilder ? ' · Visual Builder' : '' ?></p>
                    <h1 id="home-heading">Hosting without<br><span>the handcuffs.</span></h1>
                    <p class="site-home-lead">Bring a website you already own<?= $hasBuilder ? ' or design one block by block' : '' ?>. Compare plans and choose the storage you need.</p>
                <?php elseif ($hasBuilder): ?>
                    <p class="site-home-eyebrow">SiteCritter Visual Builder</p>
                    <h1 id="home-heading">Your site.<br><span>Block by block.</span></h1>
                    <p class="site-home-lead">Start with a design you like. Add your photos, edit the text and preview your site before you publish.</p>
                <?php else: ?>
                    <p class="site-home-eyebrow">SiteCritter · Website management</p>
                    <h1 id="home-heading">Your website,<br><span>in focus.</span></h1>
                    <p class="site-home-lead">Follow setup, review invoices and manage your existing services in one place. Sign in to see what’s available to your account.</p>
                <?php endif; ?>
                <div class="site-home-actions">
                    <?php if ($websitePlans): ?>
                        <a class="site-home-button" href="#website-plans">Explore website plans <span aria-hidden="true">↓</span></a>
                    <?php else: ?>
                        <a class="site-home-button" href="/login">Sign in to your account</a>
                    <?php endif; ?>
                    <?php if ($hasBuilder): ?>
                        <a class="site-home-text-link gallery-jump" href="#page-designs">
                            <span aria-hidden="true">
                                <?php foreach (array_slice(array_keys($startingDesigns), 0, 3) as $designKey): ?>
                                    <img src="/assets/builder-demos/start-<?= e($designKey) ?>.webp" width="800" height="500" alt="" decoding="async">
                                <?php endforeach; ?>
                            </span>
                            Browse <?= count($startingDesigns) ?> designs
                        </a>
                    <?php else: ?>
                        <a class="site-home-text-link" href="/register">Create an account</a>
                    <?php endif; ?>
                </div>
                <?php if ($websitePlans): ?>
                    <p class="site-home-note">Review your plan before you order. <a href="#home-start-heading">See how setup works</a></p>
                <?php endif; ?>
                <nav class="home-learn-nav" aria-label="Learn about SiteCritter">
                    <a href="#field-notes">Blog &amp; tutorials</a>
                    <a href="#home-faq">FAQ</a>
                    <?php if (isset($publicSupportContact)): ?><a href="#home-contact">Contact</a><?php endif; ?>
                </nav>
            </div>
            <figure class="site-home-illustration" aria-hidden="true">
                <img class="site-home-scene" src="/assets/scenes/sitecritter-breakthrough-red-v1-512.webp"
                     srcset="/assets/scenes/sitecritter-breakthrough-red-v1-512.webp 512w, /assets/scenes/sitecritter-breakthrough-red-v1-1024.webp 1024w, /assets/scenes/sitecritter-breakthrough-red-v1-1536.webp 1536w"
                     sizes="(min-width: 48rem) 45vw, calc(100vw - 3rem)" width="1536" height="1024" alt="" fetchpriority="high" decoding="async">
            </figure>
        </section>

        <section class="home-tools" aria-label="Inside your workspace">
            <div>
                <p class="site-home-eyebrow">01 · Services</p>
                <h2>Find the right site.</h2>
                <p>Open a website from your dashboard to see its setup status and the tools included with your service.</p>
            </div>
            <div>
                <?php if ($hasBuilder): ?>
                    <p class="site-home-eyebrow">02 · Visual Builder</p>
                    <h2>Shape a page in sections.</h2>
                    <p>On a Builder plan, start with a design. Arrange sections, replace example content and review your draft before publishing.</p>
                <?php else: ?>
                    <p class="site-home-eyebrow">02 · Setup</p>
                    <h2>Know what comes next.</h2>
                    <p>Check the latest recorded setup step. If something needs attention, keep the service reference handy when you ask for help.</p>
                <?php endif; ?>
            </div>
            <div>
                <p class="site-home-eyebrow">03 · Billing</p>
                <h2>Trace a charge.</h2>
                <p>Open an invoice to check what it covers, review the amount due and find the payment status on file.</p>
            </div>
        </section>

        <?php if ($hasBuilder): ?>
            <?php require __DIR__ . '/public/partials/home-design-gallery.php'; ?>
            <?php require __DIR__ . '/public/partials/home-design-sample.php'; ?>
        <?php endif; ?>

        <section class="site-home-plans" id="website-plans" tabindex="-1" aria-labelledby="website-plans-heading">
            <div class="site-home-section-heading">
                <?php if ($websitePlans): ?>
                    <div><p class="site-home-eyebrow">Plans and pricing</p><h2 id="website-plans-heading">Choose your website plan.</h2></div>
                    <p>Monthly prices in USD. You’ll review the current price before you order.</p>
                <?php else: ?>
                    <h2 id="website-plans-heading">Website plan availability</h2>
                <?php endif; ?>
            </div>
            <?php if ($hasBuilder) require __DIR__ . '/public/partials/kept-design.php'; ?>
            <?php if ($websitePlans === []): ?>
                <div class="site-home-empty"><h3>Website plans aren’t available right now.</h3><p>You can still create an account and return to review plans later.</p><a class="site-home-button" href="/register">Create an account</a></div>
            <?php else: ?>
                <?php if ($comparison['email'] || $mixedHosting || count($capacities) > 1): ?>
                    <div class="home-price-tools" data-price-tools hidden>
                        <?php if ($mixedHosting): ?>
                            <fieldset class="home-plan-intent">
                                <legend>Website type</legend>
                                <div>
                                    <label><input type="radio" name="website-type" value="all" checked>All plans</label>
                                    <label><input type="radio" name="website-type" value="builder">Use Builder</label>
                                    <label><input type="radio" name="website-type" value="custom">Bring a site</label>
                                </div>
                            </fieldset>
                        <?php endif; ?>
                        <?php if (count($capacities) > 1): ?>
                            <label class="home-plan-size">Min. storage
                                <select class="form-select" data-min-storage>
                                    <option value="0">Any size</option>
                                    <?php foreach (array_slice($capacities, 1) as $gb): ?>
                                        <option value="<?= (int) $gb ?>"><?= (int) $gb ?> GB</option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endif; ?>
                        <?php if ($comparison['email']): ?>
                            <label class="home-email-estimate">Email estimate
                                <select data-mail-offer class="form-select" aria-describedby="home-estimate-note">
                                    <option value="">None</option>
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
                <div class="home-no-match" data-plan-empty hidden>
                    <h3>No website plan matches both choices.</h3>
                    <p>Choose a different storage size or compare all website plans.</p>
                    <button type="button" class="site-home-button" data-clear-fit>Show all website plans</button>
                </div>
                <div class="site-home-plan-grid" id="home-plan-results">
                    <?php foreach ($websitePlans as $plan): ?>
                        <article class="site-home-plan" data-host-cents="<?= $plan['cents'] ?>" data-builder="<?= (int) $plan['builder'] ?>"
                                 data-capacity="<?= (int) $plan['storage'] ?>">
                            <div class="home-plan-head">
                                <div>
                                    <p class="site-home-eyebrow"><?= e($plan['product']) ?></p>
                                    <h3><?= e($plan['name']) ?></h3>
                                    <p class="site-home-price"><strong><?= format_money($plan['price']) ?></strong><span> / month</span></p>
                                </div>
                                <svg class="home-plan-art" viewBox="0 0 152 112" fill="none" aria-hidden="true" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <?php if ($plan['builder']): ?>
                                        <path class="plan-soft" d="M8 73a50 50 0 0 1 96-27l16 61H8z"/>
                                        <rect x="29" y="18" width="104" height="75" rx="8" class="plan-paper"/>
                                        <path d="M29 34h104M39 26h1m6 0h1m6 0h1"/>
                                        <rect x="40" y="45" width="33" height="9" rx="2" class="plan-strong"/>
                                        <path d="M40 63h26M40 70h20M40 79h10"/>
                                        <rect x="86" y="43" width="35" height="35" rx="4" class="plan-soft"/>
                                        <path class="plan-accent" d="M86 71l10-11 5 4 7-8 13 14v4q0 4-4 4H90q-4 0-4-4z"/>
                                        <circle cx="95" cy="52" r="3" class="plan-accent"/>
                                        <path class="plan-strong" d="M72 68l32 16-14 4 9 13-8 5-9-14-7 10z"/>
                                        <path class="plan-accent" d="M15 21V7m-7 7h14m116 82v10m-5-5h10"/>
                                    <?php else: ?>
                                        <path class="plan-soft" d="M21 76l18-57 66-10 45 75-88 25z"/>
                                        <path class="plan-accent" d="M15 36V23q0-6 6-6h24l10 10h59q7 0 7 7v54H15z"/>
                                        <rect x="24" y="35" width="108" height="62" rx="7" class="plan-paper"/>
                                        <path d="M24 49h108M33 42h1m6 0h1m6 0h1"/>
                                        <path stroke-width="4" d="M51 62 40 72l11 9m25-19 11 10-11 9M67 59l-8 26"/>
                                        <circle cx="119" cy="82" r="23" class="plan-strong"/>
                                        <path class="plan-inverse" stroke-width="4" d="M119 94V71m-10 10 10-10 10 10"/>
                                        <path class="plan-accent" d="M134 12v12m-6-6h12M11 89v12m-6-6h12"/>
                                    <?php endif; ?>
                                </svg>
                            </div>
                            <p class="home-plan-total" hidden></p>
                            <ul>
                                <li><?= $plan['builder'] ? 'Design your website in Visual Builder' : 'Bring your own site · No Builder' ?></li>
                                <li><?= (int) $plan['storage'] ?> GB site storage</li>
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

        <?php if ($websitePlans): ?>
        <section class="site-home-start" aria-labelledby="home-start-heading">
            <div><p class="site-home-eyebrow">Know what comes next</p><h2 id="home-start-heading" tabindex="-1">A clear path to your workspace.</h2><p>Creating an account does not place an order, charge you, or activate hosting.</p></div>
            <ol>
                <li><strong>Create your account.</strong><span>Use your name, business name, and email.</span></li>
                <li><strong>Review your plan.</strong><span>Check the current price and details before continuing.</span></li>
                <?php if ($hasBuilder && !$hasHostingOnly): ?>
                    <li><strong>Start a draft.</strong><span>After setup, enable Builder on your new empty website. Preview your changes before you publish.</span></li>
                <?php else: ?>
                    <li><strong>Follow your setup.</strong><span>Track service setup and any invoice in the dashboard.</span></li>
                <?php endif; ?>
            </ol>
        </section>
        <?php endif; ?>
        <?php require __DIR__ . '/public/partials/home-learning.php'; ?>
        <?php if (isset($publicSupportContact)): ?>
            <section class="home-questions" aria-labelledby="home-contact">
                <div>
                    <p class="site-home-eyebrow">Talk to us</p>
                    <h2 id="home-contact" tabindex="-1">Questions before you get started?</h2>
                </div>
                <div>
                    <p>Ask about a website plan, moving an existing site, or getting help with your account. Sending an email opens your own email app; it does not place an order or create an account.</p>
                    <p><a class="site-home-text-link text-break" href="<?= e($publicSupportContact['href']) ?>"><?= e($publicSupportContact['address']) ?></a></p>
                    <p class="site-home-note">Please don’t share passwords, payment details or reset links.</p>
                </div>
            </section>
        <?php endif; ?>
        <footer class="site-home-footer"><span>SiteCritter · A workspace for your website.</span><a href="/login">Already have an account? Sign in</a></footer>
    </div>
</div>
