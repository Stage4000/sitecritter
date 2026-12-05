import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';

const hash=value=>createHash('sha256').update(value,'utf8').digest('hex');

/** Restore exact service HTML; no stylesheet or markup is synthesized for tests. */
export function fixtureDocumentReader(styles){
 assert.ok(styles&&typeof styles==='object'&&!Array.isArray(styles));
 for(const [key,css] of Object.entries(styles)){
  assert.equal(typeof css,'string');
  assert.equal(hash(css),key,'fixture stylesheet bytes match their PHP identity');
 }
 return document=>{
  assert.ok(Array.isArray(document.parts));
  const html=document.parts.map(part=>{
   if(typeof part==='string')return part;
   assert.deepEqual(Object.keys(part),['style']);
   assert.ok(Object.hasOwn(styles,part.style),'fixture stylesheet exists');
   return styles[part.style];
  }).join('');
  assert.equal(hash(html),document.sha256,'rendered document is byte-identical to actual service output');
  return html;
 };
}
