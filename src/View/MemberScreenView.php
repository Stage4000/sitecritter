<?php

declare(strict_types=1);

namespace App\View;

use UnexpectedValueException;

final class MemberScreenView
{
    /** @param array<mixed> $page */
    public static function memberPage(array $page, string $path): string
    {
        $title = self::text($page['title'] ?? null);
        $website = self::text($page['website'] ?? null);
        $body = self::text($page['body'] ?? null);
        $label = self::optionalLabel($page['attachment_label'] ?? null);
        $id = self::number($page['id'] ?? 0);
        $generation = self::number($page['generation'] ?? 0);
        ob_start();
        try {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= self::escape($title) ?> · <?= self::escape($website) ?></title>
    <link rel="stylesheet" href="/assets/member-access.css">
</head>
<body class="member-access">
<main class="member-shell">
    <nav class="member-crumb" aria-label="Member navigation">
        <a class="member-link" href="<?= self::escape($path) ?>">Back to My access</a>
    </nav>
    <article class="member-card member-page">
        <header class="member-page-head">
            <p class="member-kicker">Private member page</p>
            <h1><?= self::escape($title) ?></h1>
            <p class="member-site"><?= self::escape($website) ?></p>
        </header>
        <div class="member-content"><?= self::escape($body) ?></div>
        <?php if ($label !== null && $label !== '' && $id > 0 && $generation > 0): ?>
            <section class="member-attachment" aria-labelledby="private-page-download">
                <h2 id="private-page-download">Page download</h2>
                <a class="member-link" href="<?= self::escape($path) ?>/pages/<?= $id ?>/attachments/<?= $generation ?>">Download <?= self::escape($label) ?> <span class="member-badge">(PDF)</span></a>
            </section>
        <?php endif; ?>
    </article>
</main>
</body>
</html>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @param list<array<mixed>> $files
     * @param list<array<mixed>> $pages
     */
    public static function memberDownloads(
        ?string $website,
        string $path,
        string $csrf,
        bool $admitted,
        array $files,
        array $pages,
        string $notice,
    ): string {
        ob_start();
        try {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My access<?= $website === null ? '' : ' · ' . self::escape($website) ?></title>
    <link rel="stylesheet" href="/assets/member-access.css">
</head>
<body class="member-access">
<main class="member-shell">
    <header class="member-intro">
        <div class="member-intro-copy">
            <p class="member-kicker">Private member area</p>
            <h1>My access</h1>
            <?php if ($website !== null): ?><p class="member-site"><?= self::escape($website) ?></p><?php endif; ?>
            <?php if ($admitted): ?><p class="member-quiet">Open the pages or files this website has shared with you.</p><?php else: ?><p class="member-quiet">Your private pages and downloads are one sign-in away.</p><?php endif; ?>
        </div>
        <img class="member-guide" src="/assets/scenes/sitecritter-guide-red-v2-512.webp"
             srcset="/assets/scenes/sitecritter-guide-red-v2-512.webp 512w, /assets/scenes/sitecritter-guide-red-v2-1024.webp 1024w"
             sizes="(min-width: 760px) 280px, 180px" width="512" height="340" alt="" aria-hidden="true" decoding="async">
    </header>
    <?php if ($notice !== ''): ?><p class="member-notice" role="alert"><?= self::escape($notice) ?></p><?php endif; ?>
    <?php if ($website !== null && !$admitted): ?>
        <form class="member-card" method="post" action="<?= self::escape($path) ?>" aria-labelledby="member-sign-in">
            <h2 id="member-sign-in">Member sign-in</h2>
            <p>Enter the one-time code the website owner shared with you.</p>
            <input type="hidden" name="_csrf" value="<?= self::escape($csrf) ?>">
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
                    <?php foreach ($pages as $page):
                        $itemId = self::number($page['id'] ?? null);
                        $itemText = self::text($page['title'] ?? null);
                        $expiresAt = self::optionalNumber($page['expires_at'] ?? null);
                    ?>
                        <li>
                            <a class="member-link" href="<?= self::escape($path) ?>/pages/<?= $itemId ?>"><?= self::escape($itemText) ?></a>
                            <?php if ($expiresAt !== null): ?><p class="member-quiet">Available until <?= self::escape(gmdate('M j, Y H:i', $expiresAt)) ?> UTC</p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="member-card" aria-labelledby="member-downloads-heading">
            <h2 id="member-downloads-heading">Your downloads</h2>
            <?php if ($files === []): ?><p class="member-quiet">No downloads are available to you right now.</p><?php else: ?>
                <ul class="member-list">
                    <?php foreach ($files as $file):
                        $itemId = self::number($file['id'] ?? null);
                        $itemText = self::text($file['label'] ?? null);
                        $expiresAt = self::optionalNumber($file['expires_at'] ?? null);
                    ?>
                        <li>
                            <a class="member-link" href="<?= self::escape($path) ?>/downloads/<?= $itemId ?>"><?= self::escape($itemText) ?> <span class="member-badge">(PDF)</span></a>
                            <?php if ($expiresAt !== null): ?><p class="member-quiet">Available until <?= self::escape(gmdate('M j, Y H:i', $expiresAt)) ?> UTC</p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <form method="post" action="<?= self::escape($path) ?>" class="member-action-bar">
            <input type="hidden" name="_csrf" value="<?= self::escape($csrf) ?>">
            <button class="member-button secondary" type="submit" name="action" value="sign_out">Sign out</button>
        </form>
    <?php endif; ?>
</main>
<?php if ($website !== null && !$admitted): ?><script src="/assets/member-code-visibility.js" defer></script><?php endif; ?>
</body>
</html>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private static function text(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        throw new UnexpectedValueException('Private screen text is unavailable.');
    }

    private static function optionalLabel(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function optionalNumber(mixed $value): ?int
    {
        return $value === null ? null : self::number($value);
    }

    private static function number(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }
        throw new UnexpectedValueException('Private screen metadata is unavailable.');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
