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
                add(block.image_url, block.image_alt);
                break;
            case 'gallery':
                block.items?.forEach((path, gallery) => {
                    const photo = block.photo_settings?.[gallery];
                    add(path, photo?.alt, {gallery, limit: 180, caption: photo?.caption,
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
                    add(item.image_url, item.image_alt, {key, entry, name: label,
                        source: location + (cards ? ' · Card ' : ' · Quote ') + (entry + 1), caption: title});
                });
                break;
            }
        }
    });
    return rows;
}

export function imageProposal(original, edits) {
    const blocks = JSON.parse(original);
    for (const [row, value] of edits) {
        const block = blocks[row.index];
        if (row.gallery !== undefined) {
            const settings = block.photo_settings ??= Array(block.items.length).fill(null);
            settings[row.gallery] = {...settings[row.gallery], alt: value};
        } else {
            const target = row.key ? block[row.key][row.entry] : block;
            target.image_alt = value;
        }
    }
    return blocks;
}

export function descriptionError(row, value) {
    if (!value) return '';
    if (/[\x00-\x1F\x7F]/.test(value)) return 'Use a single line of text.';
    if (value.length > row.limit || new TextEncoder().encode(value).length > 400) {
        return 'Shorten this description. Some characters use more space.';
    }
    return '';
}

// Only the server knows the effective alternative for a library image. Read
// the sandbox before makeReadOnly replaces unavailable and external photos.
export function renderedDescriptions(doc, rows, edits) {
    const descriptions = new Map();
    for (const row of rows) {
        const block = doc.querySelector('[data-canvas-block="' + row.index + '"]');
        let parent = block;
        if (row.key) {
            parent = block?.querySelector('[data-canvas-entry="' + row.entry + '"]')?.closest('.builder-entry');
        } else if (row.gallery !== undefined) {
            parent = block?.querySelectorAll('.gallery-card')[row.gallery];
        }
        const image = parent?.querySelector('img');
        if (!image?.hasAttribute('alt') || image.src !== new URL(row.path, location.href).href) return null;
        const expected = edits.get(row) ?? row.original;
        if (expected !== undefined && image.alt !== expected) return null;
        descriptions.set(row, image.alt);
    }
    return descriptions;
}
