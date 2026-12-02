<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <h1 class="h4 mb-3">Audit log</h1>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Audit log table">
                <table class="table align-middle mb-0">
                    <thead><tr><th>ID</th><th>Actor</th><th>Action</th><th>Entity</th><th>Context</th><th>Created</th></tr></thead>
                    <tbody>
                        <?php foreach ($entries as $entry): ?>
                            <tr>
                                <td><?= e((string) $entry['id']) ?></td>
                                <td><?= e((string) ($entry['actor_name'] ?: 'system')) ?></td>
                                <td><?= e($entry['action']) ?></td>
                                <td><?= e($entry['entity_type']) ?> #<?= e((string) $entry['entity_id']) ?></td>
                                <td><code class="small"><?= e((string) $entry['context_json']) ?></code></td>
                                <td><?= e((string) $entry['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
