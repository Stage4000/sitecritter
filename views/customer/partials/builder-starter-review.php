<?php
/** @var \App\Services\BuilderStarterReview $selection */
$current = $chosen[$show];
$missing = $selection->missingCount();
$ids = array_keys($chosen);
$position = (int) array_search($show, $ids, true);
$number = 0;
?>
<form class="sr" method="post" action="<?= e($path) ?>" autocomplete="off" novalidate data-review>
    <?= csrf_input() ?>
    <!-- Implicit Enter in a text field refreshes the review, never Add. -->
    <button type="submit" name="action" value="revise" hidden>Review changes</button>
    <input type="hidden" name="design_version" value="<?= e($plan['designVersion']) ?>">
    <input type="hidden" name="version" value="<?= e($plan['version']) ?>">
    <?php if ($plan['hidden']): ?><input type="hidden" name="hide" value="1"><?php endif; ?>
    <?php foreach ($plan['options'] as $id => $option): ?>
        <input type="hidden" name="title_<?= $id ?>" value="<?= e($option['title']) ?>">
        <input type="hidden" name="slug_<?= $id ?>" value="<?= e($option['slug']) ?>">
        <?php foreach ($option['opening'] as $part => $copy): ?>
            <input type="hidden" name="<?= e($part . '_' . $id) ?>" value="<?= e($copy) ?>">
        <?php endforeach; ?>
        <?php if ($option['selected']): ?>
            <input type="hidden" name="take_<?= $id ?>" value="1">
        <?php else: ?>
            <input type="hidden" name="link_<?= $id ?>" value="<?= e($option['link']) ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($update !== ''): ?>
        <div class="sr-revised" role="status">
            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="10" cy="10" r="8.5"/><path d="m6 10 3 3 5-6"/></svg>
            <p><?= e($update) ?> No drafts have been saved yet.</p>
        </div>
    <?php endif; ?>

    <div class="sr-layout">
        <section class="sr-pages" aria-labelledby="sr-pages-heading">
            <div class="sr-heading">
                <h2 id="sr-pages-heading" tabindex="-1"><?= $count ?> new <?= $count === 1 ? 'page' : 'pages' ?></h2>
                <button type="submit" name="action" value="edit" class="si-link">Change selection</button>
                <a class="sr-jump" href="#sr-preview">Jump to preview</a>
            </div>
            <p class="si-note">These pages will be public after you publish. <?= $plan['hidden']
                ? 'They stay out of automatic navigation. Anyone with the link can still visit once published.'
                : 'Automatic navigation can include them.' ?></p>

            <?php if ($missing): ?>
                <div class="sr-warning">
                    <strong><?= $missing === 1 ? '1 button needs a destination' : $missing . ' buttons need a destination' ?></strong>
                    <p>No matching Builder page. Connect the buttons below or edit them in Builder before publishing.</p>
                </div>
            <?php endif; ?>

            <?php foreach ($selection->connections as $id => $connection): ?>
                <?php $option = $plan['options'][$id]; ?>
                <details class="sr-connect"<?= $connection['missing'] ? ' open' : '' ?>>
                    <summary>
                        <span><?= e($option['sample']) ?> <small><?= e($option['from']) ?></small></span>
                        <span><?= (int) $connection['count'] ?> <?= $connection['count'] === 1 ? 'button' : 'buttons' ?></span>
                    </summary>
                    <p>Include this design page or point its buttons to a saved page. Changes apply only to the new drafts.</p>
                    <button type="submit" class="sr-include" name="action" value="include:<?= $id ?>">
                        <span aria-hidden="true">+</span> Include <?= e($option['sample']) ?> in review
                    </button>
                    <?php if ($plan['addresses']): ?>
                        <label for="sr-target-<?= $id ?>">Saved page for <?= e($option['sample']) ?></label>
                        <div class="sr-destination">
                            <?php if (count($plan['addresses']) <= 50): ?>
                                <select name="revise_link_<?= $id ?>" id="sr-target-<?= $id ?>">
                                    <option value="">Keep <?= e($option['from']) ?></option>
                                    <?php foreach ($plan['addresses'] as $address): ?>
                                        <option value="<?= e($address) ?>"<?= $option['link'] === $address ? ' selected' : '' ?>><?= e($address) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="text" list="sr-addresses" name="revise_link_<?= $id ?>" value="<?= e($option['link']) ?>"
                                       maxlength="255" autocapitalize="none" spellcheck="false" id="sr-target-<?= $id ?>">
                            <?php endif; ?>
                            <button type="submit" name="action" value="update:<?= $id ?>" class="sr-connect-action">
                                Update links<span class="visually-hidden"> for <?= e($option['sample']) ?></span>
                            </button>
                        </div>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
            <?php if ($selection->connections && count($plan['addresses']) > 50): ?>
                <datalist id="sr-addresses">
                    <?php foreach ($plan['addresses'] as $address): ?><option value="<?= e($address) ?>"></option><?php endforeach; ?>
                </datalist>
            <?php endif; ?>

            <ol class="sr-list" role="list">
                <?php foreach ($chosen as $id => $option): ?>
                    <li class="sr-card">
                        <button type="submit" class="sr-open" name="action" value="preview:<?= $id ?>" formaction="<?= e($path) ?>#sr-preview"
                                data-page="<?= $id ?>" aria-controls="sr-preview" aria-pressed="<?= $show === $id ? 'true' : 'false' ?>">
                            <span class="sr-number" aria-hidden="true"><?= sprintf('%02d', ++$number) ?></span>
                            <span>
                                <strong data-title><?= e($option['title']) ?></strong>
                                <small><bdi data-path><?= e($option['slug']) ?></bdi> · <?= $option['blocks'] ?> editable <?= $option['blocks'] === 1 ? 'block' : 'blocks' ?></small>
                            </span>
                            <span class="sr-view">Preview</span>
                        </button>
                        <?php if ($option['links']): ?>
                            <ul class="sr-links" aria-label="Local buttons on <?= e($option['title']) ?>">
                                <?php foreach ($option['links'] as $link): ?>
                                    <?php $next = $selection->pages[$link['to']] ?? null; ?>
                                    <li>
                                        <span><?= e($link['label'] ?: 'Button') ?></span>
                                        <span aria-hidden="true">→</span>
                                        <div>
                                            <?php if ($next !== null && $next !== $id): ?>
                                                <button type="submit" name="action" value="preview:<?= $next ?>" class="sr-follow" formaction="<?= e($path) ?>#sr-preview"
                                                        aria-controls="sr-preview" aria-label="Preview <?= e($chosen[$next]['title']) ?> from <?= e($link['label'] ?: 'Button') ?>">
                                                    <bdi><?= e($link['href']) ?></bdi>
                                                </button>
                                            <?php else: ?>
                                                <strong><bdi><?= e($link['href']) ?></bdi></strong>
                                            <?php endif; ?>
                                            <?php if ($link['kind'] === 'check'): ?>
                                                <small class="si-error">Missing page</small>
                                            <?php elseif ($link['kind'] === 'saved'): ?>
                                                <small><?= $link['from'] !== $link['to'] ? 'Updated from ' . e($link['from']) . ' · ' : '' ?>Saved page · Check access before publishing</small>
                                            <?php elseif ($link['from'] !== $link['to']): ?>
                                                <small>Updated from <?= e($link['from']) ?></small>
                                            <?php else: ?>
                                                <small>New draft</small>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <details class="sr-details">
                            <summary><?= $option['opening'] ? 'Edit text and page details' : 'Edit title and address' ?><span class="visually-hidden"> for <?= e($option['title']) ?></span></summary>
                            <?php require __DIR__ . '/builder-starter-opening.php'; ?>
                            <label for="sr-title-<?= $id ?>">Page title</label>
                            <input type="text" name="revise_title_<?= $id ?>" id="sr-title-<?= $id ?>" maxlength="255" value="<?= e($option['title']) ?>">
                            <label for="sr-slug-<?= $id ?>">Page address</label>
                            <input type="text" name="revise_slug_<?= $id ?>" id="sr-slug-<?= $id ?>" maxlength="255" autocapitalize="none"
                                   spellcheck="false" value="<?= e($option['slug']) ?>">
                            <p class="si-note">Titles appear in navigation. Links from other new drafts follow this address.</p>
                            <button type="submit" class="sr-connect-action" name="action" value="update:<?= $id ?>">
                                Update review<span class="visually-hidden"> for <?= e($option['title']) ?></span>
                            </button>
                        </details>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

        <aside id="sr-preview" class="sr-preview" tabindex="-1" aria-label="Draft preview">
            <div class="sr-heading">
                <h2><span class="si-label">Draft preview</span><bdi data-now aria-live="polite" aria-atomic="true"><?= e($current['title']) ?></bdi></h2>
                <button type="button" data-expand hidden aria-haspopup="dialog">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m6 0h5v-5"/></svg>
                    Expand
                </button>
            </div>
            <?php if ($count > 1): ?>
                <div class="sr-pager" role="group" aria-label="Browse reviewed pages">
                    <?php foreach ([-1 => 'Previous', 1 => 'Next'] as $step => $label): ?>
                        <?php $to = $ids[($position + $step + $count) % $count]; ?>
                        <button type="submit" name="action" data-step="<?= $step ?>" aria-label="<?= $label ?> page" value="preview:<?= $to ?>"
                                formaction="<?= e($path) ?>#sr-preview" aria-controls="sr-preview">
                            <?= $label ?>
                        </button>
                        <?php if ($step === -1): ?>
                            <span><span data-index><?= $position + 1 ?></span> of <?= $count ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="sr-pending" hidden>
                <p role="status">Your edits aren’t in this preview yet.</p>
                <button type="submit" class="sr-connect-action" name="action" value="preview:<?= $show ?>"
                        formaction="<?= e($path) ?>#sr-preview" data-refresh>Preview changes</button>
            </div>
            <p role="status" class="sr-loading" hidden></p>
            <div class="sr-failure" hidden>
                <p role="alert"></p>
                <button type="button" data-retry>Try again</button>
            </div>
            <div class="sr-window">
                <iframe title="Proposed page" sandbox="" referrerpolicy="no-referrer" srcdoc="<?= e($document) ?>"></iframe>
            </div>
            <p class="si-note">Scroll to check the layout in your site design. Buttons and forms are inactive here.</p>
            <a class="sr-jump" href="#sr-pages-heading">Back to page list</a>
        </aside>
    </div>

    <div class="sr-finish">
        <p><strong>Before publishing</strong> Check prices, dates, contact details, buttons and form confirmations in the editor.</p>
        <button type="submit" name="action" value="add" class="btn btn-primary">
            <span data-add>Add <?= $count ?> <?= $count === 1 ? 'draft' : 'drafts' ?> and edit</span>
            <span data-update hidden>Review changes</span>
        </button>
    </div>
    <dialog class="sr-dialog" aria-labelledby="sr-full-heading">
        <div class="sr-heading">
            <h2 id="sr-full-heading"></h2>
            <div role="group" aria-label="Preview width">
                <button type="button" data-size="full" aria-pressed="true">Full width</button>
                <button type="button" data-size="phone" aria-pressed="false">Phone</button>
            </div>
            <button type="button" data-close autofocus>Close</button>
        </div>
        <div class="sr-stage"></div>
    </dialog>
</form>
