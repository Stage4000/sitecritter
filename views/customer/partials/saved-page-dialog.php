<link rel="stylesheet" href="/assets/saved-page-preview.css?v=20261220">
<dialog class="directory-dialog" aria-labelledby="directory-preview-title" aria-describedby="directory-preview-note">
    <div class="directory-preview-bar">
        <div>
            <h2 id="directory-preview-title"></h2>
            <p id="directory-preview-note">Saved <?= $previewHomepage ? 'homepage' : 'page' ?> · Read-only preview</p>
        </div>
        <div class="directory-device" role="group" aria-label="Preview width">
            <button type="button" data-width="1200" aria-pressed="true">Desktop</button>
            <button type="button" data-width="768" aria-pressed="false">Tablet</button>
            <button type="button" data-width="390" aria-pressed="false">Phone</button>
        </div>
        <button type="button" class="btn btn-outline-secondary" data-close autofocus>Close</button>
    </div>
    <p role="status"></p>
    <div class="directory-stage" role="region" aria-label="Scroll saved <?= $previewHomepage ? 'homepage' : 'page' ?>" tabindex="0"><div></div></div>
    <footer>
        <a target="_blank" rel="noopener noreferrer">Open in new tab</a>
        <a class="btn btn-primary">Edit <?= $previewHomepage ? 'homepage' : 'page' ?></a>
    </footer>
</dialog>
