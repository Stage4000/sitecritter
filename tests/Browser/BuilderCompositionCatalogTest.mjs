import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {readFileSync,readdirSync,writeFileSync,mkdirSync,mkdtempSync,rmSync} from 'node:fs';
import {resolve} from 'node:path';
import {tmpdir} from 'node:os';

const root=fileURLToPath(new URL('../../',import.meta.url));
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
 ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

test('all authored structured block compositions parse and render in saved preview and checked output at three widths',async t=>{
 const source=readFileSync(resolve(root,'config/builder-compositions.json'),'utf8');
 const rebuilt=execFileSync(process.execPath,[resolve(root,'bin/build-builder-compositions.mjs')],{encoding:'utf8'});
 assert.equal(rebuilt,source,'the catalog must regenerate exactly');
 const {designs,kits}=JSON.parse(source);
 const baseline=JSON.parse(execFileSync(process.execPath,[resolve(root,'bin/build-builder-compositions.mjs'),'--baseline-only'],{encoding:'utf8'}));
 const contributions=readdirSync(resolve(root,'config/builder-contributions')).filter(f=>f.endsWith('.json')).sort().flatMap(f=>JSON.parse(readFileSync(resolve(root,'config/builder-contributions',f),'utf8')).designs);
 assert.deepEqual(designs.slice(0,baseline.designs.length),baseline.designs,'Critter baseline must be retained exactly');
 assert.deepEqual(kits.slice(0,baseline.kits.length),baseline.kits,'Critter sample content must be retained exactly');
 assert.equal(designs.length,baseline.designs.length+contributions.length);
 assert.equal(new Set(designs.map(d=>d.id)).size,designs.length);
 const auditDirectory=mkdtempSync(resolve(tmpdir(),'builder-contribution-audit-'));
 try {
  const baselinePath=resolve(auditDirectory,'baseline.json'),output=resolve(auditDirectory,'catalog.json');
  writeFileSync(baselinePath,JSON.stringify(baseline)+'\n');
  const fragments=readdirSync(resolve(root,'config/builder-contributions')).filter(f=>f.endsWith('.json')).sort().flatMap(f=>['--fragment',resolve(root,'config/builder-contributions',f)]);
  execFileSync(process.env.PYTHON_BINARY||'python3',[resolve(root,'bin/compose-builder-contributions.py'),'--baseline',baselinePath,...fragments,'--output',output,'--report',resolve(auditDirectory,'audit.json')],{cwd:root});
  assert.equal(readFileSync(output,'utf8'),source,'strict identity/reflection/content audit must agree with the generated source');
 } finally {rmSync(auditDirectory,{recursive:true,force:true});}

 const php=`
  require 'tests/bootstrap.php';
  require 'tests/Support/BuilderSectionLibraryFixture.php';
  $fixture=new Tests\\Support\\BuilderSectionLibraryFixture();
  try {
   $builder=$fixture->app->builder();
   $book=App\\Services\\BuilderCompositionCatalog::snapshot();
   $id=$fixture->source->source->homePageId;
   $records=[];
   foreach ($book['designs'] as $d) {
    [$industry,$name,$heading,$type,$source]=$book['kits'][$d['kit']];
    $items=array_slice($source,0,count(array_merge(...$d['rows'])));
    $record=['type'=>$type,'heading'=>$heading,'style'=>['layout'=>$d['id']]];
    $map=static fn($keys)=>array_map(static fn($item)=>array_combine($keys,$item),$items);
    switch($type){
     case 'cards':$record['items']=$map(['heading','body']);break;
     case 'process':$record['steps']=$map(['heading','body']);break;
     case 'facts':$record['facts']=$map(['value','label']);break;
     case 'faq':$record['entries']=$map(['question','answer']);break;
     case 'features':$record['items']=array_map(static fn($item)=>implode(': ',$item),$items);break;
     default:throw new RuntimeException('Unexpected kit type');
    }
    $records[]=$record;
   }
   $pages=[];
   $ordinary=['type'=>'content','heading'=>'Independent workshop notes','body'=>'Bring your measurements and discuss the next step.'];
   $ordinaryBefore=$builder->sectionPreviewHtml(1,10,$ordinary);
   foreach($records as $record){
    $wrong=['type'=>'content','heading'=>'A plain note','body'=>'Keep the default styling.','style'=>['layout'=>$record['style']['layout']]];
    $parsed=App\\Services\\BuilderBlockStack::parse(json_encode([$wrong],JSON_THROW_ON_ERROR),[],'https://panel.example.test');
    if($parsed[0]['style']['layout']!=='stacked')throw new RuntimeException('Cross-type geometry was accepted');
   }
   foreach(array_chunk($records,18) as $blocks){
    $blocks[]=$ordinary;
    $builder->saveDraft(1,10,$id,['title'=>'Composition audit','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks',
     'block_stack_json'=>json_encode($blocks,JSON_THROW_ON_ERROR)],1);
    $response=$fixture->dispatch('GET','/services/10/builder/pages/'.$id.'/preview');
    if($response['status']!==200)throw new RuntimeException('Saved preview unavailable');
    $artifact=$builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
    App\\Services\\BuilderReleaseAssets::verify($artifact);
    if($builder->sectionPreviewHtml(1,10,$ordinary)!==$ordinaryBefore)throw new RuntimeException('Default block bytes changed');
    $pages[]=['preview'=>$response['body'],'checked'=>$artifact['files']['index.html']];
   }
   echo json_encode($pages,JSON_THROW_ON_ERROR);
  } finally {$fixture->close();}
 `;
 const pages=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8',maxBuffer:8*1024*1024}));
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
 t.after(()=>browser.close());
 const report={compositions:designs.length,newCandidates:contributions.length,widths:[320,768,1200],outputs:[]};
 const editorial = new Set(['composition-12_6-6_3-3-3-3','composition-12_4-4-4_6-6_3-3-3-3']);
 for(const width of report.widths) for(const kind of ['preview','checked']){
  const page=await browser.newPage({viewport:{width,height:900},javaScriptEnabled:false});
  await page.route('**/*',route=>route.abort());
  const footprints=new Set();
  let index=0;
  for(const output of pages){
   await page.setContent(output[kind]);
   if(width===1200 && kind==='checked' && process.env.BUILDER_CONTRIBUTION_EVIDENCE){
    mkdirSync(resolve(process.env.BUILDER_CONTRIBUTION_EVIDENCE,'designs'),{recursive:true});
    for(const d of contributions){
     const block=page.locator('[data-builder-block][data-layout="'+d.id+'"]');
     if(await block.count())await block.screenshot({path:resolve(process.env.BUILDER_CONTRIBUTION_EVIDENCE,'designs',d.id+'.png')});
    }
   }
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'collapsed output fits '+width);
   const faq=page.locator('[data-layout="composition-12_6-6_3-3-3-3"]');
   const route=page.locator('[data-layout="composition-12_4-4-4_6-6_3-3-3"]');
   if(await faq.count()){
    const summary=faq.locator('details:first-child > summary');
    await summary.focus();
    assert.equal(await summary.evaluate(el=>getComputedStyle(el).outlineStyle),'solid','the native disclosure retains a visible keyboard focus');
    await summary.press('Enter');
    assert.equal(await faq.locator('details[open]').count(),1,'opening a question does not open its neighbors');
    const feature=await faq.evaluate(el=>{
     const heading=el.querySelector('h2'), list=el.querySelector('.builder-faq-entries');
     const controls=[...list.querySelectorAll('summary')];
     return {headingX:heading.getBoundingClientRect().x,listX:list.getBoundingClientRect().x,
      headingY:heading.getBoundingClientRect().y,listY:list.getBoundingClientRect().y,
      lead:parseFloat(getComputedStyle(controls[0]).fontSize),rest:parseFloat(getComputedStyle(controls[1]).fontSize),
      allAccessible:controls.every(x=>x.getBoundingClientRect().height>=44)};
    });
    assert.ok(feature.lead>feature.rest&&feature.allAccessible,'question hierarchies and primary touch targets survive all widths');
    if(width<768) assert.ok(feature.headingY<feature.listY,'phone reads heading then disclosures');
    else assert.ok(feature.headingX<feature.listX,'desktop retains the question list and its side heading');
    await summary.press('Enter');
   }
   if(await route.count()){
    const hierarchy=await route.locator('.feature-list').evaluate(list=>{
     const [lead,second,third]=list.children, a=lead.getBoundingClientRect(), b=second.getBoundingClientRect(), c=third.getBoundingClientRect();
     return {lead:parseFloat(getComputedStyle(lead).fontSize),rest:parseFloat(getComputedStyle(second).fontSize),
      full:Math.abs(a.width-list.getBoundingClientRect().width)<=1, nextRow:b.top>=a.bottom, pairs:Math.abs(b.top-c.top)<1};
    });
    assert.ok(hierarchy.lead>hierarchy.rest&&hierarchy.full&&hierarchy.nextRow,'museum guide keeps one leading invitation ahead of numbered alternatives');
    if(width===320) assert.equal(hierarchy.pairs,false);
    if(width===1200) assert.equal(hierarchy.pairs,true);
   }
   await page.locator('[data-builder-composition] > details').evaluateAll(items=>items.forEach(item=>item.open=true));
   const read=await page.evaluate(()=>({
    fits:document.documentElement.scrollWidth<=innerWidth,
    factsReadable:Array.from(document.querySelectorAll('.builder-fact-list[data-builder-composition] span')).every(item=>parseFloat(getComputedStyle(item).lineHeight)>=parseFloat(getComputedStyle(item).fontSize)*1.5),
    designs:Array.from(document.querySelectorAll('[data-builder-composition]')).map(grid=>{
     const box=grid.getBoundingClientRect();
     const groups=[];let last=null,minGutter=Infinity;
     for(const item of grid.children){
      const pos=item.getBoundingClientRect(),y=Math.round(pos.top);
      if(last && Math.round(last.top)===y)minGutter=Math.min(minGutter,pos.left-last.right);
      last=pos;
      if(groups.at(-1)?.y!==y)groups.push({y,cols:[]});
      groups.at(-1).cols.push(Math.round(pos.width*12/box.width));
     }
     return {id:grid.closest('[data-builder-block]').dataset.layout,markers:grid.classList.contains('feature-list')?Array.from(grid.children).map(item=>getComputedStyle(item).listStylePosition):null,rows:groups.map(r=>r.cols),text:Array.from(grid.children).map(item=>item.textContent.replace(/\s+/g,' ').trim()),minGutter:Number.isFinite(minGutter)?minGutter:null,cellsFit:Array.from(grid.children).every(item=>item.scrollWidth<=item.clientWidth+1)};
    })
   }));
   assert.equal(read.factsReadable,true,'qualitative fact explanations keep readable leading');
   assert.equal(read.fits,true,'mixed page horizontal overflow at '+width);
   for(const actual of read.designs){
    const d=designs[index++];
    assert.equal(actual.id,d.id);
    if(kits[d.kit][3]==='features')assert.ok(actual.markers.every(position=>position==='inside'),'feature markers stay inside their own column '+d.id);
    if(actual.minGutter!==null)assert.ok(actual.minGutter>=15,'visible horizontal gutter '+d.id+' at '+width+': '+actual.minGutter);
    assert.equal(actual.cellsFit,true,'editable content fits cells '+d.id+' at '+width);
    const pairs=kits[d.kit][4].slice(0,d.rows.flat().length);
    for(let i=0;i<pairs.length;i++)for(const text of pairs[i])assert.ok(actual.text[i].includes(text.replace(/\s+/g,' ').trim()),'complete authored copy reaches '+kind+' '+d.id+': '+text);
    if(!editorial.has(d.id)){
     assert.deepEqual(actual.rows,width===320?d.rows.flat().map(()=>[12]):d.rows,d.id+' at '+width);
     footprints.add(JSON.stringify(actual.rows));
    }
   }
  }
  assert.equal(index,designs.length,'every layout must reach checked public output');
  if(width>=768)assert.equal(footprints.size,designs.length-editorial.size);
  report.outputs.push({kind,width,rendered:index,distinctFootprints:footprints.size,noOverflow:true});
  await page.close();
 }
 if(process.env.BUILDER_CONTRIBUTION_EVIDENCE){
  mkdirSync(process.env.BUILDER_CONTRIBUTION_EVIDENCE,{recursive:true});
  writeFileSync(resolve(process.env.BUILDER_CONTRIBUTION_EVIDENCE,'composition-render-audit.json'),JSON.stringify(report,null,2)+'\n');
 }
 t.diagnostic(JSON.stringify(report));
});

test('process steps and contact choices keep whole words at double text size without JavaScript', async t => {
    const php = String.raw`
        require 'tests/bootstrap.php';
        require 'tests/Support/BuilderSectionLibraryFixture.php';
        $fixture = new Tests\Support\BuilderSectionLibraryFixture();
        try {
            $builder = $fixture->app->builder();
            $id = $fixture->source->source->homePageId;
            $blocks = [
                [
                    'type' => 'process', 'style' => ['layout' => 'section-process-museum-visit-folio'],
                    'heading' => 'Before a garden visit',
                    'steps' => [
                        ['heading' => 'Map the afternoon shade', 'body' => 'Check the light at different times.'],
                        ['heading' => 'Draw a plan', 'body' => 'Mark out paths and flower beds.'],
                    ],
                ],
                [
                    'type' => 'form', 'enabled' => true, 'heading' => 'Ask a gardener',
                    'style' => ['layout' => 'section-form-studio-enquiry-wall'],
                    'choice' => ['label' => 'Choose a service', 'options' => ['Garden visit', 'Planting plan'], 'required' => false],
                ],
            ];
            $builder->saveDraft(1, 10, $id, [
                'title' => 'Gardens', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
            ], 1);
            $snapshot = (new App\Services\BuilderReleaseAssets($fixture->app))->snapshot(
                $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', ''),
                $builder->websiteForCustomerService(1, 10)
            );
            App\Services\BuilderReleaseAssets::verify($snapshot);
            echo json_encode([
                'preview' => $builder->previewHtml(1, 10, $id),
                'release' => $snapshot['files']['index.html'],
            ], JSON_THROW_ON_ERROR);
        } finally {
            $fixture->close();
        }
    `;
    const pages = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['-r', php], {cwd: root, encoding: 'utf8'}));
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    t.after(() => browser.close());
    const page = await browser.newPage({javaScriptEnabled: false});
    await page.route('**/*', route => route.abort());
    for (const [mode, html] of Object.entries(pages)) {
        await page.setContent(html);
        const answer = page.getByRole('radio', {name: 'Garden visit'});
        assert.equal(await answer.isDisabled(), mode === 'preview');
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 880});
            const result = await page.evaluate(() => {
                document.documentElement.style.fontSize = '200%';
                const split = [];
                const labels = document.querySelectorAll('.builder-process h3, .contact-choice label span');
                for (const label of labels) {
                    const nodes = document.createTreeWalker(label, NodeFilter.SHOW_TEXT);
                    while (nodes.nextNode()) {
                        const node = nodes.currentNode;
                        for (const match of node.data.matchAll(/[a-z]+/gi)) {
                            const range = document.createRange();
                            range.setStart(node, match.index);
                            range.setEnd(node, match.index + match[0].length);
                            if (range.getClientRects().length > 1) split.push(match[0]);
                        }
                    }
                }
                return {split, count: labels.length, fits: document.documentElement.scrollWidth <= innerWidth + 1};
            });
            assert.deepEqual(result, {split: [], count: 5, fits: true}, mode + ' at ' + width);
        }
        if (mode === 'release') {
            await answer.press('Space');
            assert.ok(await answer.isChecked());
        }
    }
});
