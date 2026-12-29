<?php
declare(strict_types=1);

// These are the same site-scoped summaries and resolved covers used on
// the private index. Never substitute sample content on a populated site.
$useExample = $recentArticles === [];
$stories = $useExample ? [
    [
        'title' => 'Blue on clay',
        'summary' => 'A wide brush, a steady turn of the wheel and three strokes of cobalt slip.',
        'author_name' => 'Studio team', 'category' => 'Process',
        'photo' => ['path' => '/assets/builder-demos/cover-stoneware-hero.webp', 'alt' => 'A pitcher and bowl painted with blue stripes.'],
    ],
    [
        'title' => 'A handle that fits', 'summary' => 'Testing the shape of a cup over morning coffee.',
        'author_name' => 'Studio team', 'category' => 'Design',
    ],
    [
        'title' => 'Opening the kiln', 'summary' => 'How a glaze changes in the final firing.',
        'author_name' => 'Studio team', 'category' => 'Process',
    ],
] : $recentArticles;
?>
<section class="blog-example" aria-labelledby="blog-layout-example">
    <div class="blog-example-top">
        <h2 class="h5" id="blog-layout-example" tabindex="-1">Layout preview</h2>
        <div class="blog-example-style" role="status" aria-atomic="true">
            <?php foreach (\App\Services\BlogLayoutSnapshot::LABELS as $variant => $name): ?>
                <span data-style="<?= e($variant) ?>"><?= e($name) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="blog-example-hint"><?= $useExample
        ? 'Sample stories only. These won’t be added to your site.'
        : (isset($layoutStory)
            ? 'Your selected draft and up to two older stories. Long summaries are shortened.'
            : 'Private preview of up to three recent drafts. Long summaries are shortened.') ?></p>
    <div class="blog-example-switches">
        <fieldset>
            <legend class="visually-hidden">Preview content</legend>
            <label><input type="radio" name="blog-surface" value="list"<?= !isset($layoutStory) ? ' checked' : '' ?>>Article list</label>
            <label><input type="radio" name="blog-surface" value="story"<?= isset($layoutStory) ? ' checked' : '' ?>>Story opening</label>
        </fieldset>
        <label class="blog-example-phone"><input type="checkbox">Phone width</label>
    </div>
    <?php if (count($stories) > 1): ?>
        <fieldset class="blog-example-picker">
            <legend>Story to preview</legend>
            <?php foreach ($stories as $position => $story): ?>
                <label>
                    <input type="radio" name="preview-story" value="<?= (int) $position ?>"<?= $position === 0 ? ' checked' : '' ?>>
                    <bdi><?= e((string) $story['title']) ?></bdi>
                </label>
            <?php endforeach; ?>
        </fieldset>
    <?php endif; ?>
    <div class="blog-example-frame" style="--story-accent:<?= e($blogAccent) ?>">
        <div class="blog-example-paper">
            <div class="blog-example-name"><bdi><?= e((string) $website['name']) ?></bdi></div>
            <div class="blog-example-list">
                <?php foreach ($stories as $story): ?>
                    <article class="blog-example-item<?= isset($story['photo']) ? ' with-cover' : '' ?>">
                        <div class="blog-example-copy">
                            <h3 dir="auto"><?= e((string) $story['title']) ?></h3>
                            <?php if ($story['author_name'] !== '' || $story['category'] !== ''): ?>
                                <div class="blog-example-meta">
                                    <?php if ($story['author_name'] !== ''): ?><span>By <bdi><?= e($story['author_name']) ?></bdi></span><?php endif; ?>
                                    <?php if ($story['category'] !== ''): ?><span>Topic <bdi><?= e($story['category']) ?></bdi></span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (isset($story['photo'])): ?>
                            <img src="<?= e($story['photo']['path']) ?>" alt="<?= e($story['photo']['alt']) ?>"
                                width="640" height="480" loading="lazy" decoding="async">
                        <?php endif; ?>
                        <?php if ($story['summary'] !== ''): ?>
                            <p dir="auto"><?= e(mb_strimwidth((string) $story['summary'], 0, 144, '…', 'UTF-8')) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <a class="site-link blog-layout-jump" href="#blog-choices">Back to layout choices</a>
</section>
