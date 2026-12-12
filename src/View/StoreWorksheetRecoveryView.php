<?php

declare(strict_types=1);

namespace App\View;

use App\Application;

final class StoreWorksheetRecoveryView
{
    /**
     * @param array{service:int,product:int}|null $variants
     * @param array{stock?:string,q?:string} $filters
     */
    public static function render(Application $app, string $notice, ?array $variants, array $filters): string
    {
        $path = $variants === null ? null
            : '/services/' . $variants['service'] . '/store/products/' . $variants['product'] . '/variants';
        if ($path !== null && $filters !== []) {
            $path .= '?' . http_build_query($filters, '', '&', PHP_QUERY_RFC3986);
        }
        return DefaultLayout::renderContent($app, self::body($notice, $path));
    }

    public static function body(string $notice, ?string $variantsPath): string
    {
        ob_start();
        try {
?><div class="site-workspace" style="max-width:68rem;margin:0 auto;padding:1rem">
    <h1>Stock worksheet unavailable</h1>
    <p role="alert"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p>
    <p>No stock was changed. Review the saved variants before requesting another worksheet.</p>
    <?php if ($variantsPath !== null): ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= htmlspecialchars($variantsPath, ENT_QUOTES, 'UTF-8') ?>">Back to variants and stock</a><?php else: ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/dashboard">Back to dashboard</a><?php endif; ?>
</div>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
