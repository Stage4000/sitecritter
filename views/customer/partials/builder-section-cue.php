<?php
// Schematic type marks. Only the full preview displays authored layout and media.
[$typeName, $unit] = match ($sectionType) {
    'hero' => ['Hero', ''],
    'content' => ['Content', ''],
    'cta' => ['Call to action', ''],
    'form' => ['Contact form', ''],
    'faq' => ['FAQ', 'question'],
    'gallery' => ['Gallery', 'image'],
    'pricing' => ['Pricing', 'plan'],
    'process' => ['Process', 'step'],
    'features' => ['Features', 'feature'],
    'facts' => ['Facts', 'fact'],
    'testimonials' => ['Testimonials', 'quote'],
    'cards' => ['Cards', 'card'],
    default => ['Section', ''],
};
$itemCount = (int) ($cue['items'] ?? 0);
?>
<div class="section-cue">
    <svg class="section-mark" viewBox="0 0 96 60" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="3" aria-hidden="true" focusable="false">
        <rect x="1" y="1" width="94" height="58" rx="8" stroke-width="1.5"/>
        <?php switch ($sectionType):
            case 'cards': ?>
                <path d="M10 11h30M10 39h20m8 0h20m8 0h20M10 46h12m16 0h12m16 0h12"/>
                <path class="section-spot" d="M9 19h22v14H9zm28 0h22v14H37zm28 0h22v14H65z"/>
            <?php break; case 'process': ?>
                <path d="M10 12h33m-33 33h16m14 0h16m14 0h16M18 29h60"/>
                <g class="section-spot"><circle cx="18" cy="29" r="7"/><circle cx="48" cy="29" r="7"/><circle cx="78" cy="29" r="7"/></g>
            <?php break; case 'form': ?>
                <path d="M10 14h23M10 23h30M10 30h21M51 14h34M51 24h34M51 34h34"/>
                <rect class="section-spot" x="50" y="40" width="23" height="8" rx="3"/>
            <?php break; case 'faq': ?>
                <path d="M12 14h44M12 30h56M12 46h34"/>
                <path stroke="var(--section-link)" d="M76 14h8m-4-4v8M76 30h8m-4-4v8M76 46h8m-4-4v8"/>
            <?php break; case 'gallery': ?>
                <path class="section-spot" d="M10 10h41v40H10zm47 0h29v17H57zm0 23h29v17H57z"/>
                <path stroke="white" d="m15 42 12-15 6 7 5-5 8 13"/>
            <?php break; case 'pricing': ?>
                <path d="M10 15h20v34H10zm56 0h20v34H66zM16 24h8M72 24h8"/>
                <rect class="section-spot" x="35" y="9" width="26" height="41" rx="3"/>
                <path stroke="white" d="M44 20h8m-10 9h12m-12 8h12"/>
            <?php break; case 'features': case 'facts': ?>
                <path d="M26 14h17M26 30h12M26 46h16M68 14h17M68 30h12M68 46h16"/>
                <path class="section-spot" d="M10 10h8v8h-8zm0 16h8v8h-8zm0 16h8v8h-8zM52 10h8v8h-8zm0 16h8v8h-8zm0 16h8v8h-8z"/>
            <?php break; case 'testimonials': ?>
                <path class="section-spot" d="M13 26V16l5-6h5l-4 8h4v8zm15 0V16l5-6h5l-4 8h4v8z"/>
                <path d="M46 13h37m-37 10h28M13 36h70m-70 9h40"/>
            <?php break; case 'cta': ?>
                <path d="M22 15h52M30 25h36"/>
                <rect class="section-spot" x="28" y="35" width="40" height="11" rx="5"/>
            <?php break; default: ?>
                <path d="M10 15h34M10 23h26M10 32h34"/>
                <rect class="section-spot" x="53" y="10" width="33" height="40" rx="3"/>
                <path stroke="white" d="m58 41 8-13 5 6 4-4 6 11"/>
                <?php if ($sectionType === 'hero'): ?><rect class="section-spot" x="9" y="39" width="23" height="8" rx="4"/><?php endif; ?>
        <?php endswitch; ?>
    </svg>
    <span>
        <strong><?= e($typeName) ?></strong>
        <?php if ($unit !== '' && $itemCount > 0): ?><span><?= $itemCount ?> <?= e($unit . ($itemCount === 1 ? '' : 's')) ?></span><?php endif; ?>
    </span>
</div>
