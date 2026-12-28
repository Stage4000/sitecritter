<div class="container site-dashboard dashboard-home site-dashboard-is-new py-3">
    <header class="site-dashboard-intro site-page-header">
        <h1>Dashboard</h1>
        <?php if ($websiteUnavailable): ?>
            <a class="site-link" href="/catalog">Plan availability</a>
        <?php else: ?>
            <a class="site-link" href="/account">Account settings</a>
        <?php endif; ?>
    </header>
    <section class="site-dashboard-focus site-dashboard-welcome" aria-labelledby="dashboard-next-heading">
        <div>
            <p class="site-dashboard-kicker">Welcome to SiteCritter</p>
            <?php if ($websiteUnavailable): ?>
                <h2 id="dashboard-next-heading">Your account is ready</h2>
                <?php if ($websiteGuide->readFailed): ?>
                    <p>We couldn’t check website plans. Try <a href="/catalog?category=websites&amp;from=dashboard">checking again</a> or review your account details.</p>
                <?php else: ?>
                    <p>Website plans aren’t available for this account right now. You can still check your contact details and manage your sign-in.</p>
                <?php endif; ?>
            <?php else: ?>
                <h2 id="dashboard-next-heading">Start your website</h2>
                <?php if ($directOwner && !empty($websiteGuide->builder)) require dirname(__DIR__, 2) . '/public/partials/kept-design.php'; ?>
                <p>
                    <span class="welcome-plan"><?php if (!empty($websiteGuide->builder) && !empty($websiteGuide->existing)): ?>
                        Compare plans for building a new website or hosting one you already own.
                    <?php elseif (!empty($websiteGuide->builder)): ?>
                        Choose a plan with Builder to design a new website.
                    <?php elseif (!empty($websiteGuide->existing)): ?>
                        Review hosting options for a website you already own.
                    <?php else: ?>
                        Check which plans are available for your account.
                    <?php endif; ?></span>
                    <?php if ($directOwner && !empty($websiteGuide->builder)): ?>
                        <span class="welcome-layout">Choose a plan with Builder to use this layout.</span>
                    <?php endif; ?>
                    You can review the price before you order.
                </p>
            <?php endif; ?>
        </div>
        <?php if ($websiteUnavailable): ?>
            <a class="btn btn-primary" href="/account">Review account</a>
        <?php else: ?>
            <a class="btn btn-primary" href="/catalog">Browse plans</a>
        <?php endif; ?>
        <figure class="site-dashboard-welcome-art" aria-hidden="true">
            <img class="site-dashboard-scene" src="/assets/scenes/sitecritter-guide-red-v2-512.webp"
                 srcset="/assets/scenes/sitecritter-guide-red-v2-512.webp 512w, /assets/scenes/sitecritter-guide-red-v2-1024.webp 1024w, /assets/scenes/sitecritter-guide-red-v2-1536.webp 1536w"
                 sizes="(min-width: 64rem) 24rem, calc(100vw - 4rem)" width="1536" height="1024" alt="" decoding="async">
        </figure>
    </section>
    <?php if ($directOwner && !$websiteUnavailable): ?>
    <script>
    (() => {
        const welcome = document.currentScript.previousElementSibling;
        const plans = welcome.querySelector('a[href="/catalog"]');
        const sample = welcome.querySelector('[data-design-memory]');
        if (sample) {
            sample.querySelector('[data-forget]').addEventListener('click', () => plans.focus());
            sample.addEventListener('change', () => {
                if (sample.hidden) plans.focus();
            });
        }

        // Carry only a direct catalog navigation hint. The catalog checks availability again.
        const prefix = location.origin + '/catalog?plan=';
        if (!document.referrer.startsWith(prefix)) return;
        const id = document.referrer.slice(prefix.length);
        if (!/^[1-9][0-9]{0,18}$/.test(id)) return;
        plans.href = '/catalog?plan=' + id + '#plan-' + id;
        plans.textContent = 'Return to plan';
    })();
    </script>
    <?php endif; ?>
    <section class="dashboard-guide" id="first-website-guide" aria-labelledby="services">
        <h2 id="services" tabindex="-1"><?= $websiteUnavailable ? 'Finding your services' : 'How to get online' ?></h2>
        <div class="dashboard-guide-steps">
            <details class="card">
                <summary id="websites">
                    <span class="dashboard-guide-step" aria-hidden="true">01</span>
                    <span><?= $websiteUnavailable ? 'Missing a website?' : 'Set up your website' ?></span>
                </summary>
                <?php if ($websiteUnavailable): ?>
                    <p>No websites are linked to this account. Check the email on your last invoice and sign in with that address.</p>
                <?php else: ?>
                    <?php if (!empty($websiteGuide->builder)): ?>
                        <p>With Builder, you can edit a private draft before you publish.</p>
                    <?php endif; ?>
                    <?php if (!empty($websiteGuide->existing)): ?>
                        <p>Already have site files? Check which plans support hosting an existing site before ordering.</p>
                    <?php endif; ?>
                    <p>Review the plan details and any approval requirements before you start.</p>
                <?php endif; ?>
            </details>
            <details class="card">
                <summary id="domains">
                    <span class="dashboard-guide-step" aria-hidden="true">02</span>
                    <span><?= $websiteUnavailable ? 'Domain names' : 'Connect a domain' ?></span>
                </summary>
                <?php if ($websiteUnavailable): ?>
                    <p>Creating an account doesn’t move your domain. Keep your current domain settings in place.</p>
                <?php else: ?>
                    <p>Your domain is the address people use to find your website. Once you have hosting, open your website’s domain settings.</p>
                    <?php if (!empty($websiteGuide->existing)): ?>
                        <p>Moving an existing site? Keep the current site running until the new one is ready.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </details>
            <details class="card">
                <summary id="email">
                    <span class="dashboard-guide-step" aria-hidden="true">03</span>
                    <span><?= !empty($websiteGuide->email) && !$websiteUnavailable ? 'Email options' : 'Existing email' ?></span>
                </summary>
                <?php if (!empty($websiteGuide->email) && !$websiteUnavailable): ?>
                    <p>Once your website hosting is active, check Plans for compatible email options.</p>
                <?php endif; ?>
                <p>You can keep using your current email provider. Your sign-in address is separate from your website’s mailboxes.</p>
            </details>
        </div>
    </section>
    <details class="site-dashboard-account-records" open>
        <summary id="updates">Billing and account activity</summary>
        <div class="dashboard-first-billing">
            <div>
                <h2 id="subscriptions" tabindex="-1">Subscriptions</h2>
                <p>No subscriptions yet.</p>
            </div>
            <div>
                <h2 id="invoices" tabindex="-1">Invoices</h2>
                <p>No invoices yet.</p>
            </div>
            <?php if (!$websiteUnavailable): ?>
                <a class="site-link" href="/catalog">Explore plans</a>
            <?php endif; ?>
        </div>
    </details>
</div>
