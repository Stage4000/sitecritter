// A device photo can be larger than the existing Media limit. This path is
// opt-in and local. Only a finished JPEG under the limit can reach the picker.
export const uploadLimit = 2 * 1024 * 1024;
export const photoLimit = 16 * 1024 * 1024;
const unreadable = 'Could not read this photo. Choose another JPG or export it at a smaller size.';

function checkSize(width, height) {
    if (!width || !height) throw new Error(unreadable);
    if (width * height > 28000000 || Math.max(width, height) > 10000) {
        throw new Error('This photo is too large to prepare here. Export a smaller JPG and try again.');
    }
}

// Bound the decode before allocating a bitmap. Skip length-prefixed metadata,
// including EXIF thumbnails. The browser handles orientation and decoding.
async function checkHeader(file) {
    const data = new DataView(await file.slice(0, 512 * 1024).arrayBuffer());
    if (data.byteLength < 4 || data.getUint16(0) !== 0xffd8) throw new Error(unreadable);
    let offset = 2;
    while (offset + 4 <= data.byteLength && data.getUint8(offset) === 0xff) {
        while (offset < data.byteLength && data.getUint8(offset) === 0xff) offset++;
        if (offset + 3 > data.byteLength) break;
        const marker = data.getUint8(offset++);
        const size = data.getUint16(offset);
        if (size < 2 || offset + size > data.byteLength || marker === 0xda || marker === 0xd9) break;
        if (marker === 0xc0 || marker === 0xc1 || marker === 0xc2) {
            if (size < 8) break;
            return checkSize(data.getUint16(offset + 5), data.getUint16(offset + 3));
        }
        offset += size;
    }
    throw new Error(unreadable);
}

export async function makePhotoCopy(file, longest, signal) {
    if (file.type !== 'image/jpeg' || file.size > photoLimit || ![1600, 2400].includes(longest)) {
        throw new Error(unreadable);
    }
    await checkHeader(file);
    signal.throwIfAborted();
    const canvas = document.createElement('canvas');
    let bitmap;
    try {
        bitmap = await createImageBitmap(file, {imageOrientation: 'from-image'});
        signal.throwIfAborted();
        const {width, height} = bitmap;
        checkSize(width, height);
        const scale = Math.min(1, longest / Math.max(width, height));
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        const context = canvas.getContext('2d', {alpha: false});
        context.imageSmoothingQuality = 'high';
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();
        bitmap = null;
        // Try the sharpest copy first. Do not keep lowering the quality to
        // force a fit. Let the owner choose the smaller dimensions instead.
        for (const quality of [.94, .89, .84]) {
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality));
            signal.throwIfAborted();
            if (!blob?.size || blob.type !== 'image/jpeg') throw new Error(unreadable);
            if (blob.size <= uploadLimit) {
                const name = file.name.replace(/\.[^.]*$/, '').slice(0, 60).trim() || 'photo';
                return {
                    file: new File([blob], name + '-web.jpg', {type: blob.type}),
                    width: canvas.width, height: canvas.height,
                };
            }
        }
        return null;
    } catch {
        throw new Error(unreadable);
    } finally {
        bitmap?.close();
        canvas.width = canvas.height = 0;
    }
}
