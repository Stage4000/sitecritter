<div class="container py-4 site-admin">
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card table-card">
                <div class="card-body">
                    <h1 class="h4 mb-3">Create starter template</h1>
                    <form method="post" action="/admin/templates">
                        <?= csrf_input() ?>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-name">Template name</label>
                            <input class="form-control" id="staff-template-name" type="text" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-category">Category</label>
                            <input class="form-control" id="staff-template-category" type="text" name="category" placeholder="local service businesses" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-description">Description</label>
                            <textarea class="form-control" id="staff-template-description" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="staff-template-accent">Accent color</label>
                            <input class="form-control form-control-color" id="staff-template-accent" type="color" name="accent_color" value="#0d6efd">
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" checked>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="staff-template-pages">Template pages JSON</label>
                            <textarea class="form-control font-monospace" id="staff-template-pages" name="template_pages_json" rows="14" required aria-describedby="staff-template-pages-help">[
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
]</textarea>
                            <div class="form-text" id="staff-template-pages-help">Each entry becomes a page when the template is applied.</div>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Create template</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Existing templates</h2>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Starter templates table">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Name</th><th>Category</th><th>Pages</th><th>Status</th><th>Preview</th></tr></thead>
                            <tbody>
                                <?php foreach ($templates as $template): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($template['name']) ?></div>
                                            <div class="small text-muted"><?= e((string) $template['description']) ?></div>
                                        </td>
                                        <td><?= e($template['category']) ?></td>
                                        <td><?= e((string) $template['page_count']) ?></td>
                                        <td><?= (int) $template['is_active'] === 1 ? 'Active' : 'Inactive' ?></td>
                                        <td>
                                            <?php if ((int) $template['page_count'] > 0): ?>
                                                <a class="btn btn-sm btn-outline-secondary" href="/templates/<?= (int) $template['id'] ?>/preview" target="_blank" rel="noopener" aria-label="Preview <?= e($template['name']) ?> (opens in a new tab)">Preview</a>
                                            <?php else: ?>
                                                <span class="text-muted small">No pages</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
