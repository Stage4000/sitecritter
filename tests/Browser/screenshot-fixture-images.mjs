import assert from 'node:assert/strict';
import { constants, openSync, closeSync, fstatSync, readSync, lstatSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { createHash } from 'node:crypto';

// These are frozen synthetic route-response bytes for layout rendering, not authentication evidence.
export function loadFixtureImages(manifest, directory) {
    const items = manifest.image_assets ?? [];
    assert.ok(Array.isArray(items) && items.length <= 100, 'Bound the synthetic image response map');
    const images = new Map(), files = new Map();
    for (const item of items) {
        const builder = item.status === 'synthetic-builder-image-fixture';
        const builderMatch = builder && item.path?.match(/^\/uploads\/service-[1-9][0-9]*\/[a-f0-9]{24}\.(png|jpg|gif|webp)$/);
        // The approved three-product preview uses a pinned selection. Match
        // the full URL when serving bytes, even if two previews share a photo.
        const catalogPath = item.path?.startsWith('/services/')
            ? item.path.replace(/\?selected%5B0%5D=100&selected%5B1%5D=101&selected%5B2%5D=102&expected_revision=0&fingerprint=[a-f0-9]{64}&selection_q=$/, '')
            : item.path;
        const match = !builder && catalogPath?.match(/^\/(?:store\/[a-f0-9]{32}|services\/[1-9][0-9]*\/store\/publication\/preview)\/media\/([a-f0-9]{64})\.(png|jpg|gif|webp)$/);
        let extension;
        if (builder) {
            assert.equal(item.origin, 'https://platform.example.test', 'Only the exact synthetic Builder image origin is allowed');
            assert.ok(builderMatch && typeof item.sha256 === 'string' && /^[a-f0-9]{64}$/.test(item.sha256), 'Only canonical synthetic Builder photo paths and digests are allowed');
            extension = builderMatch[1];
            assert.equal(item.file, `builder-photo-${item.sha256}.${extension}`);
        } else {
            assert.ok(match && item.sha256 === match[1], 'Only canonical synthetic catalog photo paths are allowed');
            extension = match[2];
            assert.equal(item.file, `catalog-photo-${item.sha256}.${extension}`);
            assert.equal(item.status, 'synthetic-approved-image-fixture');
        }
        const mime = { png: 'image/png', jpg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp' }[extension];
        assert.equal(item.mime, mime);
        const key = builder ? item.origin + item.path : item.path;
        assert.ok(!images.has(key), 'Duplicate synthetic photo route');
        if (!files.has(item.file)) {
            const path = resolve(directory, item.file), info = lstatSync(path);
            assert.ok(info.isFile() && !info.isSymbolicLink() && info.size > 0 && info.size <= 2097152);
            const body = builder ? readBuilderPhoto(path, info) : readFileSync(path);
            assert.equal(createHash('sha256').update(body).digest('hex'), item.sha256, 'Synthetic photo bytes drifted');
            if (builder) assert.equal(imageMime(body), mime, 'Synthetic Builder photo MIME does not match its bytes');
            files.set(item.file, body);
        }
        images.set(key, { body: files.get(item.file), contentType: mime });
    }
    return images;
}

// A Builder upload name is not a content hash. Bind the separately frozen file
// descriptor and at most 2 MiB of actual bytes before admitting its route.
function readBuilderPhoto(path, before) {
    const descriptor = openSync(path, constants.O_RDONLY | constants.O_NOFOLLOW | constants.O_NONBLOCK);
    try {
        const opened = fstatSync(descriptor);
        const same = info => info.isFile() && !info.isSymbolicLink() && info.dev === before.dev && info.ino === before.ino
            && info.size === before.size && info.mtimeMs === before.mtimeMs && info.ctimeMs === before.ctimeMs;
        assert.ok(same(opened), 'Synthetic Builder photo identity changed');
        const buffer = Buffer.allocUnsafe(2097153);
        let count = 0;
        while (count < buffer.length) {
            const read = readSync(descriptor, buffer, count, buffer.length - count, null);
            if (read === 0) break;
            count += read;
        }
        assert.ok(count > 0 && count <= 2097152 && count === before.size, 'Synthetic Builder photo size changed');
        assert.ok(same(fstatSync(descriptor)) && same(lstatSync(path)), 'Synthetic Builder photo identity changed');
        return buffer.subarray(0, count);
    } finally {
        closeSync(descriptor);
    }
}

// Identify the image format from its binary signature, independently of the
// manifest MIME and file suffix. These are fixed synthetic image fixtures.
function imageMime(body) {
    if (body.length >= 24 && body.subarray(0, 8).equals(Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]))
        && body.readUInt32BE(8) === 13 && body.toString('ascii', 12, 16) === 'IHDR'
        && body.readUInt32BE(16) > 0 && body.readUInt32BE(20) > 0) return 'image/png';
    if (body.length >= 4 && body[0] === 255 && body[1] === 216 && body[2] === 255) return 'image/jpeg';
    if (body.length >= 13 && ['GIF87a', 'GIF89a'].includes(body.toString('ascii', 0, 6))
        && body.readUInt16LE(6) > 0 && body.readUInt16LE(8) > 0) return 'image/gif';
    if (body.length >= 20 && body.toString('ascii', 0, 4) === 'RIFF' && body.readUInt32LE(4) === body.length - 8
        && body.toString('ascii', 8, 12) === 'WEBP' && ['VP8 ', 'VP8L', 'VP8X'].includes(body.toString('ascii', 12, 16))) return 'image/webp';
    return null;
}
