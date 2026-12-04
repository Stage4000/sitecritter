import assert from 'node:assert/strict';
import { lstatSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { createHash } from 'node:crypto';

// These are frozen synthetic route-response bytes for layout rendering, not authentication evidence.
export function loadFixtureImages(manifest, directory) {
    const items = manifest.image_assets ?? [];
    assert.ok(Array.isArray(items) && items.length <= 100, 'Bound the synthetic image response map');
    const images = new Map(), files = new Map();
    for (const item of items) {
        const match = item.path?.match(/^\/(?:store\/[a-f0-9]{32}|services\/[1-9][0-9]*\/store\/publication\/preview)\/media\/([a-f0-9]{64})\.(png|jpg|gif|webp)$/);
        assert.ok(match && item.sha256 === match[1], 'Only canonical synthetic catalog photo paths are allowed');
        assert.equal(item.file, `catalog-photo-${item.sha256}.${match[2]}`);
        assert.equal(item.status, 'synthetic-approved-image-fixture');
        const mime = { png: 'image/png', jpg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp' }[match[2]];
        assert.equal(item.mime, mime);
        assert.ok(!images.has(item.path), 'Duplicate synthetic photo route');
        if (!files.has(item.file)) {
            const path = resolve(directory, item.file), info = lstatSync(path);
            assert.ok(info.isFile() && !info.isSymbolicLink() && info.size > 0 && info.size <= 2097152);
            const body = readFileSync(path);
            assert.equal(createHash('sha256').update(body).digest('hex'), item.sha256, 'Synthetic photo bytes drifted');
            files.set(item.file, body);
        }
        images.set(item.path, { body: files.get(item.file), contentType: mime });
    }
    return images;
}
