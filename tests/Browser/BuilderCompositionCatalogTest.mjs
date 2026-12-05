import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';

const root=fileURLToPath(new URL('../../',import.meta.url));
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
 ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

test('85 structured block compositions have unique verified desktop footprints',async t=>{
 const source=readFileSync(resolve(root,'config/builder-compositions.json'),'utf8');
 const rebuilt=execFileSync(process.execPath,[resolve(root,'bin/build-builder-compositions.mjs')],{encoding:'utf8'});
 assert.equal(rebuilt,source,'the catalog must regenerate exactly');
 const {designs,kits}=JSON.parse(source);
 assert.equal(designs.length,85);
 assert.equal(new Set(designs.map(d=>d.id)).size,85);
 assert.equal(new Set(kits.map(k=>k[0])).size,10);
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
   foreach(array_chunk($records,18) as $blocks){
    $builder->saveDraft(1,10,$id,['title'=>'Composition audit','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks',
     'block_stack_json'=>json_encode($blocks,JSON_THROW_ON_ERROR)],1);
    $artifact=$builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
    App\\Services\\BuilderReleaseAssets::verify($artifact);
    $pages[]=$artifact['files']['index.html'];
   }
   $one=$records[0];
   $one['type']=$one['type']==='cards'?'process':'cards';
   $parsed=App\\Services\\BuilderBlockStack::parse(json_encode([$one],JSON_THROW_ON_ERROR),[],'https://panel.example.test');
   if($parsed[0]['style']['layout']!=='stacked')throw new RuntimeException('Cross-type geometry was accepted');
   echo json_encode($pages,JSON_THROW_ON_ERROR);
  } finally {$fixture->close();}
 `;
 const pages=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8',maxBuffer:8*1024*1024}));
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
 t.after(()=>browser.close());
 for(const width of [320,1200]){
  const page=await browser.newPage({viewport:{width,height:900},javaScriptEnabled:false});
  await page.route('**/*',route=>route.abort());
  const footprints=new Set();
  let index=0;
  for(const html of pages){
   await page.setContent(html);
   const read=await page.evaluate(()=>({
    fits:document.documentElement.scrollWidth<=innerWidth,
    designs:Array.from(document.querySelectorAll('[data-builder-composition]')).map(grid=>{
     const box=grid.getBoundingClientRect();
     const groups=[];
     for(const item of grid.children){
      const pos=item.getBoundingClientRect(),y=Math.round(pos.top);
      if(groups.at(-1)?.y!==y)groups.push({y,cols:[]});
      groups.at(-1).cols.push(Math.round(pos.width*12/box.width));
     }
     return {id:grid.closest('[data-builder-block]').dataset.layout,rows:groups.map(r=>r.cols)};
    })
   }));
   assert.equal(read.fits,true,'mixed page horizontal overflow at '+width);
   for(const actual of read.designs){
    const d=designs[index++];
    assert.equal(actual.id,d.id);
    assert.deepEqual(actual.rows,width===320?d.rows.flat().map(()=>[12]):d.rows,d.id+' at '+width);
    footprints.add(JSON.stringify(actual.rows));
   }
  }
  assert.equal(index,85,'every layout must reach checked public output');
  if(width===1200)assert.equal(footprints.size,85);
  await page.close();
 }
});
