import {test} from 'node:test';
import assert from 'node:assert/strict';
import {mkdtempSync,writeFileSync,readFileSync,rmSync,symlinkSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {resolve} from 'node:path';
import {createHash} from 'node:crypto';
import {loadFixtureImages} from './screenshot-owned-images.mjs';
const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=','base64');
const digest=bytes=>createHash('sha256').update(bytes).digest('hex');
function fixture(t,bytes=png){
    const directory=mkdtempSync(resolve(tmpdir(),'sc-owned-photo-'));t.after(()=>rmSync(directory,{recursive:true,force:true}));
    const sha256=digest(bytes),item={status:'synthetic-owned-image-fixture',path:'/services/10/media/1/image',sha256,file:`owned-photo-${sha256}.png`,mime:'image/png'};
    writeFileSync(resolve(directory,item.file),bytes);return{directory,item};
}
test('Owned private previews preserve exact frozen bytes with relative and explicit platform URLs',t=>{
    const{directory,item}=fixture(t);const other={...item,origin:'https://platform.example.test',path:`/uploads/service-10/${'a'.repeat(40)}.png`};
    const images=loadFixtureImages({image_assets:[item,other]},directory);assert.equal(images.size,2);
    assert.deepEqual(images.get(item.path).body,png);assert.deepEqual(images.get(other.origin+other.path).body,png);
    assert.equal(images.get(item.path).contentType,'image/png');assert.equal(loadFixtureImages({},directory).size,0);
});
test('Pinned article photos preserve exact query and reject ambiguous or unbound parameters',t=>{
    const{directory,item}=fixture(t);const path=`/services/10/articles/1/release?preview_release=${'a'.repeat(64)}&photo=${item.sha256}.png&revision=3`;
    for(const suffix of['','&previous='+'b'.repeat(64)])assert.deepEqual(loadFixtureImages({image_assets:[{...item,path:path+suffix}]},directory).get(path+suffix).body,png);
    for(const suffix of['&revision=4','&anything=1','&previous=0','#fragment'])assert.throws(()=>loadFixtureImages({image_assets:[{...item,path:path+suffix}]},directory));
    for(const path of['/services/10/articles/1/release','/services/10/articles/1/release?photo=../secret&revision=3',`https://foreign.example.test${item.path}`,`//foreign.example.test${item.path}`,`${item.path}?token=secret`])assert.throws(()=>loadFixtureImages({image_assets:[{...item,path}]},directory));
});
test('Owned photo metadata refuses traversal, origin aliases, MIME, digest, label and duplicate responses',t=>{
    const{directory,item}=fixture(t);
    for(const change of[{file:'../outside.png'},{origin:'http://platform.example.test'},{origin:'https://foreign.example.test'},{origin:'https://platform.example.test/'},{origin:null},{mime:'text/html'},{sha256:'A'.repeat(64)},{status:'live-customer-photo'},{path:'/uploads/service-10/private.png'}])assert.throws(()=>loadFixtureImages({image_assets:[{...item,...change}]},directory));
    assert.throws(()=>loadFixtureImages({image_assets:[item,item]},directory));
    assert.throws(()=>loadFixtureImages({image_assets:Array(101).fill(item)},directory));
});
test('Original catalog response format is delegated without weakening its path rules',t=>{
    const{directory,item}=fixture(t);const old={...item,status:'synthetic-approved-image-fixture',path:`/store/${'b'.repeat(32)}/media/${item.sha256}.png`,file:`catalog-photo-${item.sha256}.png`};writeFileSync(resolve(directory,old.file),png);
    const images=loadFixtureImages({image_assets:[old,item]},directory);assert.equal(images.size,2);assert.deepEqual(images.get(old.path).body,png);
    assert.throws(()=>loadFixtureImages({image_assets:[{...old,path:'/uploads/private.png'}]},directory));
});
test('Frozen photos reject changed bytes, empty or oversized files and symlinks',t=>{
    const{directory,item}=fixture(t);const path=resolve(directory,item.file);writeFileSync(path,Buffer.from('tampered'));assert.throws(()=>loadFixtureImages({image_assets:[item]},directory));
    writeFileSync(path,Buffer.alloc(0));assert.throws(()=>loadFixtureImages({image_assets:[item]},directory));
    writeFileSync(path,Buffer.alloc(2097153));assert.throws(()=>loadFixtureImages({image_assets:[item]},directory));
    const target=resolve(directory,'target');writeFileSync(target,png);rmSync(path);symlinkSync(target,path);assert.throws(()=>loadFixtureImages({image_assets:[item]},directory));
});
test('An exact two-MiB fixture passes while matching hashes cannot disguise a wrong image format',t=>{
    const bytes=Buffer.concat([png,Buffer.alloc(2097152-png.length)]),good=fixture(t,bytes);assert.equal(loadFixtureImages({image_assets:[good.item]},good.directory).get(good.item.path).body.length,2097152);
    const wrong=fixture(t,Buffer.from('not an image'));assert.throws(()=>loadFixtureImages({image_assets:[wrong.item]},wrong.directory),/signature/);
});

test('Extensionless private Media responses validate actual WebP bytes instead of assuming PNG',t=>{
    const bytes=readFileSync(new URL('../../public/assets/scenes/sitecritter-media-scene-v1-640.webp',import.meta.url));
    const{directory,item}=fixture(t,bytes),webp={...item,file:`owned-photo-${item.sha256}.webp`,mime:'image/webp'};
    writeFileSync(resolve(directory,webp.file),bytes);assert.deepEqual(loadFixtureImages({image_assets:[webp]},directory).get(webp.path).body,bytes);
    assert.throws(()=>loadFixtureImages({image_assets:[{...webp,mime:'image/png'}]},directory));
});
