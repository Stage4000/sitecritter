<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/customer-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$expires, $invoice, $invoices, $name, $service] = $scope('expires', 'invoice', 'invoices', 'name', 'service');
    [$services] = $scope('services');
}
$attention = static fn (string $state): bool =>
    \App\Services\DashboardWebsiteFilter::bucket($state) === 'attention' || $state === 'awaiting_payment';
$flagged = array_filter($services, static fn (array $row): bool => $attention($row['status']));
$serviceLabel = static fn (string $state): string => match ($state) {
    'runtime_ready' => 'Not public yet',
    'provisioning' => 'Being set up',
    'awaiting_payment' => 'Payment needed',
    default => ucfirst(str_replace('_', ' ', $state)),
};
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Read-only customer preview | SiteCritter</title>

    <style>
        :root {
            color-scheme: light dark;
            font: 100%/1.55 system-ui, sans-serif;
            --canvas: #f7f6f7; --paper: #fff; --ink: #242126; --muted: #635d66;
            --edge: #d8d3da; --accent: #a51f32; --soft: #fff0f1;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --canvas: #18171a; --paper: #242227; --ink: #f6f3f5; --muted: #c6bec8;
                --edge: #655c68; --accent: #ffacb5; --soft: #40232b;
            }
        }
        body { margin: 0; background: var(--canvas); color: var(--ink); }
        main { max-width: 68rem; margin-inline: auto; padding: clamp(.875rem, 3vw, 2rem); overflow-wrap: anywhere; }
        header, li, dl { display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; }
        header { border-block-end: 1px solid var(--edge); padding-block-end: 1rem; }
        h1, h2, h3, p, dd, ul { margin: 0; }
        h1 { font-size: 1.05rem; }
        h2 { margin-block: 1.75rem .5rem; font-size: clamp(1.8rem, 4vw, 3rem); letter-spacing: -.045em; line-height: 1.15; }
        h3 { font-size: 1.25rem; }
        small, p, dt { color: var(--muted); }
        strong, .attention { color: var(--accent); }
        button {
            min-block-size: 44px; padding: .5rem 1rem; max-inline-size: 100%; overflow-wrap: anywhere;
            color: var(--paper); border: 1px solid var(--ink); background: var(--ink); border-radius: .7rem;
            font: inherit; font-weight: 650; cursor: pointer;
        }
        button:hover { background: var(--accent); border-color: var(--accent); }
        :focus-visible { outline: 3px solid var(--accent); outline-offset: 3px; }
        dl, article, aside { padding: clamp(.875rem, 2.5vw, 1.5rem); background: var(--paper); border: 1px solid var(--edge); border-radius: 1rem; }
        dl { margin-block: 1.5rem; }
        dl > div { flex: 1 1 9rem; }
        dd { font-size: 1.7rem; font-weight: 750; font-variant-numeric: tabular-nums; }
        .records { display: grid; gap: 1rem; align-items: start; }
        article, header > *, li > * { min-inline-size: 0; }
        ul { padding: 0; }
        li { margin-block-start: 1rem; padding-block-start: 1rem; border-block-start: 1px solid var(--edge); }
        bdi, small { display: block; }
        li > span { padding: .25rem .65rem; background: var(--canvas); border-radius: .5rem; font-size: .9rem; font-weight: 600; }
        li .attention { background: var(--soft); }
        aside { margin-block: 1rem; }
        aside p, article > p { margin-block-start: .5rem; }
        @media (min-width: 48rem) { .records { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); } }
    </style>
</head>
<body>
    <main>
        <header>
            <div>
                <h1>Customer dashboard preview</h1>
                <p><strong>Read only.</strong> You’re still signed in as an administrator.</p>
                <small>Preview expires at <?= e($expires) ?>.</small>
            </div>
            <form method="post" action="/admin/customer-preview/end">
                <?= csrf_input() ?>
                <button type="submit">End preview</button>
            </form>
        </header>
        <section aria-labelledby="preview-customer">
            <h2 id="preview-customer"><bdi><?= e($name) ?></bdi></h2>
            <p>This summary shows saved service and invoice records. It doesn’t check live website availability.</p>
            <dl aria-label="Customer summary">
                <div><dt>Services</dt><dd><?= count($services) ?></dd></div>
                <div><dt>Services to review</dt><dd class="<?= $flagged ? 'attention' : '' ?>"><?= count($flagged) ?></dd></div>
                <div><dt>Invoices</dt><dd><?= count($invoices) ?></dd></div>
            </dl>
            <div class="records">
                <article aria-labelledby="preview-services">
                    <h3 id="preview-services">Services</h3>
                    <?php if ($services === []): ?>
                        <p>No services.</p>
                        <p>An account can exist before a service is ordered.</p>
                    <?php else: ?>
                        <?php if ($flagged): ?>
                            <p>Check the highlighted records in the admin service directory after you end preview.</p>
                        <?php endif; ?>
                        <ul>
                            <?php foreach ($services as $service): ?>
                                <li>
                                    <div><bdi><?= e($service['product']) ?></bdi><small><bdi><?= e($service['plan']) ?></bdi></small></div>
                                    <span class="<?= $attention($service['status']) ? 'attention' : '' ?>"><?= e($serviceLabel($service['status'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </article>
                <article aria-labelledby="preview-invoices">
                    <h3 id="preview-invoices">Invoices</h3>
                    <?php if ($invoices === []): ?>
                        <p>No invoices.</p>
                    <?php else: ?>
                        <ul>
                            <?php foreach ($invoices as $invoice): ?>
                                <li>
                                    <div>
                                        <b><?= e(format_money($invoice['total'])) ?></b>
                                        <?php if ($invoice['due'] !== ''): ?><small>Due <?= e($invoice['due']) ?></small><?php endif; ?>
                                    </div>
                                    <span><?= e(ucfirst(str_replace('_', ' ', $invoice['status']))) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </article>
            </div>
        </section>
        <aside aria-labelledby="preview-scope">
            <h3 id="preview-scope">Where customers work</h3>
            <p>Customers sign in directly to open their website tools, check setup and manage their account. Available tools depend on their plan and service status.</p>
            <p>End preview to return to the customer record. This view can’t edit content, place orders or collect payments.</p>
        </aside>
    </main>
</body>
</html>
