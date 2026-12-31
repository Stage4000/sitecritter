<?php
declare(strict_types=1);

use App\Services\WebsiteImageStorageAllowance;
use App\Services\WebsiteMedia;

if (!$imageStorage instanceof WebsiteImageStorageAllowance): ?>
    <p id="image-storage" class="media-space-note">Image storage unavailable. You can still use saved photos. We’ll check space again on upload.</p>
<?php else:
    // Mark rounded quantities as estimates. The disclosure gives exact byte counts.
    $formatSpace = static function (int $amount): string {
        if ($amount < 1024) { return $amount === 1 ? '1 byte' : $amount . ' bytes'; }
        [$unit, $suffix] = match (true) {
            $amount >= 1073741824 => [1073741824, 'GiB'],
            $amount >= 1048576 => [1048576, 'MiB'],
            default => [1024, 'KiB'],
        };
        if ($amount % $unit === 0) { return number_format(intdiv($amount, $unit)) . ' ' . $suffix; }
        $rounded = rtrim(rtrim(number_format($amount / $unit, 2), '0'), '.');
        return '≈' . $rounded . ' ' . $suffix;
    };
    $room = $imageStorage->remaining();
    $low = $room < WebsiteMedia::MAX_BYTES;
    $free = $room === 0 ? 'No space for new images' : $formatSpace($room) . ' left';
?>
    <details class="media-space<?= $low ? ' media-space-low' : '' ?>" id="image-storage"
        data-space-left="<?= $room ?>">
        <summary>
            <span class="media-space-title">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="16" rx="3"/>
                    <circle cx="9" cy="10" r="2"/>
                    <path d="m4 18 5-4 3 2 4-5 5 6"/>
                </svg>
                Image storage
            </span>
            <?php if ($imageStorage->capacity > 0): ?>
                <meter aria-hidden="true" max="<?= $imageStorage->capacity ?>" value="<?= $imageStorage->capacity - $room ?>"></meter>
            <?php endif; ?>
            <span class="media-space-value"><?= e($free) ?><span data-space-earlier hidden> at page load</span></span>
            <svg aria-hidden="true" width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="m2 5 6 6 6-6"/></svg>
        </summary>
        <div class="media-space-body">
            <p>This website’s library and private Builder images share one allowance. These figures include images outside this search. Publishing has a separate size limit.</p>
            <dl>
                <?php foreach (['Media library' => $imageStorage->library, 'Private Builder images' => $imageStorage->projects,
                    'Plan allowance' => $imageStorage->capacity, 'Space left' => $room] as $spaceLabel => $spaceBytes): ?>
                    <div><dt><?= e($spaceLabel) ?></dt><dd><?= e($formatSpace($spaceBytes)) ?><?php if ($spaceBytes >= 1024): ?>
                        <small><?= number_format($spaceBytes) ?> bytes</small><?php endif; ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <p>Using a library photo again takes no extra space. If you upload the same file again, keep its name and description unchanged to allow reuse.</p>
            <a href="<?= e($mediaBase) ?>#image-storage" target="_blank" rel="noopener noreferrer">Check latest space (new tab)</a>
        </div>
    </details>
    <?php if ($low): ?>
        <p class="media-space-note"><?= $room === 0 ? 'Reuse a saved photo or review your plan before adding more.' : 'Space is low. Reuse library photos or choose smaller files.' ?></p>
    <?php endif; ?>
<?php endif; ?>
