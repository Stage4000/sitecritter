<?php if (($cue['remoteImages'] ?? true) === false): ?>
    <iframe class="section-preview" title="Saved section preview" src="<?= e($previewPath) ?>" sandbox="allow-same-origin" loading="lazy" referrerpolicy="no-referrer"></iframe>
<?php else: ?>
    <div class="section-card section-linked-preview">
        <h3>Linked images</h3>
        <p>This section uses images from another site. Opening its preview contacts that site.</p>
        <a class="section-link" href="<?= e($previewPath) ?>" target="_blank" rel="noreferrer noopener">Preview in a new tab</a>
    </div>
<?php endif; ?>
