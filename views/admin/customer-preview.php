<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/customer-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$expires, $invoice, $invoices, $name, $service] = $scope('expires', 'invoice', 'invoices', 'name', 'service');
    [$services] = $scope('services');
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Read-only customer preview | SiteCritter</title>
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { margin: 0; background: Canvas; color: CanvasText; }
        main { max-width: 46rem; margin: 0 auto; padding: clamp(1rem, 4vw, 2.5rem); }
        h1 { margin-block: 0 .75rem; overflow-wrap: anywhere; }
        section { margin-block-start: 1.5rem; border: 1px solid GrayText; border-radius: .75rem; padding: 1rem; overflow-wrap: anywhere; }
        button { min-block-size: 44px; padding-inline: 1rem; border-radius: .5rem; font: inherit; cursor: pointer; }
        button:focus-visible { outline: 3px solid Highlight; outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <h1>Customer dashboard preview</h1>
        <p><strong>Read only.</strong> You are still signed in as an administrator and cannot make changes here.</p>
        <p>This preview expires at <?= e($expires) ?>.</p>
        <form method="post" action="/admin/customer-preview/end">
            <?= csrf_input() ?>
            <button type="submit">End preview</button>
        </form>
        <section aria-labelledby="preview-customer">
            <h2 id="preview-customer"><?= e($name) ?></h2>
            <h3>Services</h3>
            <?php if ($services === []): ?>
                <p>No services.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($services as $service): ?>
                        <li><?= e($service['product']) ?> / <?= e($service['plan']) ?> (<?= e($service['status']) ?>)</li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <h3>Invoices</h3>
            <?php if ($invoices === []): ?>
                <p>No invoices.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($invoices as $invoice): ?>
                        <li>
                            <?= e(format_money($invoice['total'])) ?> (<?= e($invoice['status']) ?>)
                            <?php if ($invoice['due'] !== ''): ?>
                                &ndash; Due <?= e($invoice['due']) ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
