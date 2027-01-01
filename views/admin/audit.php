<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/audit' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$entries, $auditFilters, $auditErrors, $entityTypes] = $scope('entries', 'auditFilters', 'auditErrors', 'entityTypes');
    [$auditNewer, $auditOlder, $auditPaged, $auditUnavailable] = $scope('auditNewer', 'auditOlder', 'auditPaged', 'auditUnavailable');
}
$auditFilters ??= [];
$auditErrors ??= [];
$entityTypes ??= [];
$auditPaged ??= false;
$entryCount = count($entries);
$actionParts = static function (string $action): array {
    $parts = explode('.', $action, 2);
    $area = count($parts) === 2 ? $parts[0] : 'Platform';
    $event = count($parts) === 2 ? $parts[1] : $parts[0];
    $area = match (strtolower($area)) {
        'dns' => 'DNS', 'ssl' => 'SSL', 'tls' => 'TLS', 'api' => 'API', 'acme' => 'ACME',
        default => ucfirst(str_replace('_', ' ', $area)),
    };
    return [$area, ucfirst(str_replace(['_', '.'], ' ', $event))];
};
$auditUrl = static fn(array $params): string => '/admin/audit' . ($params === [] ? '' : '?' . http_build_query($params)) . '#audit-results';
$auditPages = [];
if (isset($auditNewer)) {
    $auditPages['Newer'] = $auditUrl($auditFilters + ['after' => $auditNewer]);
}
if (isset($auditOlder)) {
    $auditPages['Older'] = $auditUrl($auditFilters + ['before' => $auditOlder]);
}
$auditPager = static function () use ($auditPages): void {
    if ($auditPages === []) {
        return;
    }
    ?>
    <nav class="site-audit-pages" aria-label="Event pages">
        <?php foreach ($auditPages as $label => $url): ?>
            <a class="btn btn-outline-secondary" href="<?= e($url) ?>">
                <?php if ($label === 'Newer'): ?><span aria-hidden="true">←</span><?php endif; ?>
                <?= e($label) ?><span class="visually-hidden"> events</span>
                <?php if ($label === 'Older'): ?><span aria-hidden="true">→</span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php
};
?>
<div class="container py-4 site-admin site-audit">
    <link rel="stylesheet" href="/assets/admin-audit.css?v=catalog-changes-2">
    <header class="site-audit-hero">
        <div class="site-audit-hero-copy">
            <p class="site-module-eyebrow">Platform activity</p>
            <h1>Audit log</h1>
            <p>Search by action or event number, then open an event to find related records.</p>
        </div>
        <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="144" height="144" alt="" class="site-audit-guide">
    </header>

    <?php if ($auditUnavailable ?? false): ?>
        <div class="alert alert-warning" role="alert">The audit log is unavailable. Try again later.</div>
    <?php else: ?>
    <section class="site-audit-feed card" aria-labelledby="site-audit-feed-title">
        <form class="site-audit-filters" id="audit-filters" role="search" aria-label="Audit log" action="/admin/audit#audit-filters" method="get" tabindex="-1">
            <div class="site-audit-search">
                <label for="audit-query">Action or event number</label>
                <input class="form-control" type="search" name="q" id="audit-query" maxlength="150"
                       value="<?= e($auditFilters['q'] ?? '') ?>" placeholder="DNS, saved or #42" autocomplete="off"
                       <?= isset($auditErrors['q']) ? 'aria-invalid="true" aria-describedby="audit-error-q"' : '' ?>>
            </div>
            <div class="site-audit-type">
                <label for="audit-entity">Entity type</label>
                <select class="form-select" name="entity" id="audit-entity"<?= isset($auditErrors['entity']) ? ' aria-invalid="true" aria-describedby="audit-error-entity"' : '' ?>>
                    <option value="">All types</option>
                    <?php foreach ($entityTypes as $type): ?>
                        <option value="<?= e($type) ?>"<?= ($auditFilters['entity'] ?? '') === $type ? ' selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $type))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php foreach (['entity_id' => 'Entity ID', 'actor' => 'Actor ID'] as $field => $label): ?>
                <div>
                    <label for="audit-<?= e($field) ?>"><?= e($label) ?></label>
                    <input class="form-control" type="text" name="<?= e($field) ?>" id="audit-<?= e($field) ?>"
                           inputmode="numeric" pattern="[1-9][0-9]{0,18}" maxlength="19" placeholder="Any" autocomplete="off"
                           value="<?= e($auditFilters[$field] ?? '') ?>"<?php if (isset($auditErrors[$field])): ?> aria-invalid="true" aria-describedby="audit-error-<?= e($field) ?>"<?php endif; ?>>
                </div>
            <?php endforeach; ?>
            <div class="site-audit-date-range" role="group" aria-labelledby="audit-date-heading">
                <p class="fw-semibold mb-1" id="audit-date-heading">Recorded date <span class="fw-normal text-muted">(optional)</span></p>
                <div class="site-audit-date-fields">
                    <?php foreach (['recorded_from'=>'From date','recorded_through'=>'Through date'] as $field=>$label): ?>
                        <div>
                            <label for="audit-<?= e($field) ?>"><?= e($label) ?></label>
                            <input class="form-control" id="audit-<?= e($field) ?>" name="<?= e($field) ?>" type="date"
                                   min="1000-01-01" max="9998-12-31" value="<?= e($auditFilters[$field] ?? '') ?>"
                                   aria-describedby="audit-date-help<?= isset($auditErrors[$field]) ? ' audit-error-' . e($field) : '' ?>"<?= isset($auditErrors[$field]) ? ' aria-invalid="true"' : '' ?>>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="small text-muted mt-2 mb-0" id="audit-date-help">Includes both selected saved calendar dates. No timezone conversion is applied.</p>
            </div>
            <button type="submit" class="btn btn-primary">Find events</button>
        </form>

        <div class="site-audit-feed-heading" id="audit-results" tabindex="-1">
            <div>
                <?php if (($auditFilters['q'] ?? '') === 'catalog.product' && $auditErrors === []): ?>
                    <h2 id="site-audit-feed-title">Catalog history</h2>
                    <p>Saved rates apply to new orders. Earlier events may have no price on record.</p>
                    <a href="/admin/products" class="site-audit-clear">Back to products</a>
                <?php else: ?>
                    <h2 id="site-audit-feed-title"><?= $auditErrors !== [] ? 'Check your filters' : ($auditFilters === [] ? 'All events' : 'Matching events') ?></h2>
                <?php endif; ?>
                <?php if ($entries !== []): ?>
                    <p role="status"><?= $entryCount ?> shown · Newest first</p>
                <?php endif; ?>
            </div>
            <?php if ($auditFilters !== [] || $auditErrors !== []): ?>
                <a class="site-audit-clear" href="/admin/audit#audit-filters">Clear filters</a>
            <?php endif; ?>
            <?php $auditPager(); ?>
        </div>
        <?php if ($auditErrors !== []): ?>
            <div class="site-audit-errors" role="alert">
                <?php foreach (array_unique($auditErrors) as $field => $message): ?>
                    <p id="audit-error-<?= e($field) ?>"><?= e($message) ?></p>
                <?php endforeach; ?>
            </div>
        <?php elseif ($entries === []): ?>
            <div class="site-audit-empty">
                <span class="site-audit-empty-mark" aria-hidden="true">◇</span>
                <?php if ($auditPaged): ?>
                    <h3>No events on this page</h3>
                    <a href="<?= e($auditUrl($auditFilters)) ?>">Show newest events</a>
                <?php elseif ($auditFilters !== []): ?>
                    <h3>No matching events</h3>
                    <p>Try a different action, widen the recorded date range or remove an ID to include more events.</p>
                <?php else: ?>
                    <h3>No events recorded yet</h3>
                    <p>Actions recorded by the platform will appear here. This does not confirm that every operation succeeded.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <ol class="site-audit-list" aria-label="Audit events">
                <?php foreach ($entries as $entry): ?>
                    <?php
                    [$area, $event] = $actionParts((string) $entry['action']);
                    $actorId = $entry['actor_user_id'] ?? null;
                    $actor = trim((string) ($entry['actor_name'] ?? ''));
                    $entityType = ucfirst(str_replace('_', ' ', (string) $entry['entity_type']));
                    $entityId = $entry['entity_id'] ?? null;
                    $context = (string) ($entry['context_json'] ?? '');
                    ?>
                    <li class="site-audit-event">
                        <span class="site-audit-event-marker" aria-hidden="true"></span>
                        <div class="site-audit-event-main">
                            <div class="site-audit-event-heading">
                                <p class="site-audit-area"><?= e($area) ?></p>
                                <span class="site-audit-event-id">Event #<?= e((string) $entry['id']) ?></span>
                                <h3><?= e($event) ?></h3>
                            </div>
                            <dl class="site-audit-facts">
                                <div>
                                    <dt>Actor<?= $actorId === null ? '' : ' #' . e((string) $actorId) ?></dt>
                                    <dd><bdi><?= e($actor !== '' ? $actor : ($actorId === null ? 'System or unlinked' : 'Name unavailable')) ?></bdi></dd>
                                </div>
                                <div><dt>Entity</dt><dd><?= e($entityType) ?><?= $entityId === null ? '' : ' #' . e((string) $entityId) ?></dd></div>
                                <div><dt>Recorded</dt><dd><?= e((string) $entry['created_at']) ?></dd></div>
                            </dl>
                            <?php if (isset($entry['catalogRate'])): ?>
                                <?php $rate = $entry['catalogRate']; ?>
                                <div class="site-audit-pricing">
                                    <dl class="site-audit-rate">
                                        <div>
                                            <dt>Plan #<?= (int) $rate['plan'] ?> · USD</dt>
                                            <dd><?= e($rate['unit']) ?></dd>
                                        </div>
                                        <?php if ($rate['previous'] !== null): ?>
                                            <div><dt>Previous rate</dt><dd><?= e($rate['previous']) ?></dd></div>
                                        <?php endif; ?>
                                        <div>
                                            <dt><?= $rate['initial'] ? 'Initial rate' : ($rate['previous'] === null ? 'Rate unchanged' : 'New rate') ?></dt>
                                            <dd><?= e($rate['current']) ?></dd>
                                        </div>
                                    </dl>
                                    <?php if ($rate['difference'] !== null || $rate['details'] !== []): ?>
                                        <div class="site-audit-changes">
                                            <?php if ($rate['difference'] !== null): ?>
                                                <span class="site-audit-difference"><?= e($rate['difference']) ?></span>
                                            <?php endif; ?>
                                            <?php if ($rate['details'] !== []): ?>
                                                <span>Edited · <?= e(implode(' · ', $rate['details'])) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($rate['registration']): ?>
                                        <p class="mb-0 small">Renewal price was not recorded in this event.</p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <details class="site-audit-details">
                                <summary>Event details<span class="visually-hidden"> for event #<?= e((string) $entry['id']) ?></span></summary>
                                <div class="site-audit-details-body">
                                    <dl>
                                        <div class="site-audit-code"><dt>Action code</dt><dd><code><?= e((string) $entry['action']) ?></code></dd></div>
                                        <?php foreach ($entry['contextFields'] ?? [] as $label => $value): ?>
                                            <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                                        <?php endforeach; ?>
                                        <?php if ($context !== '' && $context !== '{}' && $context !== '[]'): ?>
                                            <div><dt>Saved context</dt><dd><pre><?= e($context) ?></pre></dd></div>
                                        <?php endif; ?>
                                    </dl>
                                    <?php if ($entry['detailsWithheld'] ?? false): ?>
                                        <p class="site-audit-private">Other saved details are withheld for privacy.</p>
                                    <?php endif; ?>
                                    <?php if ($entityId !== null && in_array($entry['entity_type'], $entityTypes, true)): ?>
                                        <a href="<?= e($auditUrl(['entity' => $entry['entity_type'], 'entity_id' => $entityId])) ?>">All events for <?= e($entityType) ?> #<?= e((string) $entityId) ?></a>
                                    <?php endif; ?>
                                    <?php if ($actorId !== null): ?>
                                        <a href="<?= e($auditUrl(['actor' => $actorId])) ?>">All events by actor #<?= e((string) $actorId) ?></a>
                                    <?php endif; ?>
                                </div>
                            </details>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <div class="site-audit-footer">
                <a href="#audit-filters">Back to filters</a>
                <?php if ($auditPaged): ?><a href="<?= e($auditUrl($auditFilters)) ?>">Show newest events</a><?php endif; ?>
                <?php $auditPager(); ?>
            </div>
        <?php endif; ?>
    </section>
    <details class="site-audit-help">
        <summary>About the audit log</summary>
        <p>Search an action code, a phrase such as “page saved” or an exact event number such as #42. Filters apply together across the saved history.</p>
        <p>Actor names come from the current account. A missing actor ID can mean a system action or a removed account.</p>
        <p>Event details show selected record IDs, revisions, setting names and validated DNS zones. Saved notes, file paths and payment references are withheld from this view.</p>
    </details>
    <?php endif; ?>
</div>
