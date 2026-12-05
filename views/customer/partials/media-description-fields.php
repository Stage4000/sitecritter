<?php foreach($rows as $descriptionRow): $descriptionId=(int)$descriptionRow['id']; ?>
<input type="hidden" name="rows[<?= $descriptionId ?>][digest]" value="<?= e($descriptionRow['digest']) ?>"><input type="hidden" name="rows[<?= $descriptionId ?>][before]" value="<?= e((string)($descriptionRow['before']??'')) ?>"><input type="hidden" name="rows[<?= $descriptionId ?>][value]" value="<?= e($descriptionRow['value']) ?>">
<?php endforeach; ?>
