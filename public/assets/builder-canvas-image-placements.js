// The same file can carry different descriptions in different contexts.
// Keep the exact block and item offsets, including gaps left by unfinished cards.
export function imagePlacements(blocks, names) {
    const rows = [];
    blocks.forEach((block, index) => {
        if (block.draft_only) return;
        const title = block.heading?.trim() || names[block.type];
        const location = (index + 1) + ' · ' + names[block.type];
        function add(path, text, details = {}) {
            if (typeof path !== 'string' || !path.trim()) return;
            rows.push({index, name: title, source: location, path: path.trim(), text, limit: 255, ...details});
        }
        switch (block.type) {
            case 'hero':
            case 'content':
                add(block.image_url, block.image_alt, {focus: block.image_focus});
                break;
            case 'gallery':
                block.items?.forEach((path, gallery) => {
                    const photo = block.photo_settings?.[gallery];
                    add(path, photo?.alt, {gallery, limit: 180, caption: photo?.caption, focus: photo?.focus,
                        source: location + ' · Photo ' + (gallery + 1)});
                });
                break;
            case 'cards':
            case 'testimonials': {
                const cards = block.type === 'cards';
                const key = cards ? 'items' : 'quotes';
                block[key]?.forEach((item, entry) => {
                    const label = cards ? item.heading : item.name;
                    if (!label?.trim() || !(cards ? item.body : item.quote)?.trim()) return;
                    add(item.image_url, item.image_alt, {key, entry, name: label, focus: item.image_focus,
                        source: location + (cards ? ' · Card ' : ' · Quote ') + (entry + 1), caption: title});
                });
                break;
            }
        }
    });
    return rows;
}

// Keep the original fully intact for cancellation, comparison and undo.
// A replacement never inherits the old subject's crop, caption or alternative.
export function imageProposal(original, edits) {
    const blocks = JSON.parse(original);
    for (const [row, edit] of edits) {
        const block = blocks[row.index];
        const {photo, focus} = edit;
        const alt = edit.alt ?? photo?.description;
        if (row.gallery !== undefined) {
            const settings = block.photo_settings ??= Array(block.items.length).fill(null);
            const target = photo ? {} : {...settings[row.gallery]};
            if (photo) block.items[row.gallery] = photo.path;
            if (alt !== undefined) target.alt = alt;
            if (edit.caption) target.caption = edit.caption;
            else if (edit.caption === '') delete target.caption;
            if (focus) target.focus = focus;
            else if (focus === null) delete target.focus;
            settings[row.gallery] = Object.keys(target).length ? target : null;
            if (settings.every(item => !item)) delete block.photo_settings;
        } else {
            const target = row.key ? block[row.key][row.entry] : block;
            if (photo) target.image_url = photo.path;
            if (alt !== undefined) target.image_alt = alt;
            if (focus) target.image_focus = focus;
            else if (focus === null || photo) delete target.image_focus;
        }
    }
    return blocks;
}

export function imageFocus(row, edit) {
    if (edit?.focus !== undefined) return edit.focus;
    return edit?.photo ? null : row.focus ?? null;
}

export function galleryCaption(row, edit) {
    return edit?.caption ?? (edit?.photo ? '' : row.caption?.trim() || '');
}

export function descriptionError(row, value, field = 'description') {
    if (!value) return '';
    if (/[\x00-\x1F\x7F]/.test(value)) return 'Use a single line of text.';
    if (value.length > row.limit || new TextEncoder().encode(value).length > 400) {
        return 'Shorten this ' + field + '. Some characters use more space.';
    }
    return '';
}

export function placementImage(doc, row) {
    const block = doc.querySelector('[data-canvas-block="' + row.index + '"]');
    if (row.key) {
        return block?.querySelector('[data-canvas-entry="' + row.entry + '"]')?.closest('.builder-entry')?.querySelector('img');
    }
    if (row.gallery !== undefined) return block?.querySelectorAll('.gallery-card')[row.gallery]?.querySelector('img');
    return block?.querySelector('img');
}

// Only the server knows the effective alternative for a library image. Read
// the sandbox before makeReadOnly replaces unavailable and external photos.
export function renderedDescriptions(doc, rows, edits) {
    const descriptions = new Map();
    for (const row of rows) {
        const image = placementImage(doc, row);
        const edit = edits.get(row);
        const path = edit?.photo?.path ?? row.path;
        if (!image?.hasAttribute('alt') || image.src !== new URL(path, location.href).href) return null;
        const focus = imageFocus(row, edit);
        const position = focus ? focus[0] + '% ' + focus[1] + '%' : '';
        if (image.style.objectPosition !== position) return null;
        if (row.gallery !== undefined) {
            const caption = image.closest('.gallery-card').querySelector('.gallery-caption');
            if ((caption?.textContent ?? '') !== galleryCaption(row, edit)) return null;
        }
        const expected = edit?.alt ?? edit?.photo?.description ?? row.original;
        if (expected !== undefined && image.alt !== expected) return null;
        descriptions.set(row, image.alt);
    }
    return descriptions;
}
