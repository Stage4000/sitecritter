<?php foreach ($pmChanges as $pmChangeIndex => $pmChange): ?>
    <?php foreach (['kind', 'id', 'generation', 'action', 'days', 'revision'] as $pmChangeField): ?>
        <input type="hidden" name="changes[<?= (int) $pmChangeIndex ?>][<?= e($pmChangeField) ?>]" value="<?= e((string) ($pmChange[$pmChangeField] ?? '')) ?>">
    <?php endforeach; ?>
<?php endforeach; ?>
