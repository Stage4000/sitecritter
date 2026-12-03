<?php $estimateHeading = 'Start a private estimate'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <a class="site-link mb-3" href="<?= e($estimatesPath) ?>">Back to multi-item estimates</a>
    <form class="card card-body" method="post" action="<?= e($estimatesPath) ?>/new"<?= $notice !== '' ? ' aria-describedby="estimate-notice"' : '' ?>>
        <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
        <label class="form-label fw-semibold" for="estimate-title">Estimate name</label>
        <input class="form-control estimate-input" id="estimate-title" name="title" maxlength="150" required value="<?= e($entry['title'] ?? 'Untitled estimate') ?>">
        <p class="form-text">Choose a name that helps you find this estimate later, such as Office supplies.</p>
        <label class="form-label fw-semibold" for="estimate-notes">Private notes (optional)</label>
        <textarea class="form-control mb-3" id="estimate-notes" name="notes" maxlength="2000" rows="4"><?= e($entry['notes'] ?? '') ?></textarea>
        <div><button class="btn btn-primary estimate-action" type="submit">Create working estimate</button></div>
    </form>
</div>
