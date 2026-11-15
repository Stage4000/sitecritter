<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My access<?= $website === null ? '' : ' · ' . e($website) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="bg-body-tertiary">
<main class="container py-4 py-md-5" style="max-width:740px">
    <?php if ($website !== null): ?><p class="text-body-secondary mb-1"><?= e($website) ?></p><?php endif; ?>
    <h1>My access</h1>
    <?php if ($notice !== ''): ?><p class="alert alert-warning mt-3" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($website !== null && !$admitted): ?>
        <form class="card card-body p-3 p-md-4 mt-3" method="post" action="<?= e($path) ?>">
            <h2 class="h5">Member sign-in</h2>
            <p>Enter the one-time code the website owner shared with you.</p>
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="sign_in">
            <label class="form-label" for="member-access-code">Sign-in code</label>
            <input class="form-control mb-3" id="member-access-code" type="password" name="code" autocomplete="one-time-code" maxlength="64" required>
            <div><button class="btn btn-primary py-2" type="submit">Sign in</button></div>
        </form>
    <?php elseif ($admitted): ?>
        <section class="mt-3" aria-labelledby="member-pages-heading">
            <h2 id="member-pages-heading" class="h4">Your private pages</h2>
            <?php if ($pages === []): ?><p>No private pages are available to you right now.</p><?php else: ?>
                <ul class="list-unstyled d-grid gap-2">
                    <?php foreach ($pages as $page): ?>
                        <li class="card card-body p-3" style="overflow-wrap:anywhere">
                            <a class="d-flex align-items-center" style="min-height:44px" href="<?= e($path) ?>/pages/<?= (int) $page['id'] ?>"><?= e((string) $page['title']) ?></a>
                            <?php if ($page['expires_at'] !== null): ?><p class="mb-0">Available until <?= e(gmdate('M j, Y H:i', (int) $page['expires_at'])) ?> UTC</p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="mt-3" aria-labelledby="member-downloads-heading">
            <h2 id="member-downloads-heading" class="h4">Your downloads</h2>
            <?php if ($files === []): ?><p>No downloads are available to you right now.</p><?php else: ?>
                <ul class="list-unstyled d-grid gap-2">
                    <?php foreach ($files as $file): ?>
                        <li class="card card-body p-3" style="overflow-wrap:anywhere">
                            <a class="d-flex align-items-center" style="min-height:44px" href="<?= e($path) ?>/downloads/<?= (int) $file['id'] ?>"><?= e((string) $file['label']) ?> (PDF)</a>
                            <?php if ($file['expires_at'] !== null): ?><p class="mb-0">Available until <?= e(gmdate('M j, Y H:i', (int) $file['expires_at'])) ?> UTC</p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <form method="post" action="<?= e($path) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button class="btn btn-outline-secondary py-2" type="submit" name="action" value="sign_out">Sign out</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
