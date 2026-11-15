import test from 'node:test';import assert from 'node:assert/strict';import fs from 'node:fs';import vm from 'node:vm';
const code=fs.readFileSync(new URL('../../public/assets/article-draft.js',import.meta.url),'utf8');
function fixture(unsaved=false,savePaused=false,controls=[{tagName:'INPUT',value:'Saved',defaultValue:'Saved'}]) {
    const handlers={}, windows={}, status={textContent:''};
    const form={dataset:{unsaved:String(unsaved),savePaused:String(savePaused)},
        querySelectorAll:()=>controls, addEventListener:(name,fn)=>handlers[name]=fn};
    vm.runInNewContext(code,{document:{querySelector:()=>form,getElementById:()=>status},window:{addEventListener:(name,fn)=>windows[name]=fn}});
    return {handlers,status,controls,restored:()=>windows.pageshow(),leaving(){
        let prevented=false; windows.beforeunload({preventDefault(){prevented=true;}}); return prevented;
    }};
}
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

test('history restoration re-arms protection after submit and leaves an ordinary save unblocked',()=>{
    const f=fixture(); f.controls[0].value='Restored edit'; f.handlers.input(); f.handlers.submit();
    assert.equal(f.leaving(),false); f.restored(); assert.equal(f.leaving(),true);
    assert.match(f.status.textContent,/restored edits.*latest saved draft/);
    f.handlers.submit(); assert.equal(f.leaving(),false);
});
test('fresh clean forms and saved selected photos do not receive a false warning',()=>{
    const f=fixture(false,false,[{tagName:'SELECT',value:'2',options:[{value:'',defaultSelected:false},{value:'2',defaultSelected:true}]}]);
    f.restored(); assert.equal(f.leaving(),false);
    f.controls[0].value=''; f.restored(); assert.equal(f.leaving(),true);
});
test('a reloaded document also detects history-restored values without input events',()=>{
    const f=fixture(); f.controls[0].value='Restored without input'; f.restored(); assert.equal(f.leaving(),true);
});
