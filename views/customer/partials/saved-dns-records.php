<?php if (!$service['dns_records']): ?>
    <p class="text-muted mb-0"><?= $parentId > 0 ? 'No DNS records are listed for the linked website yet.' : 'No DNS records generated yet.' ?></p>
<?php else: ?>
    <p class="small text-muted">These are saved records. They don’t confirm what is currently published by your DNS provider.</p>
    <ul class="vstack gap-3 list-unstyled mb-0" aria-label="Saved DNS records" role="list">
        <?php foreach ($service['dns_records'] as $record): ?>
            <li class="border rounded p-3 bg-white">
                <dl class="row g-2 mb-0">
                    <div class="col-12 col-sm-8">
                        <dt>Zone</dt>
                        <dd class="mb-0 text-break"><?= e($record['zone_name']) ?></dd>
                    </div>
                    <div class="col-12 col-sm-4">
                        <dt>Type</dt>
                        <dd class="mb-0 text-break"><?= e($record['type']) ?></dd>
                    </div>
                    <div class="col-12">
                        <dt>Host</dt>
                        <dd class="mb-0"><code class="text-break" style="white-space:pre-wrap"><?= e($record['host']) ?></code></dd>
                    </div>
                    <div class="col-12">
                        <dt>Value</dt>
                        <dd class="mb-0"><code class="text-break" style="white-space:pre-wrap"><?= e($record['value']) ?></code></dd>
                    </div>
                    <?php if (isset($record['ttl'])): ?>
                        <div class="col-12 col-sm-6">
                            <dt>TTL</dt>
                            <dd class="mb-0"><?= e((string) $record['ttl']) ?> seconds</dd>
                        </div>
                    <?php endif; ?>
                    <?php if (isset($record['priority'])): ?>
                        <div class="col-12 col-sm-6">
                            <dt>Priority</dt>
                            <dd class="mb-0"><?= e((string) $record['priority']) ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
