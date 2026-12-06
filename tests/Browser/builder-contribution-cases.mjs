import assert from 'node:assert/strict';
import {readFileSync,readdirSync,mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {test} from 'node:test';

const root=fileURLToPath(new URL('../..',import.meta.url));
const book=JSON.parse(readFileSync(resolve(root,'config/builder-compositions.json'),'utf8'));
const ids=new Set(readdirSync(resolve(root,'config/builder-contributions')).filter(f=>f.endsWith('.json')).flatMap(f=>JSON.parse(readFileSync(resolve(root,'config/builder-contributions',f),'utf8')).designs.map(d=>d.id)));
const candidates=book.designs.filter(d=>ids.has(d.id));

export function registerBuilderContributionTests({environment,origin,builder,keyboard,tabTo,shot}){
 async function insert(e,design){
  const kit=book.kits[design.kit];
  await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
  const search=e.page.locator('[data-palette-search]');
  await tabTo(e.page,search);
  await search.fill('');
  await search.pressSequentially(kit[1]);
  await search.press('Enter');
  assert.equal(e.posts.length,0,'search never submits the draft');
  const title=kit[1]+' · '+design.rhythm;
  const choice=e.page.locator('.studio-preset').filter({has:e.page.getByText(title,{exact:true})});
  assert.equal(await choice.count(),1,'one authored entry per stable composition: '+design.id);
  assert.deepEqual(await choice.locator('.studio-composition-row').evaluateAll(rows=>rows.map(row=>row.children.length)),design.rows.map(row=>row.length));
  await keyboard(e.page,choice);
  const stack=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
  assert.equal(stack.at(-1).style.layout,design.id);
  assert.equal(stack.at(-1).heading,kit[2]);
  const block=e.page.locator('.studio-card').last();
  if(kit[3]==='features'){
   const editor=block.getByLabel('Bullet points, one per line (up to 12)',{exact:true});
   assert.equal((await editor.inputValue()).split('\n').length,design.rows.flat().length,'every feature remains in the editable list');
  } else assert.ok(await block.locator('input,textarea').count()>=design.rows.flat().length*2,'every structured pair has editable controls');
  return stack;
 }
 test('handcrafted catalog additions support native keyboard search insertion and undo without saves',async t=>{
  const e=await environment(t,768,'light',true);
  await e.page.goto(origin+builder+'/pages/'+e.ready.contact);
  await e.page.locator('#block-studio').waitFor({state:'visible'});
  const before=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
  for(const design of candidates){
   const stack=await insert(e,design);
   assert.deepEqual(stack.slice(0,-1),before,'unrelated draft blocks survive '+design.id);
   await keyboard(e.page,e.page.getByRole('button',{name:'Undo block change',exact:true}));
   assert.deepEqual(JSON.parse(await e.page.locator('[data-stack-input]').inputValue()),before);
  }
  assert.equal(e.posts.length,0);
  await shot(e,'authored-catalog-keyboard');
  t.diagnostic('Keyboard searched, inserted, edited controls present and undid '+candidates.length+' real authored additions; no POST requests.');
 });
 test('handcrafted mixed-industry page survives editor saved preview and isolated checked release at all required widths',async t=>{
  const e=await environment(t,1200,'light',true);
  await e.page.goto(origin+builder+'/pages/'+e.ready.contact);
  await e.page.locator('#block-studio').waitFor({state:'visible'});
  const original=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
  assert.ok(original.some(b=>!b.style?.layout?.startsWith('composition-')),'ordinary default content shares the page');
  const selected=['cards','faq','features'].map(type=>candidates.find(d=>book.kits[d.kit][3]===type));
  assert.equal(new Set(selected.map(d=>book.kits[d.kit][0])).size,3,'real mixed industry choices');
  for(const design of selected)await insert(e,design);
  const exact=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
  assert.deepEqual(exact.slice(0,original.length),original);
  const saving=e.page.waitForResponse(r=>r.url()===origin+builder+'/pages/'+e.ready.contact&&r.request().method()==='POST');
  await keyboard(e.page,e.page.locator('#builder-save-button'));
  assert.equal((await saving).status(),200);
  await e.page.getByText(/Draft saved/).first().waitFor();
  await keyboard(e.page,e.page.getByRole('link',{name:'3. Saved preview',exact:true}));
  await keyboard(e.page,e.page.getByRole('button',{name:'Refresh preview',exact:true}));
  const preview=e.page.frameLocator('iframe[title="Page preview"]');
  for(const d of selected)await preview.getByRole('heading',{name:book.kits[d.kit][2],exact:true}).waitFor();
  assert.equal((await e.fixture({path:builder+'/sections'})).state.releases,0,'saved editor preview does not publish');
  const saved=await e.fixture({path:builder+'/pages/'+e.ready.contact+'/preview'});
  assert.equal(saved.status,200);
  // All writes below target only the existing disposable SQLite fixture; no live backend or listener.
  await e.page.goto(origin+builder+'/releases');
  const approval=e.page.getByRole('checkbox',{name:'I approve selecting this reviewed release.',exact:true});
  await tabTo(e.page,approval,false);await e.page.keyboard.press('Space');
  await keyboard(e.page,e.page.getByRole('button',{name:'Publish checked release',exact:true}));
  await e.page.getByRole('status').first().waitFor();
  const checked=await e.fixture({public:true,path:'/contact/',method:'GET'});
  assert.equal(checked.status,200);
  assert.equal(checked.state.releases,1);
  const display=await e.context.newPage();
  const report={ids:selected.map(d=>d.id),industries:selected.map(d=>book.kits[d.kit][0]),ordinaryBlocks:original.length,widths:[]};
  for(const width of [320,768,1200]){
   await display.setViewportSize({width,height:900});
   for(const [kind,html] of [['saved',saved.body],['checked',checked.body]]){
    await display.setContent(html);
    for(const d of selected){
     assert.equal(await display.locator('[data-builder-block][data-layout="'+d.id+'"] [data-builder-composition]').count(),1);
     await display.getByRole('heading',{name:book.kits[d.kit][2],exact:true}).waitFor();
    }
    assert.equal(await display.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,kind+' fits '+width);
    if(process.env.BUILDER_CONTRIBUTION_EVIDENCE){
     mkdirSync(process.env.BUILDER_CONTRIBUTION_EVIDENCE,{recursive:true});
     await display.screenshot({path:resolve(process.env.BUILDER_CONTRIBUTION_EVIDENCE,`mixed-${kind}-${width}.png`),fullPage:true});
     if(width===1200)writeFileSync(resolve(process.env.BUILDER_CONTRIBUTION_EVIDENCE,`mixed-${kind}.html`),html);
    }
   }
   report.widths.push({width,savedPreview:true,checkedOutput:true,noOverflow:true});
  }
  await display.close();
  if(process.env.BUILDER_CONTRIBUTION_EVIDENCE)writeFileSync(resolve(process.env.BUILDER_CONTRIBUTION_EVIDENCE,'mixed-editor-audit.json'),JSON.stringify(report,null,2)+'\n');
  t.diagnostic(JSON.stringify(report));
 });
}
