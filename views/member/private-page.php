<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e((string) $page['title']) ?> · <?= e((string) $page['website']) ?></title>
    <link rel="stylesheet" href="/assets/member-access.css">
</head>
<body class="member-access">
<main class="member-shell">
    <nav class="member-crumb" aria-label="Member navigation">
        <a class="member-link" href="<?= e($path) ?>">Back to My access</a>
    </nav>
    <article class="member-card member-page">
        <header class="member-page-head">
            <p class="member-kicker">Private member page</p>
            <h1><?= e((string) $page['title']) ?></h1>
            <p class="member-site"><?= e((string) $page['website']) ?></p>
        </header>
        <div class="member-content"><?= e((string) $page['body']) ?></div>
        <?php if (is_string($page['attachment_label'] ?? null) && $page['attachment_label'] !== ''
            && (int) ($page['id'] ?? 0) > 0 && (int) ($page['generation'] ?? 0) > 0): ?>
            <section class="member-attachment" aria-labelledby="private-page-download">
                <h2 id="private-page-download">Page download</h2>
                <a class="member-link" href="<?= e($path) ?>/pages/<?= (int) $page['id'] ?>/attachments/<?= (int) $page['generation'] ?>">Download <?= e($page['attachment_label']) ?> <span class="member-badge">(PDF)</span></a>
            </section>
        <?php endif; ?>
    </article>
</main>
</body>
</html>
