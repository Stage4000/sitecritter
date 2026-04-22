<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <p class="text-muted small mb-1"><?= e($website['name']) ?></p>
            <h1 class="h3 mb-1"><?= $mode === 'create' ? 'Create page' : 'Edit page' ?></h1>
            <p class="text-muted mb-0"><?= $mode === 'create' ? 'Add a new page to the site.' : 'Edit draft content and metadata.' ?></p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary" href="/services/<?= e((string) $service['id']) ?>/builder">Back to builder</a>
            <?php if ($mode === 'edit'): ?>
                <a class="btn btn-outline-primary" href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>/preview" target="_blank" rel="noreferrer">Preview</a>
            <?php endif; ?>
        </div>
    </div>

    <form method="post" action="<?= $mode === 'create'
        ? '/services/' . e((string) $service['id']) . '/builder/pages'
        : '/services/' . e((string) $service['id']) . '/builder/pages/' . e((string) $page['id']) ?>">
        <?= csrf_input() ?>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card table-card mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Page settings</h2>
                        <div class="mb-3">
                            <label class="form-label">Title</label>
                            <input class="form-control" type="text" name="title" value="<?= e((string) $page['title']) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Slug</label>
                            <input class="form-control" type="text" name="slug" value="<?= e((string) $page['slug']) ?>" required>
                            <div class="form-text">Use `/` for the homepage or `/about` for internal pages.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">SEO title</label>
                            <input class="form-control" type="text" name="seo_title" value="<?= e((string) $page['seo_title']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">SEO description</label>
                            <textarea class="form-control" name="seo_description" rows="4"><?= e((string) $page['seo_description']) ?></textarea>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_homepage" id="is_homepage" value="1" <?= (int) $page['is_homepage'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_homepage">Set as homepage</label>
                        </div>
                    </div>
                </div>

                <?php if ($mode === 'edit'): ?>
                    <div class="card table-card">
                        <div class="card-body">
                            <h2 class="h5 mb-3">Revision history</h2>
                            <div class="vstack gap-2">
                                <?php foreach ($page['revisions'] as $revision): ?>
                                    <div class="border rounded p-2 bg-white small d-flex justify-content-between align-items-center">
                                        <span>Revision <?= e((string) $revision['revision_number']) ?></span>
                                        <span class="text-muted"><?= e((string) $revision['created_at']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-8">
                <div class="card table-card mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Hero section</h2>
                        <div class="mb-3">
                            <label class="form-label">Accent color</label>
                            <input class="form-control form-control-color" type="color" name="accent_color" value="<?= e((string) $editor['accent_color']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Headline</label>
                            <input class="form-control" type="text" name="hero_heading" value="<?= e((string) $editor['hero_heading']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Subheading</label>
                            <input class="form-control" type="text" name="hero_subheading" value="<?= e((string) $editor['hero_subheading']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Body</label>
                            <textarea class="form-control" name="hero_body" rows="4"><?= e((string) $editor['hero_body']) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Hero image URL</label>
                            <input class="form-control" type="text" name="hero_image_url" value="<?= e((string) $editor['hero_image_url']) ?>">
                            <div class="form-text">Paste a media-library path like <code>/uploads/service-1/example.jpg</code> or a full URL.</div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Button label</label>
                                <input class="form-control" type="text" name="button_label" value="<?= e((string) $editor['button_label']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Button URL</label>
                                <input class="form-control" type="text" name="button_url" value="<?= e((string) $editor['button_url']) ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card table-card mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Content section</h2>
                        <div class="mb-3">
                            <label class="form-label">Section heading</label>
                            <input class="form-control" type="text" name="content_heading" value="<?= e((string) $editor['content_heading']) ?>">
                        </div>
                        <div class="mb-0">
                            <label class="form-label">Body</label>
                            <textarea class="form-control" name="content_body" rows="7"><?= e((string) $editor['content_body']) ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="card table-card">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Features and gallery</h2>
                        <div class="mb-3">
                            <label class="form-label">Features heading</label>
                            <input class="form-control" type="text" name="features_heading" value="<?= e((string) $editor['features_heading']) ?>">
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Feature items</label>
                            <textarea class="form-control" name="features_items" rows="6"><?= e((string) $editor['features_items']) ?></textarea>
                            <div class="form-text">One item per line.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Gallery heading</label>
                            <input class="form-control" type="text" name="gallery_heading" value="<?= e((string) $editor['gallery_heading']) ?>">
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Gallery image URLs</label>
                            <textarea class="form-control" name="gallery_images" rows="5"><?= e((string) $editor['gallery_images']) ?></textarea>
                            <div class="form-text">One image path or URL per line. Upload images in the media library, then paste the stored paths here.</div>
                        </div>
                        <div class="alert alert-light border small">
                            <div class="fw-semibold mb-2">Available uploaded assets</div>
                            <?php if (!$website['assets']): ?>
                                <div class="text-muted">No assets uploaded yet.</div>
                            <?php endif; ?>
                            <?php foreach ($website['assets'] as $asset): ?>
                                <div><code><?= e($asset['public_path']) ?></code></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="card table-card mt-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Contact form</h2>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="form_enabled" id="form_enabled" value="1" <?= $editor['form_enabled'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="form_enabled">Show contact form on this page</label>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Form heading</label>
                            <input class="form-control" type="text" name="form_heading" value="<?= e((string) $editor['form_heading']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Intro text</label>
                            <textarea class="form-control" name="form_intro" rows="4"><?= e((string) $editor['form_intro']) ?></textarea>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Submit button label</label>
                                <input class="form-control" type="text" name="form_submit_label" value="<?= e((string) $editor['form_submit_label']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Success message</label>
                                <input class="form-control" type="text" name="form_success_message" value="<?= e((string) $editor['form_success_message']) ?>">
                            </div>
                        </div>
                        <div class="form-text mt-3">The live form posts back into the platform and stores submissions in the website record for staff follow-up.</div>
                        <button class="btn btn-primary" type="submit"><?= $mode === 'create' ? 'Create page' : 'Save draft' ?></button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
