<?php $formKey = isset($entry['operation_key']) && preg_match('/\A[a-f0-9]{64}\z/D', $entry['operation_key']) === 1 ? $entry['operation_key'] : bin2hex(random_bytes(32)); ?>
<?= csrf_input() ?>
<input type="hidden" name="operation_key" value="<?= e($formKey) ?>">
<?php if (isset($estimate)): ?><input type="hidden" name="revision" value="<?= e((string) $estimate['revision']) ?>"><?php endif; ?>
