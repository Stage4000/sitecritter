<?php
$photoId = (string) ($values['image_asset_id'] ?? '');
$photo = $productPhoto ?? null;
$mediaUrl = '/services/' . (int) $service['id'] . '/media';
if ($product !== null) { $mediaUrl .= '?native_product=' . (int) $product['id']; }
$photoAvailable = $photo !== null && $photo['available'];
?>
<details class="border rounded p-3 mb-3" data-store-product-media data-media-base="<?= e('/services/' . (int) $service['id'] . '/media/') ?>" <?= $photoId !== '' || !empty($photoSelectionPending) ? 'open' : '' ?>>
    <summary class="fw-semibold" style="min-height:44px">Product photo (optional)</summary>
    <p class="mt-2">Use a photo from this website’s Media library. Choosing a photo keeps your other edits here; save the product draft afterward.</p>
    <label class="form-label" for="store-product-photo">Photo from this website</label>
    <select class="form-select mb-3" id="store-product-photo" name="image_asset_id" style="min-height:44px">
        <option value="">No photo</option>
        <?php if ($photoId !== ''): ?><option value="<?= e($photoId) ?>" selected><?= e($photo['original_name'] ?? 'Selected photo unavailable') ?></option><?php endif; ?>
    </select>
    <?php if (!$recovery && !empty($canChooseProductPhoto)): ?>
        <p><a class="site-link" href="<?= e($mediaUrl) ?>" target="_blank" rel="noopener" data-media-picker data-media-service="<?= e((string) $service['id']) ?>" data-media-input="store-product-photo" data-media-alt="store-product-photo-alt">Choose or upload a photo (new tab)</a></p>
        <noscript><p>Save this product draft before opening Media. In Media, choose Use this photo to open a fresh copy of the saved product draft, then save it to keep the photo. For a new product, save its name and price first.</p></noscript>
    <?php endif; ?>
    <label class="form-label" for="store-product-photo-alt">Photo description (optional)</label>
    <input class="form-control mb-3" id="store-product-photo-alt" name="image_alt_text" maxlength="255" value="<?= e((string) ($values['image_alt_text'] ?? '')) ?>" aria-describedby="store-product-photo-help" style="min-height:44px">
    <p class="form-text" id="store-product-photo-help">Describe useful details for someone who cannot see the photo. Select No photo and save to remove it from this product; the image stays in Media.</p>
    <img data-product-photo-preview <?= !$photoAvailable ? 'hidden' : '' ?> <?= $photoAvailable ? 'src="' . e('/services/' . (int) $service['id'] . '/media/' . (int) $photo['id'] . '/image') . '"' : '' ?> alt="<?= e((string) ($values['image_alt_text'] ?? '')) ?>" width="480" height="280" style="max-width:100%;width:auto;height:auto;max-height:280px;object-fit:contain">
    <p data-product-photo-status role="status"><?= $photoId !== '' && !$photoAvailable ? 'Photo preview unavailable. Choose another image in Media or select No photo.' : '' ?></p>
</details>
