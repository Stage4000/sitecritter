<?php if (($cue['remoteImages'] ?? true) === false): ?>
    <button type="button" class="btn btn-outline-primary" data-section-peek="<?= e($previewPath) ?>" aria-describedby="<?= e($originId) ?>" aria-haspopup="dialog" hidden>
        Quick preview<span class="visually-hidden"> of <?= e($sectionLabel) ?></span>
    </button>
<?php else: ?>
    <span class="section-muted">Includes external images</span>
<?php endif; ?>
