import test from 'node:test';import assert from 'node:assert/strict';import fs from 'node:fs';import vm from 'node:vm';
const code=fs.readFileSync(new URL('../../public/assets/article-draft.js',import.meta.url),'utf8');
function fixture(unsaved=false,savePaused=false){const handlers={},windows={},status={textContent:''};const form={dataset:{unsaved:String(unsaved),savePaused:String(savePaused)},addEventListener:(n,f)=>handlers[n]=f};vm.runInNewContext(code,{document:{querySelector:()=>form,getElementById:()=>status},window:{addEventListener:(n,f)=>windows[n]=f}});return {handlers,status,leaving(){let prevented=false;windows.beforeunload({preventDefault(){prevented=true;}});return prevented;}};}
test('edited draft warns before leaving; explicit submit releases guard',()=>{const f=fixture();assert.equal(f.leaving(),false);f.handlers.input();assert.equal(f.leaving(),true);assert.match(f.status.textContent,/unsaved changes/);f.handlers.submit();assert.equal(f.leaving(),false);});
test('failed save retains leave guard and photo selection marks edits',()=>{const f=fixture(true);assert.equal(f.leaving(),true);f.handlers.submit();f.handlers.change();assert.equal(f.leaving(),true);});
test('recovery keeps the leave warning and guides the editor to review saved state',()=>{
    const f=fixture(true,true);
    assert.equal(f.handlers.submit,undefined);
    assert.equal(f.leaving(),true);
    f.handlers.input();
    assert.match(f.status.textContent,/check what was saved/);
    assert.equal(f.leaving(),true);
});
test('other pages are unaffected',()=>vm.runInNewContext(code,{document:{querySelector:()=>null},window:{addEventListener(){throw Error('Unexpected');}}}));
