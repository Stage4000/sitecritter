<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Standalone reading of a validated publication snapshot, with no application layout or session data. */
final class ForumPublicRenderer
{
    /** @param array<mixed> $entry */
    private static function readingId(array $entry): int
    {
        if (!is_int($entry['id'] ?? null)) { throw new DomainException('Reading unavailable.'); }
        return $entry['id'];
    }

    /** @param array<mixed> $snapshot
     * @param callable(string,?int):string $link
     * @param null|array{backUrl:string} $preview
     */
    public function render(array $snapshot, callable $link, string $kind = 'index', ?int $id = null, ?array $preview = null, string $query = '', ?string $searchError = null, int $pageNumber = 1, ?string $returnList = null): string
    {
        if (!in_array($kind, ['index', 'category', 'thread'], true)) { throw new DomainException('Reading unavailable.'); }
        if (!is_array($snapshot['site'] ?? null) || !is_string($snapshot['site']['name'] ?? null)
            || !is_array($snapshot['categories'] ?? null) || !is_array($snapshot['threads'] ?? null)) {
            throw new DomainException('Reading unavailable.');
        }
        $site = $snapshot['site'];
        $categories = array_values(array_filter($snapshot['categories'], 'is_array'));
        $threads = array_values(array_filter($snapshot['threads'], 'is_array'));
        if (count($categories) !== count($snapshot['categories']) || count($threads) !== count($snapshot['threads'])) {
            throw new DomainException('Reading unavailable.');
        }
        $category = $thread = null;
        if ($kind === 'category') {
            foreach ($categories as $entry) { if ($entry['id'] === $id) { $category = $entry; break; } }
            if ($category === null) { throw new DomainException('Reading unavailable.'); }
        } elseif ($kind === 'thread') {
            foreach ($threads as $entry) { if ($entry['id'] === $id) { $thread = $entry; break; } }
            if ($thread === null) { throw new DomainException('Reading unavailable.'); }
            foreach ($categories as $entry) { if ($entry['id'] === $thread['categoryId']) { $category = $entry; break; } }
            if ($category === null) { throw new DomainException('Reading unavailable.'); }
        }
        $categoryId = $category === null ? null : self::readingId($category);
        $searchable = $preview === null && $thread === null;
        $visibleThreads = ForumReadingSearch::filter($threads, $searchable ? $query : '', $kind === 'category' ? $id : null);
        $matchingCount = count($visibleThreads);
        $pageCount = $searchable ? max(1, (int) ceil($matchingCount / ForumReadingSearch::PAGE_SIZE)) : 1;
        if ($searchable && $pageNumber > $pageCount) {
            $searchError = 'There are no results on that page. Showing the first page.';
            $pageNumber = 1;
        }
        $pageNumber = max(1, $pageNumber);
        if ($searchable) {
            $visibleThreads = array_slice($visibleThreads, ($pageNumber - 1) * ForumReadingSearch::PAGE_SIZE, ForumReadingSearch::PAGE_SIZE);
        }
        $title = $thread['title'] ?? $category['name'] ?? 'Community';
        $accent = is_string($site['accent'] ?? null) && preg_match('/\A#(?:[a-fA-F0-9]{3}|[a-fA-F0-9]{6})\z/D', $site['accent']) === 1
            ? $site['accent'] : '#0d6efd';
        $fontPair = ($snapshot['schema'] ?? null) === 2 ? BuilderTypography::normalize($site['fontPair'] ?? null) : 'original';
        $typeStyles = BuilderTypography::styles($fontPair);
        $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $url = static function (string $view, ?int $item = null, bool $keepSearch = true, int $page = 1) use ($escape, $link, $preview, $query, $kind): string {
            $params = [];
            if ($preview === null && $keepSearch && $query !== '') { $params['q'] = $query; }
            if ($preview === null && $page > 1) {
                $params['page'] = $page;
                if ($view === 'thread') { $params['from'] = $kind; }
            }
            return $escape($link($view, $item) . ($params !== [] ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : ''));
        };
        $resultLabel = $matchingCount . ($query === '' ? ' published ' : ' matching ')
            . ($matchingCount === 1 ? 'discussion' : 'discussions');
        $pageLinks = static function () use ($id, $kind, $pageCount, $pageNumber, $url): void {
            if ($pageCount <= 1) { return; }
            ?>
            <nav class="reading-pagination" aria-label="Discussion pages">
                <?php if ($pageNumber > 1): ?><a rel="prev" href="<?= $url($kind, $id, true, $pageNumber - 1) ?>#discussion-results">Previous page</a><?php endif; ?>
                <span>Page <?= $pageNumber ?> of <?= $pageCount ?></span>
                <?php if ($pageNumber < $pageCount): ?><a rel="next" href="<?= $url($kind, $id, true, $pageNumber + 1) ?>#discussion-results">Next page</a><?php endif; ?>
            </nav>
            <?php
        };

        ob_start();
        try {
            ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= $escape($title) ?> · <?= $escape($site['name']) ?></title>
    <?php if ($preview !== null): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
    <style>
        :root{color-scheme:light dark;--paper:#f5f7fa;--surface:#fff;--ink:#182a38;--muted:#465d6c;--line:#cbd6de;--link:#005f64;--accent:<?= $accent ?>;font:100%/1.65 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
        *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);overflow-wrap:anywhere}a{color:var(--link);text-underline-offset:.2em}a:hover{text-decoration-thickness:2px}a:focus-visible,input:focus-visible,button:focus-visible{outline:3px solid var(--link);outline-offset:4px;border-radius:3px}.skip{position:absolute;left:1rem;top:-5rem;background:var(--surface);padding:.6rem 1rem}.skip:focus{top:1rem;z-index:2}.shell{max-width:70rem;margin:auto;padding:0 1.25rem}.masthead{padding:1.6rem 0;border-bottom:1px solid var(--line);background:var(--surface)}.site-name{display:inline-flex;align-items:center;min-height:44px;font-weight:750;font-size:1.15rem;text-decoration:none}.site-name::before{content:"";width:.45rem;height:1.8rem;border-radius:4px;background:var(--accent);margin-right:.8rem}.masthead p{margin:.15rem 0 0;color:var(--muted);font-size:.9rem}main{padding:2rem 0 3.5rem}h1,h2,h3{line-height:1.25;letter-spacing:-.025em}h1{font-size:clamp(1.8rem,5vw,2.6rem);margin:.4rem 0 1.2rem}h2{font-size:1.35rem;margin:0 0 1rem}h3{font-size:1.1rem;margin:0}p{margin:0 0 1rem}.muted{color:var(--muted)}nav{display:flex;gap:.5rem 1.25rem;flex-wrap:wrap;margin-bottom:1rem}nav a{display:inline-flex;align-items:center;min-height:44px}.grid{display:grid;gap:1.25rem;grid-template-columns:minmax(0,1fr)}.panel{background:var(--surface);border:1px solid var(--line);border-radius:1rem;padding:1.4rem;min-width:0}.categories,.threads{list-style:none;padding:0;margin:0;display:grid;gap:1rem}.category-link,.thread-link{display:inline-flex;align-items:center;min-height:44px;font-weight:650}.thread-meta{font-size:.9rem;margin:.2rem 0 0;color:var(--muted)}.message{white-space:pre-wrap;font-size:1.05rem;line-height:1.8;max-width:72ch}.preview{border-bottom:1px solid var(--line);background:var(--surface);padding:.8rem 0}.preview .shell{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem 1rem}.preview a{display:inline-flex;align-items:center;min-height:44px}footer{border-top:1px solid var(--line);padding:1.25rem 0;font-size:.85rem;color:var(--muted)}
        @media(min-width:52rem){.grid{grid-template-columns:minmax(14rem,1fr) minmax(0,2fr)}main{padding-top:2.5rem}.panel{padding:1.7rem}}
        .reading-intro{margin:0 0 1.25rem;padding:clamp(1rem,3.5vw,1.75rem);border:1px solid var(--line);border-inline-start:.25rem solid var(--accent);border-radius:1rem;background:var(--surface);min-width:0}
        .reading-intro h1{margin:.25rem 0 .6rem}.reading-intro p:last-child{margin-bottom:0}.reading-kicker{margin:0;color:var(--link);font-size:.8rem;font-weight:720;letter-spacing:.07em;text-transform:uppercase}
        .reading-count{color:var(--muted);font-size:.88rem;font-weight:550}.reading-list>li+li{border-top:1px solid var(--line);padding-top:.65rem}
        @media(forced-colors:active){.reading-intro{border-color:CanvasText}}
        .reading-search{display:flex;align-items:flex-end;flex-wrap:wrap;gap:.65rem 1rem;margin:0 0 1.25rem;padding:1rem 1.25rem;background:var(--surface);border:1px solid var(--line);border-radius:.85rem}.reading-search label{display:block;font-weight:650}.reading-search div{flex:1 1 15rem;min-width:0}.reading-search input,.reading-search button{min-height:44px;border:1px solid var(--line);background:var(--surface);color:var(--ink);font:inherit;padding:.5rem .75rem;border-radius:.35rem}.reading-search input{width:100%}.reading-search button{border-color:var(--link);color:var(--link);font-weight:650}.reading-search a{display:inline-flex;align-items:center;min-height:44px}.reading-error{border-inline-start:.25rem solid var(--link);padding:.55rem .85rem;background:var(--surface)}
        .reading-pagination{align-items:center;margin:1.1rem 0 0}.reading-pagination span{color:var(--muted)}
        .thread-topline{margin:0 0 .7rem}.panel .reading-count{margin:0 0 .7rem}.threads h2{margin:0}
        @media(prefers-color-scheme:dark){:root{--paper:#10222c;--surface:#182f3b;--ink:#f1f6fa;--muted:#c1d0da;--line:#506a79;--link:#9ce8db}}
        @media(prefers-reduced-motion:no-preference){html{scroll-behavior:smooth}}
        <?php if ($typeStyles !== ''): ?>
        <?= $typeStyles ?>
        body[data-builder-typography] .site-name{font-family:inherit}
        <?php endif; ?>
    </style>
</head>
<body<?= $fontPair !== "original" ? ' data-builder-typography="forum"' : "" ?>>
<a class="skip" href="#reading">Skip to discussions</a>
<?php if ($preview !== null): ?><aside class="preview" aria-label="Private publication preview"><div class="shell"><strong>Private preview · not a published update</strong><a href="<?= $escape($preview['backUrl']) ?>">Back to publication review</a></div></aside><?php endif; ?>
<header class="masthead"><div class="shell"><a class="site-name" href="<?= $url('index', null, false) ?>"><?= $escape($site['name']) ?></a><p>Published discussions · Read only</p></div></header>
<div class="shell">
<main id="reading" tabindex="-1">
    <?php if ($kind !== 'index'): ?>
        <nav aria-label="Discussion navigation">
            <?php if ($preview === null && $thread !== null && $pageNumber > 1 && in_array($returnList, ['index','category'], true)): ?>
                <a href="<?= $returnList === 'category' ? $url('category', $categoryId, true, $pageNumber) : $url('index', null, true, $pageNumber) ?>#discussion-results">Back to discussions, page <?= $pageNumber ?></a>
            <?php endif; ?>
            <a href="<?= $url('index') ?>">All discussions</a>
            <?php if ($thread !== null && $category !== null): ?><a href="<?= $url('category', $categoryId) ?>"><?= $escape($category['name']) ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <header class="reading-intro">
        <p class="reading-kicker"><?= $thread !== null ? 'Discussion' : ($category !== null ? 'Category' : 'Read-only community') ?></p>
        <h1><?= $escape($title) ?></h1>
        <?php if ($kind === 'index'): ?><p class="muted">Browse the discussions shared by <?= $escape($site['name']) ?>.</p><?php endif; ?>
        <?php if ($category !== null && $thread === null && $category['description'] !== ''): ?><p class="message muted"><?= $escape($category['description']) ?></p><?php endif; ?>
    </header>
    <?php if ($searchError !== null): ?><p class="reading-error" role="alert"><?= $escape($searchError) ?></p><?php endif; ?>
    <?php if ($searchable): ?>
        <form class="reading-search" role="search" aria-label="Published discussions" method="get" action="<?= $url($kind, $id, false) ?>#discussion-results">
            <div><label for="discussion-search">Search published discussions</label>
            <input type="search" name="q" id="discussion-search" value="<?= $escape($query) ?>" maxlength="120" placeholder="Find words in titles or opening messages"></div>
            <button type="submit">Search</button>
            <?php if ($query !== ''): ?><a href="<?= $url($kind, $id, false) ?>#discussion-results">Clear search</a><?php endif; ?>
        </form>
    <?php endif; ?>
    <?php if ($thread !== null): ?>
        <article class="panel" aria-label="Published opening message"><p class="reading-kicker thread-topline">Opening message</p><div class="message"><?= $escape($thread['body']) ?></div></article>
    <?php elseif ($category !== null): ?>
        <section class="panel" aria-label="Published discussions" id="discussion-results" tabindex="-1">
        <?php if ($searchable): ?><p class="reading-count"><?= $escape($resultLabel) ?></p><?php endif; ?>
        <?php if ($visibleThreads === []): ?><p>No published discussions match this search in this category.</p><?php endif; ?>
        <ul class="threads reading-list">
        <?php foreach ($visibleThreads as $entry): ?>
            <li><h2><a class="thread-link" href="<?= $url('thread', self::readingId($entry), true, $pageNumber) ?>"><?= $escape($entry['title']) ?></a></h2></li>
        <?php endforeach; ?>
        </ul><?php $pageLinks(); ?></section>
    <?php else: ?>
        <div class="grid">
            <section class="panel" aria-labelledby="categories-heading"><h2 id="categories-heading">Categories</h2><ul class="categories reading-list">
            <?php foreach ($categories as $entry): ?>
                <li><a class="category-link" href="<?= $url('category', $entry['id']) ?>"><?= $escape($entry['name']) ?></a></li>
            <?php endforeach; ?>
            </ul></section>
            <section class="panel" aria-labelledby="discussions-heading" id="discussion-results" tabindex="-1">
            <h2 id="discussions-heading">Discussions</h2><p class="reading-count"><?= $escape($resultLabel) ?></p>
            <?php if ($visibleThreads === []): ?><p>No published discussions match this search.</p><?php endif; ?>
            <ul class="threads reading-list">
            <?php foreach ($visibleThreads as $entry): ?>
                <li><h3><a class="thread-link" href="<?= $url('thread', self::readingId($entry), true, $pageNumber) ?>"><?= $escape($entry['title']) ?></a></h3>
                <?php foreach ($categories as $threadCategory): if ($threadCategory['id'] === $entry['categoryId']): ?><p class="thread-meta"><?= $escape($threadCategory['name']) ?></p><?php break; endif; endforeach; ?>
                </li>
            <?php endforeach; ?>
            </ul><?php $pageLinks(); ?></section>
        </div>
    <?php endif; ?>
</main>
</div>
<footer><div class="shell"><?= $escape($site['name']) ?> · Discussion reading</div></footer>
</body>
</html>
            <?php
            return (string) ob_get_contents();
        } finally { ob_end_clean(); }
    }
}
