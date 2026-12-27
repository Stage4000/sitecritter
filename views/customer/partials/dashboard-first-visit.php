<div class="container site-dashboard dashboard-home site-dashboard-is-new py-3">
    <header class="site-dashboard-intro site-page-header">
        <h1>Dashboard</h1>
        <a class="site-link" href="/account">Account settings</a>
    </header>
    <section class="site-dashboard-focus site-dashboard-welcome" aria-labelledby="dashboard-next-heading">
        <div>
            <p class="site-dashboard-kicker">Welcome to SiteCritter</p>
            <h2 id="dashboard-next-heading">Start your website</h2>
            <?php if ($directOwner) require dirname(__DIR__, 2) . '/public/partials/kept-design.php'; ?>
            <p>
                <span class="welcome-plan">Choose a plan for the site you want to build or one you already own.</span>
                <span class="welcome-layout">Choose a plan with Builder to use this layout.</span>
                You can review the price before you order.
            </p>
        </div>
        <a class="btn btn-primary" href="/catalog">Browse plans</a>
        <figure class="site-dashboard-welcome-art" aria-hidden="true">
            <img class="site-dashboard-scene" src="/assets/scenes/sitecritter-guide-red-v2-512.webp"
                 srcset="/assets/scenes/sitecritter-guide-red-v2-512.webp 512w, /assets/scenes/sitecritter-guide-red-v2-1024.webp 1024w, /assets/scenes/sitecritter-guide-red-v2-1536.webp 1536w"
                 sizes="(min-width: 64rem) 24rem, calc(100vw - 4rem)" width="1536" height="1024" alt="" decoding="async">
        </figure>
    </section>
    <?php if ($directOwner): ?>
    <script>
    (() => {
        const welcome = document.currentScript.previousElementSibling;
        const plans = welcome.querySelector('a[href="/catalog"]');
        const sample = welcome.querySelector('[data-design-memory]');
        sample.querySelector('[data-forget]').addEventListener('click', () => plans.focus());
        sample.addEventListener('change', () => {
            if (sample.hidden) plans.focus();
        });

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
        <h2 id="services" tabindex="-1">How to get online</h2>
        <div class="dashboard-guide-steps">
            <details class="card">
                <summary id="websites">
                    <span class="dashboard-guide-step" aria-hidden="true">01</span>
                    <span>Set up your website</span>
                </summary>
                <p>Starting fresh? Look for a plan with Builder. You can edit a private draft before you publish.</p>
                <p>Already have site files? Check which plans support hosting an existing site before ordering.</p>
            </details>
            <details class="card">
                <summary id="domains">
                    <span class="dashboard-guide-step" aria-hidden="true">02</span>
                    <span>Connect a domain</span>
                </summary>
                <p>Your domain is the address people use to find your website. Once you have hosting, open your website’s domain settings.</p>
                <p>Moving an existing site? Keep the current site running until the new one is ready.</p>
            </details>
            <details class="card">
                <summary id="email">
                    <span class="dashboard-guide-step" aria-hidden="true">03</span>
                    <span>Add email if you need it</span>
                </summary>
                <p>After your website hosting is active, you can add email from Plans and create an address at your domain.</p>
                <p>Already use an email provider? You can keep it.</p>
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
            <a class="site-link" href="/catalog">Explore plans</a>
        </div>
    </details>
</div>
