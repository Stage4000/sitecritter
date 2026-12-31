<section class="home-notes" aria-labelledby="field-notes">
    <div class="site-home-section-heading">
        <div>
            <p class="site-home-eyebrow">The SiteCritter blog</p>
            <h2 id="field-notes" tabindex="-1">Small changes for a better website.</h2>
        </div>
        <p>Try one of these short tutorials with a page you already have, or sketch your first one on paper.</p>
    </div>
    <article class="notes-feature" aria-labelledby="first-screen">
        <div>
            <p class="site-home-eyebrow">Writing for the web</p>
            <h3 id="first-screen">Give the first screen one job.</h3>
            <p>A visitor lands on a florist’s homepage with a Friday deadline. “Welcome to our studio” sounds friendly. “Order Friday flowers for local pickup” answers their first question.</p>
            <details>
                <summary>Write a clearer headline</summary>
                <ol>
                    <li>Finish the sentence “People come here to…” with a single task. Use the visitor’s words.</li>
                    <li>Lead with the thing you offer. Add one detail that helps someone decide, such as the area you serve.</li>
                    <li>Choose a button that names the next step. If the link opens an inquiry form, “Ask about pickup” describes it better than “Buy now”.</li>
                </ol>
                <p>Cover the rest of the screen. Can someone tell what you offer and where that button takes them?</p>
            </details>
            <a class="site-home-text-link" href="/learn/first-screen" aria-label="Read the full guide: Give the first screen one job.">Read the full guide <span aria-hidden="true">↗</span></a>
        </div>
        <div class="notes-art" aria-hidden="true">
            <img src="/assets/scenes/sitecritter-workshop-red-v2-512.webp"
                 srcset="/assets/scenes/sitecritter-workshop-red-v2-512.webp 512w, /assets/scenes/sitecritter-workshop-red-v2-1024.webp 1024w"
                 sizes="(min-width: 48rem) 34vw, 80vw" loading="lazy" decoding="async" width="1024" height="683" alt="">
        </div>
    </article>
    <div class="notes-lessons">
        <article>
            <svg class="lesson-mark" viewBox="0 0 56 56" width="56" height="56" aria-hidden="true">
                <rect x="4" y="10" width="42" height="32" rx="5"/><circle cx="15" cy="20" r="3"/>
                <path d="m5 37 13-10 7 5 9-12 12 10M31 38h20M41 28v20"/>
            </svg>
            <div>
                <p class="site-home-eyebrow">Photography</p>
                <h3>Make one photo work twice.</h3>
                <p>A wide shot can look great on a laptop and lose the whole subject on a phone.</p>
                <details>
                    <summary>Plan a phone-friendly crop</summary>
                    <ol>
                        <li>Make a copy of a photo you have permission to use. Try a wide crop and a tall crop. Check what disappears at each edge.</li>
                        <li>Keep the most important detail near the middle. Put prices, hours and directions in page text so they stay readable.</li>
                        <li>Describe what the photo adds. For example, “The shop entrance is under the striped awning beside the ramp.” Leave decorative images undescribed.</li>
                    </ol>
                </details>
                <a class="site-home-text-link" href="/learn/phone-friendly-photos" aria-label="Read the full guide: Make one photo work twice.">Read the full guide <span aria-hidden="true">↗</span></a>
            </div>
        </article>
        <article>
            <svg class="lesson-mark" viewBox="0 0 56 56" width="56" height="56" aria-hidden="true">
                <rect x="6" y="5" width="34" height="45" rx="5"/><path d="M15 16h16M15 24h10M15 32h6"/>
                <circle cx="39" cy="37" r="13"/><path d="m33 37 4 4 8-9"/>
            </svg>
            <div>
                <p class="site-home-eyebrow">Before you share</p>
                <h3>Walk the page like a visitor.</h3>
                <p>Choose a real task, like finding opening hours, and start at the top of your page.</p>
                <details>
                    <summary>Run a preflight check</summary>
                    <ol>
                        <li>Compare every price, date, address and contact promise with your own records. Check the footer and the message after a form, too.</li>
                        <li>Tab through the links. Look for a visible focus outline, then check that each link goes where its label says. Stop before sending a form or placing an order.</li>
                        <li>Read the page at double text size. Check the narrowest screen you have for clipped headings and hard-to-reach buttons.</li>
                    </ol>
                </details>
                <a class="site-home-text-link" href="/learn/visitor-preflight" aria-label="Read the full guide: Walk the page like a visitor.">Read the full guide <span aria-hidden="true">↗</span></a>
            </div>
        </article>
    </div>
    <div class="site-home-actions mt-4"><a class="site-home-button" href="/learn">Browse all guides <span aria-hidden="true">↗</span></a></div>
</section>

<section class="home-questions" aria-labelledby="home-faq">
    <div>
        <p class="site-home-eyebrow">FAQ</p>
        <h2 id="home-faq" tabindex="-1">Before you get started.</h2>
    </div>
    <div>
        <details>
            <summary>What can I do with a SiteCritter account?</summary>
            <p>Sign in to see the services attached to your account, follow recorded setup progress and find invoices. The tools you see depend on your service and your access.</p>
        </details>
        <details>
            <summary>Does signing up start a subscription?</summary>
            <p>No. Creating an account does not place an order, charge you or activate hosting. Review any offer, price and renewal terms separately before you agree.</p>
        </details>
        <?php if ($hasBuilder): ?>
            <details>
                <summary>Do I need to manage a server?</summary>
                <p>No. On a new Builder plan, SiteCritter manages the website files and database. You work with pages, images and links in Builder.</p>
                <p>Already have a custom site? Ask support before choosing a plan. A custom site needs separate approval and is managed by the platform owner. Signing up does not move your existing site.</p>
            </details>
            <details>
                <summary>Can I change a starting design?</summary>
                <p>Yes. With Builder on an eligible website, you can change text and photos, add sections and reorder them. Replace example details before you publish. Saving a draft and publishing it are separate steps.</p>
                <a href="#page-designs">See starting designs</a>
            </details>
        <?php endif; ?>
        <?php if ($websitePlans === []): ?>
            <details>
                <summary>Why aren’t there any website plans here?</summary>
                <p>There are no website plans available for public signup here right now. If you’re already a customer, sign in with your existing account to check your services.</p>
            </details>
        <?php else: ?>
            <details>
                <summary>How should I compare plans?</summary>
                <p>Look at the tools listed on each plan and the storage your photos and files need. Check the current price before ordering.</p>
                <a href="#website-plans">Compare website options</a>
            </details>
        <?php endif; ?>
        <details>
            <summary>What if I already have a website?</summary>
            <p>Keep your current website and email working while you plan a move. Record who manages your domain, where your website and email are hosted, and what you need to preserve before changing anything.</p>
            <a href="/learn/moving-an-existing-website">Read the existing website checklist</a>
        </details>
        <details>
            <summary>What if I already have an account?</summary>
            <p>Use the same email you signed up with. If you’ve forgotten your password, start with account recovery so you can get back to your existing services.</p>
            <a href="/forgot-password">Recover account access</a>
        </details>
    </div>
</section>
