<?php
$designPagePath = $searchBase . '/pages/' . (int) $recentDraft['id'] . '#design-site-';
?>
<section id="builder-site-design" aria-label="Edit the whole website" hidden>
    <p>Preview with <strong><bdi><?= e($recentDraft['title']) ?></bdi></strong>. Changes to these designs apply across pages.</p>
    <div>
        <a href="<?= e($designPagePath) ?>header">
            <svg aria-hidden="true" viewBox="0 0 60 46">
                <rect x="3" y="4" width="54" height="38" rx="5"/>
                <path d="M3 18h54M9 11h8m15 0h3m5 0h3m5 0h3"/>
                <path class="builder-design-faint" d="M10 26h23m-23 7h15"/>
            </svg>
            Header &amp; menu
        </a>
        <a href="<?= e($designPagePath) ?>styles">
            <svg aria-hidden="true" viewBox="0 0 60 46">
                <path d="M5 35 16 9h2l11 26M9 27h16"/>
                <circle cx="44" cy="15" r="10"/><circle cx="44" cy="30" r="10" class="builder-design-faint"/>
            </svg>
            Colors &amp; type
        </a>
        <a href="<?= e($designPagePath) ?>footer">
            <svg aria-hidden="true" viewBox="0 0 60 46">
                <rect x="3" y="4" width="54" height="38" rx="5"/>
                <path d="M3 25h54M10 33h9m11 0h3m5 0h3m5 0h3"/>
                <path class="builder-design-faint" d="M10 11h18m-18 7h28"/>
            </svg>
            Site footer
        </a>
        <a href="<?= e($designPagePath) ?>icon">
            <svg aria-hidden="true" viewBox="0 0 60 46">
                <path d="M3 33V11q0-5 5-5h24q5 0 5 5v14h20M4 25h33M22 16h8"/>
                <path class="builder-design-faint" d="M8 34h39"/>
                <rect x="9" y="12" width="8" height="8" rx="2" fill="currentColor"/>
            </svg>
            Site icon
        </a>
    </div>
</section>
