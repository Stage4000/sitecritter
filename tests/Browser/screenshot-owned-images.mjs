import assert from 'node:assert/strict';
import {constants,openSync,closeSync,fstatSync,lstatSync,readSync} from 'node:fs';
import {resolve} from 'node:path';
import {createHash} from 'node:crypto';
import {loadFixtureImages as loadExistingImages} from './screenshot-fixture-images.mjs';

// Frozen synthetic controller responses only; never fetch or discover an image.
export function loadFixtureImages(manifest,directory){
    const items=manifest.image_assets??[];
    assert.ok(Array.isArray(items)&&items.length<=100,'Bound the complete synthetic response map');
    const owned=items.filter(item=>item.status==='synthetic-owned-image-fixture');
    const images=loadExistingImages({...manifest,image_assets:items.filter(item=>item.status!=='synthetic-owned-image-fixture')},directory);
    const files=new Map();
    for(const item of owned){
        const extension=imageExtension(item.path,item.mime);
        assert.match(item.sha256??'',/^[a-f0-9]{64}$/,'Require an independent image digest');
        assert.equal(item.file,`owned-photo-${item.sha256}.${extension}`);
        const mime={png:'image/png',jpg:'image/jpeg',gif:'image/gif',webp:'image/webp'}[extension];
        assert.equal(item.mime,mime);
        if(Object.hasOwn(item,'origin'))assert.equal(item.origin,'https://platform.example.test','Only the explicit synthetic platform origin is allowed');
        const key=(item.origin??'')+item.path;
        assert.ok(!images.has(key),'Duplicate frozen image response');
        if(!files.has(item.file)){
            const bytes=readBounded(resolve(directory,item.file));
            assert.equal(createHash('sha256').update(bytes).digest('hex'),item.sha256,'Frozen image bytes changed');
            assert.equal(sniffMime(bytes),mime,'Image signature and declared format differ');
            files.set(item.file,bytes);
        }
        images.set(key,{body:files.get(item.file),contentType:mime});
    }
    return images;
}

function imageExtension(path,mime){
    assert.equal(typeof path,'string');
    if(/^\/services\/[1-9][0-9]*\/media\/[1-9][0-9]*\/image$/.test(path)){
        const extension={'image/png':'png','image/jpeg':'jpg','image/gif':'gif','image/webp':'webp'}[mime];
        assert.ok(extension,'Require a supported private image MIME');return extension;
    }
    const upload=path.match(/^\/uploads\/service-[1-9][0-9]*\/[a-f0-9]{40}\.(png|jpg|gif|webp)$/);
    if(upload)return upload[1];
    const url=new URL(path,'https://owned-fixtures.invalid');
    assert.equal(url.origin,'https://owned-fixtures.invalid');
    assert.equal(url.hash,'');
    assert.match(url.pathname,/^\/services\/[1-9][0-9]*\/articles\/[1-9][0-9]*\/release$/);
    const keys=[...url.searchParams.keys()];
    assert.equal(new Set(keys).size,keys.length,'Duplicate image query fields');
    assert.deepEqual(keys.sort(),url.searchParams.has('previous')?['photo','preview_release','previous','revision']:['photo','preview_release','revision']);
    assert.match(url.searchParams.get('preview_release')??'',/^[a-f0-9]{64}$/);
    assert.match(url.searchParams.get('revision')??'',/^[1-9][0-9]*$/);
    if(url.searchParams.has('previous'))assert.match(url.searchParams.get('previous'),/^[a-f0-9]{64}$/);
    const photo=url.searchParams.get('photo')?.match(/^[a-f0-9]{64}\.(png|jpg|gif|webp)$/);
    assert.ok(photo,'Require an exact pinned image filename');
    return photo[1];
}

function readBounded(path){
    const before=lstatSync(path);
    assert.ok(before.isFile()&&!before.isSymbolicLink()&&before.size>0&&before.size<=2097152,'Require an owned bounded regular file');
    const descriptor=openSync(path,constants.O_RDONLY|constants.O_NOFOLLOW|constants.O_NONBLOCK);
    try{
        const same=info=>info.isFile()&&info.dev===before.dev&&info.ino===before.ino&&info.size===before.size&&info.mtimeMs===before.mtimeMs&&info.ctimeMs===before.ctimeMs;
        assert.ok(same(fstatSync(descriptor)),'Image identity changed before reading');
        const buffer=Buffer.allocUnsafe(2097153);let length=0;
        while(length<buffer.length){const n=readSync(descriptor,buffer,length,buffer.length-length,null);if(n===0)break;length+=n;}
        assert.ok(length===before.size&&length>0&&length<=2097152,'Image size changed while reading');
        assert.ok(same(fstatSync(descriptor))&&same(lstatSync(path)),'Image identity changed while reading');
        return buffer.subarray(0,length);
    }finally{closeSync(descriptor);}
}

function sniffMime(bytes){
    if(bytes.length>=24&&bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10]))&&bytes.toString('ascii',12,16)==='IHDR')return 'image/png';
    if(bytes.length>=4&&bytes[0]===255&&bytes[1]===216&&bytes[2]===255)return 'image/jpeg';
    if(bytes.length>=13&&['GIF87a','GIF89a'].includes(bytes.toString('ascii',0,6)))return 'image/gif';
    if(bytes.length>=20&&bytes.toString('ascii',0,4)==='RIFF'&&bytes.readUInt32LE(4)===bytes.length-8&&bytes.toString('ascii',8,12)==='WEBP'&&['VP8 ','VP8L','VP8X'].includes(bytes.toString('ascii',12,16)))return 'image/webp';
    return null;
}
