<?php

declare(strict_types=1);

use App\View\BuilderImportReview;

$showDraftLinks = !empty($builder_content_export_allowed);
?>
<section class="builder-import-history" aria-labelledby="builder-import-history">
    <div class="import-history-bar">
        <h3 class="h5 mb-0" id="builder-import-history" tabindex="-1"<?= !empty($showImportHistory) ? ' autofocus' : '' ?>>Import history</h3>
        <?php if ($recentImports): ?>
            <form action="/services/<?= (int) $service['id'] ?>/builder" method="get">
                <input type="hidden" name="imports" value="history">
                <button type="submit" class="btn btn-outline-secondary btn-sm">Refresh status</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if (!$recentImports): ?>
        <div class="import-blank">
            <strong>No imports uploaded yet.</strong>
            <p class="mb-0">After you queue a file, follow its progress here. Review the drafts before publishing.</p>
        </div>
    <?php else: ?>
        <p class="small mb-0">Latest uploads first. Imports save drafts. Publishing is separate.</p>
        <ol class="list-unstyled mb-0">
            <?php foreach ($recentImports as $job): ?>
                <?php
                $state = (string) $job['status'];
                $summary = match ($state) {
                    'queued' => 'Waiting to start',
                    'processing' => 'Processing',
                    'completed' => 'Imported',
                    'partial' => 'Review drafts',
                    'failed' => 'Attempt failed',
                    'cancelled' => 'Cancelled',
                    default => 'Status unavailable',
                };
                ?>
                <li class="import-receipt">
                    <div class="import-history-bar">
                        <strong><?= e($job['original_filename']) ?></strong>
                        <span class="<?= e(status_class($state)) ?>"><?= e($summary) ?></span>
                    </div>
                    <?php if (!empty($job['created_at'])): ?>
                        <small class="text-body-secondary">Uploaded <?= e((string) $job['created_at']) ?></small>
                    <?php endif; ?>
                    <?php if ($state === 'queued'): ?>
                        <p>Check the filename. Only the owner can cancel before processing starts.</p>
                        <?php if (!empty($builder_content_export_allowed)): ?>
                            <form method="post" action="/services/<?= (int) $service['id'] ?>/builder/imports/<?= (int) $job['id'] ?>/cancel">
                                <?= csrf_input() ?>
                                <button type="submit" class="btn btn-outline-secondary btn-sm" aria-label="Cancel queued import: <?= e((string) $job['original_filename']) ?>">Cancel queued import</button>
                            </form>
                        <?php endif; ?>
                    <?php elseif ($state === 'processing'): ?>
                        <p>Check back here before editing. Saving changes can stop the import.</p>
                    <?php elseif ($state === 'cancelled'): ?>
                        <p>This upload was cancelled before processing. The record stays here for reference.</p>
                    <?php elseif (in_array($state, ['completed', 'partial'], true)): ?>
                        <p>Pages imported: <?= (int) $job['imported_pages'] ?></p>
                        <?php if (!empty($job['report']['unsupported_or_missing'])): ?>
                            <p>Unsupported: <?= e(implode('; ', $job['report']['unsupported_or_missing'])) ?></p>
                        <?php endif; ?>
                        <?php
                        $reviewDrafts = $showDraftLinks ? BuilderImportReview::pages($website, $job) : [];
                        $showDraftLinks = false;
                        ?>
                        <?php if ($reviewDrafts): ?>
                            <p>Check text, links and images in the editor before publishing.</p>
                            <ul class="list-unstyled import-drafts">
                                <?php foreach ($reviewDrafts as $draft): ?>
                                    <li>
                                        <a href="/services/<?= (int) $service['id'] ?>/builder/pages/<?= $draft['id'] ?>">
                                            <span><?= e($draft['title']) ?><small class="d-block text-body-secondary"><?= e($draft['slug']) ?></small></span>
                                            <span>Edit<span class="visually-hidden"> imported draft</span></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <a href="#builder-pages">Review current pages</a>
                    <?php endif; ?>
                    <?php if (!empty($job['last_error'])): ?>
                        <p class="text-danger"><?= e($job['last_error']) ?></p>
                    <?php endif; ?>
                    <?php if ($state === 'failed'): ?>
                        <a href="#builder-import">Review import options</a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</section>
