import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, rmSync, symlinkSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { resolve } from 'node:path';
import { createHash } from 'node:crypto';
import { loadFixtureImages } from './screenshot-fixture-images.mjs';

const bytes = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64');
const sha = createHash('sha256').update(bytes).digest('hex');
function fixture(t) {
    const directory = mkdtempSync(resolve(tmpdir(), 'catalog-image-proof-'));
    t.after(() => rmSync(directory, { recursive: true, force: true }));
    const item = { path: `/store/${'a'.repeat(32)}/media/${sha}.png`, file: `catalog-photo-${sha}.png`,
        sha256: sha, mime: 'image/png', status: 'synthetic-approved-image-fixture' };
    writeFileSync(resolve(directory, item.file), bytes);
    return { directory, item };
}
test('Frozen synthetic image responses preserve real bytes across private and public layout paths', t => {
    const { directory, item } = fixture(t);
    const privateItem = { ...item, path: `/services/10/store/publication/preview/media/${sha}.png` };
    const images = loadFixtureImages({ image_assets: [item, privateItem] }, directory);
    assert.equal(images.size, 2);
    assert.deepEqual(images.get(item.path).body, bytes);
    assert.equal(images.get(privateItem.path).contentType, 'image/png');
    assert.equal(loadFixtureImages({}, directory).size, 0);
});
test('Image proofs refuse untrusted paths, labels, MIME, duplicate routes and modified bytes', t => {
    const { directory, item } = fixture(t);
    for (const replacement of [{ file: '../outside.png' }, { path: '/uploads/private.png' }, { mime: 'text/html' },
        { status: 'live-approved' }, { sha256: '0'.repeat(64) }]) {
        assert.throws(() => loadFixtureImages({ image_assets: [{ ...item, ...replacement }] }, directory));
    }
    assert.throws(() => loadFixtureImages({ image_assets: [item, item] }, directory));
    writeFileSync(resolve(directory, item.file), Buffer.from('altered'));
    assert.throws(() => loadFixtureImages({ image_assets: [item] }, directory), /bytes drifted/);
});
test('A photo fixture cannot read through a symbolic link even when its expected digest is known', t => {
    const { directory, item } = fixture(t);
    const original = resolve(directory, item.file), target = resolve(directory, 'untrusted-target');
    rmSync(original);writeFileSync(target, bytes);symlinkSync(target, original);
    assert.throws(() => loadFixtureImages({ image_assets: [item] }, directory));
});
