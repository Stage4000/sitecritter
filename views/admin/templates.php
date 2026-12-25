<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/templates' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$accentValue, $catalogDraft, $catalogUnavailable, $defaultTemplatePages, $error] = $scope('accentValue', 'catalogDraft', 'catalogUnavailable', 'defaultTemplatePages', 'error');
    [$jsonValue, $paused, $recovering, $templates, $validAccent] = $scope('jsonValue', 'paused', 'recovering', 'templates', 'validAccent');
}
?><?php
$catalogDraft ??= [];
$catalogUnavailable ??= false;
$recovering = ($catalogDraft['kind'] ?? '') === 'create_template';
$paused = $recovering && !empty($catalogDraft['paused']);
$defaultTemplatePages = <<<'JSON'
[
  {
    "title": "Home",
    "slug": "/",
    "is_homepage": true,
    "content": {
      "version": 1,
      "theme": { "accent": "#0d6efd" },
      "sections": [
        {
          "type": "hero",
          "heading": "Welcome",
          "subheading": "Introduce the business clearly.",
          "body": "Use this starter template as a foundation.",
          "button": { "label": "Contact us", "url": "#contact" }
        },
        {
          "type": "content",
          "heading": "About",
          "body": "Add the most important supporting details here."
        },
        {
          "type": "features",
          "heading": "Highlights",
          "items": ["Point one", "Point two", "Point three"]
        }
      ]
    }
  }
]
JSON;
$jsonValue = \App\Services\AdminCatalogDraft::value($catalogDraft, 'template_pages_json', $recovering ? '' : $defaultTemplatePages);
$accentValue = \App\Services\AdminCatalogDraft::value($catalogDraft, 'accent_color', $recovering && in_array('accent_color', $catalogDraft['omitted'] ?? [], true) ? '' : '#0d6efd');
$validAccent = preg_match('/\A#[a-fA-F0-9]{6}\z/D', $accentValue) === 1;
?>
<link rel="stylesheet" href="/assets/staff-template-library.css">
<div class="container py-4 site-admin" data-admin-catalog>
    <header class="site-module-header mb-2 mb-md-4">
        <div>
            <h1 class="h3 mb-2">Starter templates</h1>
            <p class="text-muted mb-0">Customers can choose active designs in Builder.</p>
        </div>
        <a class="btn btn-primary" href="#add-template">Add template</a>
    </header>
    <nav class="site-module-tabs mb-2 mb-md-4" aria-label="Catalog sections"><a href="/admin/products">Products and plans</a><a href="/admin/templates" aria-current="page">Starter templates</a></nav>
    <section class="staff-templates mb-4" aria-labelledby="template-library-title">
        <h2 class="visually-hidden" id="template-library-title">Template library</h2>
        <?php if ($catalogUnavailable): ?>
            <div class="site-empty-state" role="status"><h3 class="h6">Templates temporarily unavailable</h3><p class="mb-0">We could not load the saved templates. Open a fresh copy before creating another template.</p></div>
        <?php elseif ($templates === []): ?>
            <div class="site-empty-state"><h3 class="h6">No starter templates yet</h3><p>Add a template and its page definitions so customers can preview a starting point.</p><a href="#add-template">Add your first template</a></div>
        <?php else: ?>
            <div class="staff-template-tools" hidden>
                <div class="staff-template-search">
                    <label for="staff-template-query">Find a template</label>
                    <input class="form-control" type="search" id="staff-template-query" maxlength="150" autocomplete="off"
                           placeholder="Name, category or #reference" aria-controls="staff-template-results" aria-describedby="staff-template-search-help">
                    <p class="small text-muted mb-0 mt-1" id="staff-template-search-help">Search name, category or description, or use an exact reference such as #42.</p>
                </div>
                <div class="staff-template-filter">
                    <label for="staff-template-status">Availability</label>
                    <select class="form-select" id="staff-template-status" aria-controls="staff-template-results">
                        <option value="">All</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="empty">No pages</option>
                    </select>
                </div>
                <div class="staff-template-layout" role="group" aria-label="Template layout">
                    <button type="button" data-layout="grid" aria-pressed="true" aria-controls="staff-template-results">
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="currentColor"><path d="M1 1h6v6H1zM9 1h6v6H9zM1 9h6v6H1zM9 9h6v6H9z"/></svg>
                        <span>Grid</span>
                    </button>
                    <button type="button" data-layout="list" aria-pressed="false" aria-controls="staff-template-results">
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" stroke="currentColor" stroke-width="2"><path d="M1 3h2m2 0h10M1 8h2m2 0h10M1 13h2m2 0h10"/></svg>
                        <span>List</span>
                    </button>
                </div>
            </div>
            <div class="staff-template-summary">
                <p role="status" aria-atomic="true"><?= count($templates) ?> <?= count($templates) === 1 ? 'template' : 'templates' ?></p>
                <button type="button" class="btn btn-outline-secondary" data-template-clear hidden>Clear filters</button>
            </div>
            <div class="staff-template-results" id="staff-template-results">
                <?php foreach ($templates as $starter):
                    $starterId = (int) $starter['id'];
                    $starterPages = (int) $starter['page_count'];
                    $starterActive = (int) $starter['is_active'] === 1;
                ?>
                    <article class="staff-template" aria-labelledby="staff-template-<?= $starterId ?> staff-template-reference-<?= $starterId ?>"
                             data-template-reference="<?= $starterId ?>" data-availability="<?= $starterActive ? 'active' : 'inactive' ?>" data-pages="<?= $starterPages ?>">
                        <?php require __DIR__ . '/../customer/partials/builder-starter-art.php'; ?>
                        <div class="staff-template-copy">
                            <p class="staff-template-category"><?= e($starter['category']) ?></p>
                            <h3 id="staff-template-<?= $starterId ?>"><?= e($starter['name']) ?></h3>
                            <?php if ($starter['description'] !== null && $starter['description'] !== ''): ?>
                                <p><?= e((string) $starter['description']) ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="staff-template-actions">
                            <div class="staff-template-facts">
                                <span><?= $starterActive ? 'Active' : 'Inactive' ?></span>
                                <span><?= $starterPages ?> <?= $starterPages === 1 ? 'page' : 'pages' ?></span>
                                <span id="staff-template-reference-<?= $starterId ?>">Template #<?= $starterId ?></span>
                            </div>
                            <?php if ($starterPages > 0): ?>
                                <a class="btn btn-outline-secondary" href="/templates/<?= $starterId ?>/preview" target="_blank" rel="noopener noreferrer"
                                   aria-label="Preview <?= e($starter['name']) ?> · Template #<?= $starterId ?> (opens in a new tab)">Preview <span aria-hidden="true">↗</span></a>
                            <?php else: ?>
                                <span class="staff-template-empty">No pages to preview</span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="site-empty-state" data-template-no-results hidden>
                <h3 class="h6">No matching templates</h3>
                <p class="mb-0" data-template-empty-detail>Try a different keyword or clear the filters to see every design.</p>
            </div>
            <script src="/assets/staff-template-library.js?v=template-reference-recovery-1" defer></script>
        <?php endif; ?>
    </section>
    <details class="card table-card"<?= $recovering ? ' open' : '' ?>>
        <summary class="p-4 fw-semibold">Add template</summary>
        <div class="card-body pt-0">
            <h2 class="h5" id="add-template" tabindex="-1">Create starter template</h2>
            <p class="text-muted">Add its details and page definitions. Marking a template active makes it available for selection; it does not publish a customer website.</p>
                    <?php if ($paused): ?><div role="group" aria-label="Retained template draft" data-catalog-draft data-catalog-rejected="true">
                    <?php else: ?><form method="post" action="/admin/templates" data-catalog-draft data-catalog-rejected="<?= $recovering ? 'true' : 'false' ?>"><?php endif; ?>
                        <?php if (!$paused): ?><?= csrf_input() ?><?php endif; ?>
                        <?php if ($recovering): ?>
                            <div class="alert alert-warning" role="alert" tabindex="-1" autofocus><strong>Your entered template is not confirmed saved.</strong>
                                <p class="mb-1"><?= e((string) ($catalogDraft['message'] ?: 'Check the details below, then save deliberately.')) ?></p>
                                <?php if ($catalogDraft['errors'] !== []): ?><ul><?php foreach ($catalogDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
                                <?php if ($paused): ?><a href="/admin/templates" target="_blank" rel="noopener noreferrer">Open latest saved templates (new tab)</a><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-name">Template name</label>
                            <input class="form-control" id="staff-template-name" type="text" name="name" maxlength="255" value="<?= e(\App\Services\AdminCatalogDraft::value($catalogDraft, 'name')) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-category">Category</label>
                            <input class="form-control" id="staff-template-category" type="text" name="category" maxlength="255" value="<?= e(\App\Services\AdminCatalogDraft::value($catalogDraft, 'category')) ?>" placeholder="local service businesses" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-description">Description</label>
                            <textarea class="form-control" id="staff-template-description" name="description" rows="3" maxlength="2000"><?= e(\App\Services\AdminCatalogDraft::value($catalogDraft, 'description')) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-accent">Accent color</label>
                            <input class="form-control<?= $validAccent ? ' form-control-color' : '' ?>" id="staff-template-accent" type="<?= $validAccent ? 'color' : 'text' ?>" name="accent_color" maxlength="7" value="<?= e($accentValue) ?>" required>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1"<?= (!$recovering || \App\Services\AdminCatalogDraft::value($catalogDraft, 'is_active') === '1') ? ' checked' : '' ?>>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="staff-template-pages">Template pages JSON</label>
                            <textarea class="form-control font-monospace" id="staff-template-pages" name="template_pages_json" rows="14" maxlength="262144" required aria-describedby="staff-template-pages-help"><?= e($jsonValue) ?></textarea>
                            <div class="form-text" id="staff-template-pages-help">Each entry becomes a page when the template is applied. The definition is limited to 256 KiB of UTF-8 text.</div>
                        </div>
                        <?php if (!$paused): ?><button class="btn btn-primary" type="submit">Create template</button><?php else: ?><p>Saving from this copy is paused. Keep these details while you compare the saved templates.</p><?php endif; ?>
                    <?php if ($paused): ?></div><?php else: ?></form><?php endif; ?>
        </div>
    </details>
</div>
<script src="/assets/admin-catalog.js" defer></script>
