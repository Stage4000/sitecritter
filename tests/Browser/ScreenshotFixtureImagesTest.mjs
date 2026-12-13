import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, writeFileSync, rmSync, symlinkSync } from 'node:fs';
import { localUiResponse, snapshotUiAssets, supportRead } from './screenshot-local-assets.mjs';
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
test('Private catalog media matches only the exact reviewed selection and fingerprint', t => {
    const { directory, item } = fixture(t);
    const path = '/services/10/store/publication/preview/media/' + sha + '.png';
    const query = '?selected%5B0%5D=100&selected%5B1%5D=101&selected%5B2%5D=102&expected_revision=0&fingerprint=' + 'a'.repeat(64) + '&selection_q=';
    const images = loadFixtureImages({ image_assets: [{ ...item, path: path + query }] }, directory);
    assert.deepEqual(images.get(path + query).body, bytes);
    assert.equal(images.has(path), false);
    assert.equal(images.has(path + query.replace('=100', '=103')), false);
    for (const invalid of [item.path + query, path + query + '&extra=1', path + query.replace('=100', '=103'), path + '?x=1']) {
        assert.throws(() => loadFixtureImages({ image_assets: [{ ...item, path: invalid }] }, directory));
    }
});

test('Local screenshot assets are frozen before navigation and restricted to UI files and resource types', t => {
    const { directory } = fixture(t);
    for (const folder of ['assets/builder-demos', 'assets/scenes', 'support']) {
        mkdirSync(resolve(directory, 'public', folder), {recursive: true});
    }
    const script = resolve(directory, 'public/support/inbox.js');
    writeFileSync(script, 'initial');
    writeFileSync(resolve(directory, 'public/assets/builder-demos/studio-hero.webp'), bytes);
    writeFileSync(resolve(directory, 'public/support/index.php'), 'unavailable');
    symlinkSync(script, resolve(directory, 'public/assets/linked.js'));
    const assets = snapshotUiAssets(directory);
    writeFileSync(script, 'changed');
    const origin = 'http://screenshots.invalid';
    const lookup = (path, type = 'script') => localUiResponse(assets, origin, new URL(path, origin), type);
    assert.equal(lookup('/support/inbox.js?v=2').body.toString(), 'initial');
    assert.equal(lookup('/support/inbox.js', 'document'), null);
    assert.equal(lookup('/support/index.php'), null);
    assert.equal(lookup('/assets/linked.js'), null);
    assert.equal(lookup('https://platform.example.test/support/inbox.js'), null);
    const demo = '/assets/builder-demos/studio-hero.webp';
    assert.deepEqual(lookup('https://platform.example.test' + demo, 'image').body, bytes);
    assert.equal(lookup('https://other.invalid' + demo, 'image'), null);
});

test('Screenshot support reads are limited to the intended panel, role and exact read URL', () => {
    const origin = 'http://screenshots.invalid';
    const admin = {role: 'admin', view: 'admin/support-inbox'};
    const customer = {role: 'customer', view: 'customer/builder-support-widget'};
    const read = (path, method = 'GET') => ({
        url: () => origin + path, method: () => method, resourceType: () => 'fetch',
    });
    const inbox = '/support-api.php?action=workspaces&workspace=0';
    const widget = '/services/10/builder/support';
    assert.deepEqual(supportRead(admin, read(inbox), origin).workspaces, []);
    assert.deepEqual(supportRead(customer, read(widget), origin).choices, []);
    for (const [entry, path, other] of [[admin, inbox, customer], [customer, widget, admin]]) {
        assert.equal(supportRead(other, read(path), origin), null);
        assert.equal(supportRead({...entry, role: other.role}, read(path), origin), null);
        assert.equal(supportRead(entry, read(path + '&extra=1'), origin), null);
        assert.equal(supportRead(entry, read(path, 'POST'), origin), null);
        assert.equal(supportRead(entry, read(path), 'https://other.invalid'), null);
    }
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

function builderFixture(t, extension = 'png', body = bytes) {
    const { directory } = fixture(t);
    const digest = createHash('sha256').update(body).digest('hex');
    const item = { path: `/uploads/service-10/${'a'.repeat(24)}.${extension}`,
        file: `builder-photo-${digest}.${extension}`, sha256: digest,
        mime: { png: 'image/png', jpg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp' }[extension],
        status: 'synthetic-builder-image-fixture', origin: 'https://platform.example.test' };
    writeFileSync(resolve(directory, item.file), body);
    return { directory, item };
}

test('Builder upload names bind independent frozen photo hashes alongside unchanged catalog paths', t => {
    const { directory, item } = fixture(t);
    const builder = { path: `/uploads/service-10/${'a'.repeat(24)}.png`, file: `builder-photo-${sha}.png`,
        sha256: sha, mime: 'image/png', status: 'synthetic-builder-image-fixture', origin: 'https://platform.example.test' };
    writeFileSync(resolve(directory, builder.file), bytes);
    const second = { ...builder, path: `/uploads/service-21/${'b'.repeat(24)}.png` };
    const images = loadFixtureImages({ image_assets: [item, builder, second] }, directory);
    assert.equal(images.size, 3);
    assert.equal(images.has(builder.path), false, 'Absolute Builder media cannot masquerade as a capture-origin path');
    assert.equal(images.has(item.path), true, 'Catalog keys remain canonical paths');
    assert.deepEqual(images.get(builder.origin + builder.path), { body: bytes, contentType: 'image/png' });
    assert.equal(images.get(second.origin + second.path).body, images.get(builder.origin + builder.path).body, 'One frozen body may serve distinct synthetic routes');
    assert.deepEqual(images.get(item.path).body, bytes);
});

test('Builder photo MIME is checked against actual PNG JPEG GIF and WebP bytes', t => {
    // Tiny real encoded fixtures; no image provider or native adapter is used.
    const formats = {
        png: bytes,
        jpg: Buffer.from('/9j/4AAQSkZJRgABAQEAYABgAAD//gA+Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBkZWZhdWx0IHF1YWxpdHkK/9sAQwAIBgYHBgUIBwcHCQkICgwUDQwLCwwZEhMPFB0aHx4dGhwcICQuJyAiLCMcHCg3KSwwMTQ0NB8nOT04MjwuMzQy/9sAQwEJCQkMCwwYDQ0YMiEcITIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIy/8AAEQgAAQABAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A87ooorvPLP/Z', 'base64'),
        gif: Buffer.from('R0lGODdhAQABAIAAABxGXAAAACwAAAAAAQABAAACAkQBADs=', 'base64'),
        webp: Buffer.from('UklGRjIAAABXRUJQVlA4ICYAAACQAQCdASoBAAEAAUAmJYgCdLoAA5gA/vdZL4tikPQ/43m81qxAAA==', 'base64'),
    };
    for (const [extension, body] of Object.entries(formats)) {
        const { directory, item } = builderFixture(t, extension, body);
        const response = loadFixtureImages({ image_assets: [item] }, directory).get(item.origin + item.path);
        assert.deepEqual(response.body, body); assert.equal(response.contentType, item.mime);
    }
});

test('Builder image admission refuses path aliases foreign discriminators filenames MIME and duplicate routes', t => {
    const { directory, item } = builderFixture(t);
    for (const path of ['/uploads/private.png', `/uploads/service-0/${'a'.repeat(24)}.png`,
        `/uploads/service-010/${'a'.repeat(24)}.png`, `/uploads/service-10/${'a'.repeat(23)}.png`,
        `/uploads/service-10/${'A'.repeat(24)}.png`, `/uploads/service-10/${'a'.repeat(24)}.jpeg`,
        `/uploads/service-10/${'a'.repeat(24)}.png?x=1`, `/uploads/service-10/../${'a'.repeat(24)}.png`,
        `https://platform.example.test${item.path}`]) {
        assert.throws(() => loadFixtureImages({ image_assets: [{ ...item, path }] }, directory));
    }
    for (const replacement of [{ file: '../outside.png' }, { file: `catalog-photo-${sha}.png` },
        { status: 'synthetic-approved-image-fixture' }, { status: 'live-builder-image' }, { mime: 'text/html' },
        { sha256: '0'.repeat(64) }, { sha256: sha.toUpperCase() }]) {
        assert.throws(() => loadFixtureImages({ image_assets: [{ ...item, ...replacement }] }, directory));
    }
    assert.throws(() => loadFixtureImages({ image_assets: [item, item] }, directory), /Duplicate/);
    assert.throws(() => loadFixtureImages({ image_assets: Array(101).fill(item) }, directory), /Bound/);
    const catalog = { ...item, path: `/store/${'a'.repeat(32)}/media/${sha}.png` };
    assert.throws(() => loadFixtureImages({ image_assets: [catalog] }, directory), /canonical synthetic Builder/);
});

test('Builder MIME cannot be forged by matching a manifest hash and suffix to nonmatching bytes', t => {
    for (const body of [Buffer.from('<html>Not an image</html>'), Buffer.from('RIFFwrong-sizeWEBPVP8 '), Buffer.from([137, 80, 78, 71, 13, 10, 26, 10])]) {
        const { directory, item } = builderFixture(t, 'png', body);
        assert.throws(() => loadFixtureImages({ image_assets: [item] }, directory), /MIME/);
    }
    const { directory, item } = builderFixture(t, 'jpg', bytes);
    assert.throws(() => loadFixtureImages({ image_assets: [item] }, directory), /MIME/);
    const own = builderFixture(t);writeFileSync(resolve(own.directory, own.item.file), Buffer.from('altered'));
    assert.throws(() => loadFixtureImages({ image_assets: [own.item] }, own.directory), /bytes drifted/);
});

test('Builder photos enforce the exact 2MiB bound and refuse empty files and symbolic links', t => {
    const maximum = Buffer.concat([bytes, Buffer.alloc(2097152 - bytes.length)]);
    const valid = builderFixture(t, 'png', maximum);
    assert.equal(loadFixtureImages({ image_assets: [valid.item] }, valid.directory).get(valid.item.origin + valid.item.path).body.length, 2097152);
    for (const body of [Buffer.alloc(0), Buffer.concat([maximum, Buffer.from([0])])]) {
        const { directory, item } = builderFixture(t, 'png', body);
        assert.throws(() => loadFixtureImages({ image_assets: [item] }, directory));
    }
    const { directory, item } = builderFixture(t), original = resolve(directory, item.file), target = resolve(directory, 'builder-target');
    rmSync(original);writeFileSync(target, bytes);symlinkSync(target, original);
    assert.throws(() => loadFixtureImages({ image_assets: [item] }, directory));
});


test('Builder image origin requires the exact synthetic HTTPS host without aliases or URL suffixes', t => {
    const { directory, item } = builderFixture(t);
    const missing = { ...item };delete missing.origin;
    assert.throws(() => loadFixtureImages({ image_assets: [missing] }, directory), /exact synthetic Builder image origin/);
    for (const origin of [null, '', 'http://platform.example.test', 'https://foreign.example.test',
        'https://user@platform.example.test', 'https://user:password@platform.example.test',
        'https://platform.example.test/', 'https://platform.example.test/uploads', 'https://platform.example.test:443',
        'https://platform.example.test?x=1', 'https://platform.example.test#fragment', 'https://PLATFORM.example.test']) {
        assert.throws(() => loadFixtureImages({ image_assets: [{ ...item, origin }] }, directory), /exact synthetic Builder image origin/);
    }
    const images = loadFixtureImages({ image_assets: [item] }, directory);
    assert.deepEqual(images.get(`https://platform.example.test${item.path}`), { body: bytes, contentType: 'image/png' });
    assert.equal(images.get(`https://foreign.example.test${item.path}`), undefined);
    assert.equal(images.get(item.path), undefined);
});
