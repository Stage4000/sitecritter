<div class="site-workspace" style="max-width:68rem;margin:0 auto;padding:1rem">
    <h1>Stock worksheet unavailable</h1>
    <p role="alert"><?= e($notice) ?></p>
    <p>No stock was changed. Review the saved variants before requesting another worksheet.</p>
    <?php if ($variantsPath !== null): ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($variantsPath) ?>">Back to variants and stock</a><?php else: ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/dashboard">Back to dashboard</a><?php endif; ?>
</div>
