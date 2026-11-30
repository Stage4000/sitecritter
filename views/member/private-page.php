<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e((string) $page['title']) ?> · <?= e((string) $page['website']) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="bg-body-tertiary">
<main class="container py-4 py-md-5" style="max-width:740px;overflow-wrap:anywhere">
    <p class="text-body-secondary mb-1"><?= e((string) $page['website']) ?></p>
    <a class="d-inline-flex align-items-center mb-2" style="min-height:44px" href="<?= e($path) ?>">Back to My access</a>
    <article class="card card-body p-3 p-md-4">
        <h1><?= e((string) $page['title']) ?></h1>
        <div style="white-space:pre-wrap"><?= e((string) $page['body']) ?></div>
        <?php if (is_string($page['attachment_label'] ?? null) && $page['attachment_label'] !== ''
            && (int) ($page['id'] ?? 0) > 0 && (int) ($page['generation'] ?? 0) > 0): ?>
            <section class="border-top mt-4 pt-3" aria-labelledby="private-page-download">
                <h2 class="h5" id="private-page-download">Page download</h2>
                <a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($path) ?>/pages/<?= (int) $page['id'] ?>/attachments/<?= (int) $page['generation'] ?>">Download <?= e($page['attachment_label']) ?> (PDF)</a>
            </section>
        <?php endif; ?>
    </article>
</main>
</body>
</html>
