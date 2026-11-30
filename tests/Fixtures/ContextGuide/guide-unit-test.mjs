import {test} from 'node:test';
import assert from 'node:assert/strict';
import {mountGuide} from './guide.mjs';

// Minimal contract double: intentionally no HTML parser, layout or browser semantics.
function fixture() {
  const doc = {activeElement:null, createElement(tag) {return new Element(tag);}, getElementById(id) {return id === 'title' ? destination : null;}};
  class Element {
    constructor(tag) {this.tag=tag;this.children=[];this.events={};this.ownerDocument=doc;this.hidden=false;}
    set innerHTML(_) {throw new Error('HTML injection is forbidden');}
    setAttribute(key,value) {this[key]=value;}
    addEventListener(event,handler) {this.events[event]=handler;}
    append(...nodes) {for(const node of nodes) {node.parent=this;this.children.push(node);}}
    focus() {doc.activeElement=this;}
    click() {this.events.click?.();}
    remove() {this.parent.children=this.parent.children.filter(node=>node!==this);}
  }
  const destination=new Element('input'),host=new Element('div');
  const values=new Map(), calls=[];
  const preferences={getItem(key) {calls.push(['get',key]);return values.get(key);},setItem(key,value) {calls.push(['set',key,value]);values.set(key,value);},removeItem(key) {calls.push(['remove',key]);values.delete(key);}};
  function mount(id='title-practice', extra={}) {return mountGuide(host,{id,title:'Next step',text:'Write a title',target:'title',preferences,...extra});}
  return {host,doc,destination,values,calls,preferences,mount};
}

test('context keys isolate dismissal; same context restores persisted choice',()=>{
  const f=fixture();let handle=f.mount();f.host.children[0].children[3].click();handle.destroy();
  assert.equal(f.values.get('sitecritter-guide:v1:title-practice'),'dismissed');
  handle=f.mount('other-context');assert.equal(f.host.children[0].hidden,false);handle.destroy();
  f.mount();assert.equal(f.host.children[0].hidden,true);
  assert.ok(f.calls.some(([operation,key])=>operation==='get'&&key==='sitecritter-guide:v1:other-context'));
});
test('dismiss and restore state, focus, storage and explicit local action',()=>{
  const f=fixture();f.mount();const [panel,restore]=f.host.children;const [, ,action,dismiss]=panel.children;
  action.click();assert.equal(f.doc.activeElement,f.destination);
  dismiss.click();assert.equal(panel.hidden,true);assert.equal(restore.hidden,false);assert.equal(f.doc.activeElement,restore);
  restore.click();assert.equal(panel.hidden,false);assert.equal(restore.hidden,true);assert.equal(f.doc.activeElement,dismiss);assert.equal(f.values.size,0);
});
test('storage-denied and absent storage retain usable current-page dismissal',()=>{
  for(const preferences of [undefined,{getItem(){throw Error('denied');},setItem(){throw Error('denied');},removeItem(){throw Error('denied');}}]) {
    const f=fixture();f.mount('title-practice',{preferences});const [panel,restore]=f.host.children;
    assert.equal(panel.hidden,false);panel.children[3].click();assert.equal(panel.hidden,true);restore.click();assert.equal(panel.hidden,false);
  }
});
test('untrusted title and text are assigned as literal text, never parsed HTML',()=>{
  const f=fixture(),payload='<img src=x onerror=alert(1)><script>throw 1</script>';
  f.mount('title-practice',{title:payload,text:payload});const panel=f.host.children[0];
  assert.equal(panel['aria-label'],payload);assert.equal(panel.children[0].textContent,payload);assert.equal(panel.children[1].textContent,payload);
  assert.deepEqual(panel.children.map(node=>node.tag),['h2','p','a','button']);
});
test('invalid context or absent action fails before changing host',()=>{
  const f=fixture();assert.throws(()=>f.mount('bad context'),/Stable guide/);assert.throws(()=>f.mount('valid',{target:'missing'}),/Existing local action/);assert.equal(f.host.children.length,0);
});
test('destroy removes only this guide and restore control',()=>{
  const f=fixture();const first=f.mount(),second=f.mount('second');assert.equal(f.host.children.length,4);first.destroy();assert.equal(f.host.children.length,2);second.destroy();assert.equal(f.host.children.length,0);
});
