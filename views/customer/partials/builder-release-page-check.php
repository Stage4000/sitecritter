<?php
$choiceReport = self::report($context['page_choice_report'] ?? null);
$choiceError = self::text($context['page_choice_error'] ?? null);
if ($choiceReport !== null || $choiceError !== null):
    ?>
    <section id="release-page-review" tabindex="-1" class="choice-report" aria-labelledby="choice-review-title">
        <strong>Link check · No changes saved or published</strong>
        <?php if ($choiceError !== null): ?>
            <h4 id="choice-review-title">Check your page choices</h4>
            <p><?= self::escape($choiceError) ?></p>
        <?php else:
            $choiceCount = count($savedPages) - count(array_intersect(array_column($savedPages, 'id'), $omitted));
            $choiceTargets = \App\View\BuilderReleaseChoices::omittedPaths($savedPages, $omitted);
            $choiceHome = false;
            $choiceSkipped = [];
            foreach ($savedPages as $choicePage) {
                $id = $choicePage['id'];
                if (in_array($id, $omitted, true)) {
                    continue;
                }
                $outline = $choiceOutlines[$id] ?? null;
                if (!$outline?->readable || $outline->members) {
                    $choiceSkipped[$id] = $choicePage['title'];
                }
                if ($choicePage['slug'] === '/') {
                    $choiceHome = true;
                }
            }
            // Rendering a fallback document does not verify an unreadable draft.
            $choiceScanned = min($choiceReport['scanned_pages'] ?? 0, $choiceCount - count($choiceSkipped));
            $choiceBlocking = count(array_filter($choiceReport['issues'], static fn (array $item): bool => !$item['optional']));
            $choiceIncomplete = !$choiceReport['complete'] || $choiceReport['hasErrors'] || $choiceScanned !== $choiceCount;
            ?>
            <h4 id="choice-review-title"><?php if (!$choiceHome): ?>A homepage is required<?php elseif ($choiceBlocking): ?>
                <?= $choiceBlocking ?> <?= $choiceBlocking === 1 ? 'link needs' : 'links need' ?> attention
            <?php elseif ($choiceIncomplete): ?>Some pages could not be checked<?php else: ?>No broken internal links found<?php endif; ?></h4>
            <p>
                <?= $choiceScanned ?> of <?= $choiceCount ?> remaining <?= $choiceCount === 1 ? 'page' : 'pages' ?> scanned in full.
                <?php if (!$choiceHome): ?>Keep the homepage at <code>/</code> in the release.<?php endif; ?>
                <?php if ($choiceIncomplete): ?>Review protected or unreadable pages before publishing.<?php endif; ?>
                External destinations are not contacted.
            </p>
            <?php if ($choiceSkipped !== []): ?>
                <ul class="choice-issues" role="list">
                    <?php foreach ($choiceSkipped as $skippedId => $skippedTitle): ?>
                        <li><a href="#release-choice-page-<?= self::escape((string) $skippedId) ?>">Review <?= self::escape($skippedTitle) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($choiceReport['issues'] !== []): ?>
                <ul class="choice-issues" role="list">
                    <?php foreach ($choiceReport['issues'] as $choiceIssue):
                        $choicePath = \App\Services\BuilderLinkReview::pagePath($choiceIssue['destination']);
                        $targetId = $choicePath === null ? null : ($choiceTargets[$choicePath] ?? null);
                        $sourceId = $choiceIssue['page_id'];
                        $sourceRevision = $linkRevisions[$sourceId] ?? 0;
                        $sourceFragment = $sourceRevision > 0 && $choiceIssue['block'] !== null
                            ? '#design-' . $choiceIssue['block'] . '-link-' . $sourceRevision : '';
                        ?>
                        <li>
                            <div>
                                <strong><?= self::escape($choiceIssue['page_title']) ?></strong>
                                <span> · <?= self::escape($choiceIssue['label']) ?></span>
                                <code><?= self::escape($choiceIssue['destination']) ?></code>
                                <span><?= self::escape($choiceIssue['reason']) ?> <?= self::escape($choiceIssue['repair']) ?></span>
                            </div>
                            <?php if (!$choiceIssue['optional'] && $targetId !== null): ?>
                                <a href="#release-choice-page-<?= self::escape((string) $targetId) ?>">Review left-out page<span class="visually-hidden"> <?= self::escape($choiceIssue['destination']) ?></span></a>
                            <?php endif; ?>
                            <?php if (!$choiceIssue['optional'] && $sourceRevision > 0): ?>
                                <a href="/services/<?= self::escape((string) $serviceId) ?>/builder/pages/<?= self::escape((string) $sourceId . $sourceFragment) ?>" target="_blank" rel="noopener noreferrer">
                                    Edit <?= self::escape($choiceIssue['page_title']) ?><span class="visually-hidden"> in a new tab</span>
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p>This checks links on saved pages only. Save the draft, then review the whole release separately.</p>
        <?php endif; ?>
    </section>
    <p data-choice-outdated aria-live="polite" hidden>These choices have changed. Check them again for current link results.</p>
<?php endif; ?>
