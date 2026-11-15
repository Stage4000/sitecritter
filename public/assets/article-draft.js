(() => {
    'use strict';
    const editor = document.querySelector('[data-article-draft]');
    if (!editor) return;
    let changed = editor.dataset.unsaved === 'true';
    const savePaused = editor.dataset.savePaused === 'true';
    const status = document.getElementById('article-save-status');
    const edited = () => {
        changed = true;
        if (!status) return;
        status.textContent = savePaused
            ? 'Your edits stay on this page while you check what was saved.'
            : 'You have unsaved changes. Choose Save draft when ready.';
    };
    editor.addEventListener('input', edited);
    editor.addEventListener('change', edited);
    const photo = document.getElementById('article-photo');
    const photoPreview = document.getElementById('article-photo-preview');
    const photoImage = document.getElementById('article-photo-image');
    const photoUnavailable = document.getElementById('article-photo-unavailable');
    const photoDescription = document.getElementById('article-alt_text');
    if (photo && photoPreview && photoImage && photoUnavailable && photoDescription) {
        photo.addEventListener('change', () => {
            const option = photo.selectedOptions[0];
            const path = option?.dataset.photoPath;
            if (path) {
                photoImage.src = path;
            } else {
                photoImage.removeAttribute('src');
            }
            photoPreview.hidden = !path;
            photoUnavailable.hidden = option?.dataset.photoUnavailable === undefined;
        });
        photoDescription.addEventListener('input', () => { photoImage.alt = photoDescription.value; });
    }
    if (!savePaused) editor.addEventListener('submit', () => { changed = false; });
    window.addEventListener('beforeunload', event => { if (!changed) return; event.preventDefault(); event.returnValue = ''; });
})();
