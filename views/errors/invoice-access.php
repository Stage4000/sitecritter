<?php
[$status] = $scope('status');
[$title, $detail] = match ($status) {
    403 => ['Sign in directly', 'Invoices are private. To view your own, leave support or preview mode and sign in with your customer account.'],
    503 => ['Try again soon', 'We couldn’t load this invoice. Open it from your list in a moment. Viewing an invoice doesn’t make a payment.'],
    default => ['Invoice not found', 'Check your invoice list. If you used a different email for the order, sign in with that address.'],
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Billing</title>
    <link rel="stylesheet" href="/assets/invoice-access.css?v=1">
</head>
<body>
    <main>
        <div class="message">
            <p class="label">
                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 2h12v16l-3-2-3 2-3-2-3 2zM7 6h6M7 10h4"/>
                </svg>
                Billing
            </p>
            <h1><?= e($title) ?></h1>
            <p><?= e($detail) ?></p>
            <?php if ($status === 403): ?>
                <a href="/dashboard">Back to dashboard</a>
            <?php else: ?>
                <a href="/dashboard#invoices">View my invoices</a>
            <?php endif; ?>
        </div>
        <img src="/assets/scenes/sitecritter-account-doorway-v1-512.webp" width="512" height="341" alt="">
    </main>
</body>
</html>
