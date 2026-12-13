<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My access<?= $website === null ? '' : ' · ' . e($website) ?></title>
    <link rel="stylesheet" href="/assets/member-access.css">
</head>
<body class="member-access">
<main class="member-shell">
    <header class="member-intro">
        <div class="member-intro-copy">
            <p class="member-kicker">Private member area</p>
            <h1>My access</h1>
            <?php if ($website !== null): ?><p class="member-site"><?= e($website) ?></p><?php endif; ?>
            <?php if ($admitted): ?><p class="member-quiet">Open the pages or files this website has shared with you.</p><?php else: ?><p class="member-quiet">Your private pages and downloads are one sign-in away.</p><?php endif; ?>
        </div>
        <img class="member-guide" src="/assets/scenes/sitecritter-guide-red-v2-512.webp"
             srcset="/assets/scenes/sitecritter-guide-red-v2-512.webp 512w, /assets/scenes/sitecritter-guide-red-v2-1024.webp 1024w"
             sizes="(min-width: 760px) 280px, 180px" width="512" height="340" alt="" aria-hidden="true" decoding="async">
    </header>
    <?php if ($notice !== ''): ?><p class="member-notice" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($website !== null && !$admitted): ?>
        <form class="member-card" method="post" action="<?= e($path) ?>" aria-labelledby="member-sign-in">
            <h2 id="member-sign-in">Member sign-in</h2>
            <p>Enter the one-time code the website owner shared with you.</p>
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="sign_in">
            <label class="member-label" for="member-access-code">Sign-in code</label>
            <div class="member-code-entry">
                <input class="member-code" id="member-access-code" type="password" name="code" autocomplete="one-time-code" maxlength="64" required>
                <button class="member-code-toggle" type="button" data-member-code-toggle aria-controls="member-access-code" aria-pressed="false" hidden>Show code</button>
            </div>
            <button class="member-button" type="submit">Sign in</button>
        </form>
    <?php elseif ($admitted): ?>
        <section class="member-card" aria-labelledby="member-pages-heading">
            <h2 id="member-pages-heading">Your private pages</h2>
            <?php if ($pages === []): ?><p class="member-quiet">No private pages are available to you right now.</p><?php else: ?>
                <ul class="member-list">
                    <?php foreach ($pages as $page): ?>
                        <li>
                            <a class="member-link" href="<?= e($path) ?>/pages/<?= (int) $page['id'] ?>"><?= e((string) $page['title']) ?></a>
                            <?php if ($page['expires_at'] !== null): ?><p class="member-quiet">Available until <?= e(gmdate('M j, Y H:i', (int) $page['expires_at'])) ?> UTC</p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="member-card" aria-labelledby="member-downloads-heading">
            <h2 id="member-downloads-heading">Your downloads</h2>
            <?php if ($files === []): ?><p class="member-quiet">No downloads are available to you right now.</p><?php else: ?>
                <ul class="member-list">
                    <?php foreach ($files as $file): ?>
                        <li>
                            <a class="member-link" href="<?= e($path) ?>/downloads/<?= (int) $file['id'] ?>"><?= e((string) $file['label']) ?> <span class="member-badge">(PDF)</span></a>
                            <?php if ($file['expires_at'] !== null): ?><p class="member-quiet">Available until <?= e(gmdate('M j, Y H:i', (int) $file['expires_at'])) ?> UTC</p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <form method="post" action="<?= e($path) ?>" class="member-action-bar">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button class="member-button secondary" type="submit" name="action" value="sign_out">Sign out</button>
        </form>
    <?php endif; ?>
</main>
<?php if ($website !== null && !$admitted): ?><script src="/assets/member-code-visibility.js" defer></script><?php endif; ?>
</body>
</html>
