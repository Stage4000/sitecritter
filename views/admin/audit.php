<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/audit' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$action, $actionParts, $actor, $area, $context] = $scope('action', 'actionParts', 'actor', 'area', 'context');
    [$entityId, $entityType, $entries, $entry, $entryCount] = $scope('entityId', 'entityType', 'entries', 'entry', 'entryCount');
    [$event, $parts] = $scope('event', 'parts');
}
?><?php
$entryCount = count($entries);
$actionParts = static function (string $action): array {
    $parts = explode('.', $action, 2);
    $area = count($parts) === 2 ? $parts[0] : 'Platform';
    $event = count($parts) === 2 ? $parts[1] : $parts[0];
    $area = match (strtolower($area)) {
        'dns' => 'DNS', 'ssl', 'tls' => 'TLS', 'api' => 'API', 'acme' => 'ACME',
        default => ucfirst(str_replace('_', ' ', $area)),
    };
    return [$area, ucfirst(str_replace('_', ' ', $event))];
};
?>
<div class="container py-4 site-admin site-audit">
    <link rel="stylesheet" href="/assets/admin-audit.css">
    <header class="site-audit-hero">
        <div class="site-audit-hero-copy">
            <p class="site-module-eyebrow">Platform activity</p>
            <h1>Audit log</h1>
            <p>Review recent recorded actions and open an event to see its exact saved details.</p>
            <div class="site-audit-hero-meta" aria-label="Audit log scope">
                <span><strong><?= $entryCount ?></strong> recent <?= $entryCount === 1 ? 'event' : 'events' ?></span>
                <span>Up to 50 shown</span>
                <span>Newest first</span>
            </div>
        </div>
        <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="240" height="160" alt="" class="site-audit-guide">
    </header>

    <section class="site-audit-feed card" aria-labelledby="site-audit-feed-title">
        <div class="site-audit-feed-heading">
            <div>
                <p class="site-module-eyebrow">Recorded history</p>
                <h2 id="site-audit-feed-title">Recent events</h2>
            </div>
            <p>This view shows up to 50 recent records. Earlier activity is not included here.</p>
        </div>
        <?php if ($entries === []): ?>
            <div class="site-audit-empty">
                <span class="site-audit-empty-mark" aria-hidden="true">◇</span>
                <h3>No events recorded yet</h3>
                <p>Actions recorded by the platform will appear here. This does not confirm that every operation succeeded.</p>
            </div>
        <?php else: ?>
            <ol class="site-audit-list" aria-label="Recent audit events">
                <?php foreach ($entries as $entry): ?>
                    <?php
                    [$area, $event] = $actionParts((string) $entry['action']);
                    $actor = (string) ($entry['actor_name'] ?: 'System');
                    $entityType = ucfirst(str_replace('_', ' ', (string) $entry['entity_type']));
                    $entityId = $entry['entity_id'] ?? null;
                    $context = (string) ($entry['context_json'] ?? '');
                    ?>
                    <li class="site-audit-event">
                        <span class="site-audit-event-marker" aria-hidden="true"></span>
                        <div class="site-audit-event-main">
                            <div class="site-audit-event-heading">
                                <div>
                                    <p class="site-audit-area"><?= e($area) ?></p>
                                    <h3><?= e($event) ?></h3>
                                </div>
                                <span class="site-audit-event-id">Event #<?= e((string) $entry['id']) ?></span>
                            </div>
                            <dl class="site-audit-facts">
                                <div><dt>Actor</dt><dd><?= e($actor) ?></dd></div>
                                <div><dt>Entity</dt><dd><?= e($entityType) ?><?= $entityId === null ? '' : ' #' . e((string) $entityId) ?></dd></div>
                                <div><dt>Recorded</dt><dd><?= e((string) $entry['created_at']) ?></dd></div>
                            </dl>
                            <details class="site-audit-details">
                                <summary>View exact event details</summary>
                                <div class="site-audit-details-body">
                                    <dl>
                                        <div><dt>Action code</dt><dd><code><?= e((string) $entry['action']) ?></code></dd></div>
                                        <div><dt>Saved context</dt><dd><?php if ($context === '' || $context === '{}' || $context === '[]'): ?>No additional details recorded.<?php else: ?><pre><?= e($context) ?></pre><?php endif; ?></dd></div>
                                    </dl>
                                </div>
                            </details>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>
