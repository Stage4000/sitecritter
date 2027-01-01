<legend>Compare by</legend>
<div>
    <label><input type="radio" name="plan-priority" value="all" checked>All plans</label>
    <?php if (isset($priorities['price'])): ?>
        <label><input type="radio" name="plan-priority" value="price" data-target="<?= (int) $priorities['price'] ?>">Lowest price</label>
    <?php endif; ?>
    <?php if (isset($priorities['storage'])): ?>
        <label><input type="radio" name="plan-priority" value="storage" data-target="<?= (int) $priorities['storage'] ?>">Most storage</label>
    <?php endif; ?>
</div>
