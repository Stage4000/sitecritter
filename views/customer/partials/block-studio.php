<?php
$fromLegacyFields = [
    'hero' => ['type'=>'hero', 'heading'=>$editor['hero_heading'] ?? '', 'subheading'=>$editor['hero_subheading'] ?? '',
        'body'=>$editor['hero_body'] ?? '', 'image_url'=>$editor['hero_image_url'] ?? '',
        'button'=>['label'=>$editor['button_label'] ?? '', 'url'=>$editor['button_url'] ?? '']],
    'content' => ['type'=>'content', 'heading'=>$editor['content_heading'] ?? '', 'body'=>$editor['content_body'] ?? ''],
    'features' => ['type'=>'features', 'heading'=>$editor['features_heading'] ?? '', 'items'=>preg_split('/\R/', (string) ($editor['features_items'] ?? '')) ?: []],
    'gallery' => ['type'=>'gallery', 'heading'=>$editor['gallery_heading'] ?? '', 'items'=>preg_split('/\R/', (string) ($editor['gallery_images'] ?? '')) ?: []],
    'form' => ['type'=>'form', 'enabled'=>!empty($editor['form_enabled']), 'heading'=>$editor['form_heading'] ?? '',
        'intro'=>$editor['form_intro'] ?? '', 'submit_label'=>$editor['form_submit_label'] ?? 'Send message',
        'success_message'=>$editor['form_success_message'] ?? 'Thanks. Your submission was received.',
        'layout'=>$editor['form_layout'] ?? 'split', 'collect_phone'=>($editor['form_phone'] ?? '') !== 'hidden'],
];
$hasStack = is_array($block_stack ?? null);
$startBlank = $mode === 'create' && !$selectedTemplatePageId && !isset($copied_page_title) && empty($draft_unsaved);
$displayStack = $hasStack ? array_values($block_stack) : ($startBlank ? [] : array_map(
    static fn (string $type): array => $fromLegacyFields[$type], $orderedTypes
));
$mediaChoices = [];
foreach (array_slice((array) ($website['assets'] ?? []), 0, 75) as $asset) {
    if (is_array($asset) && is_string($asset['public_path'] ?? null) && str_starts_with($asset['public_path'], '/uploads/')) {
        $mediaChoices[] = ['path' => $asset['public_path'], 'label' => is_string($asset['original_name'] ?? null) ? $asset['original_name'] : basename($asset['public_path'])];
    }
}
$studioJson = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<link rel="stylesheet" href="/assets/block-studio.css?v=6">
<section id="block-studio" class="block-studio" data-media-service="<?= isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY]) ? '0' : e((string) $service['id']) ?>" aria-labelledby="block-studio-title" hidden>
    <input type="hidden" name="content_mode" data-stack-mode value="<?= $hasStack ? 'blocks' : '' ?>">
    <input type="hidden" name="block_stack_json" data-stack-input value="<?= e((string) json_encode($displayStack, $studioJson)) ?>">
    <script type="application/json" data-studio-media><?= json_encode($mediaChoices, $studioJson) ?></script>
    <div class="studio-intro">
        <div><p class="studio-kicker">SiteCritter Builder</p><h2 id="block-studio-title">Build with blocks</h2>
            <p>Add a design, then click its text or image to make it yours. Drag blocks to reorder on desktop, or use the move buttons.</p></div>
        <button class="studio-button studio-primary" type="button" aria-controls="block-studio-palette" aria-expanded="false" data-open-palette>Add block</button>
    </div>
    <div class="studio-palette" id="block-studio-palette" data-palette hidden>
        <div class="studio-palette-head"><h3 tabindex="-1" data-palette-heading>Choose a block</h3><button class="studio-button" type="button" data-close-palette>Close</button></div>
        <label class="studio-field">
            <span class="studio-label">Search blocks</span>
            <input type="search" data-palette-search autocomplete="off" placeholder="Try gallery, FAQ or contact">
        </label>
        <p hidden data-palette-empty>No blocks match. Try a different search.</p>
        <div class="studio-palette-grid" data-palette-options></div>
    </div>
    <p class="studio-help">Only saving updates the draft. Use Undo remove to restore recently removed blocks before saving. Use the responsive preview below to see the saved page before publishing.
        <?php if (!empty($service['id'])): ?>
            <a href="/services/<?= (int) $service['id'] ?>/builder#builder-media" target="_blank" rel="noopener">Open the media library (new tab)</a>.
        <?php endif; ?>
    </p>
    <details class="border rounded p-2 mb-3" data-stack-outline hidden>
        <summary class="p-2" data-stack-outline-label>Page outline</summary>
        <ol class="d-grid gap-2 mb-0 ps-4" data-stack-outline-list></ol>
    </details>
    <div class="studio-list" data-stack-list></div>
    <p class="visually-hidden" role="status" aria-live="polite" data-stack-status></p>
    <div class="studio-bottom">
        <button class="studio-button studio-primary" type="button" aria-controls="block-studio-palette" aria-expanded="false" data-open-palette>Add another block</button>
        <button class="studio-button" type="button" data-undo-remove hidden>Undo remove</button>
    </div>
</section>
<?php if ($hasStack): ?>
    <noscript><p class="alert alert-info">This page uses the block editor. Turn on JavaScript to edit its blocks. Other page settings can still be saved.</p></noscript>
<?php endif; ?>
<script src="/assets/block-studio.js?v=15" defer></script>
