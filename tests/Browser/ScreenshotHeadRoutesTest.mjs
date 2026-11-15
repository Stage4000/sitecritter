import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { routeInventory } from './screenshot-inventory.mjs';
test('actual SC33 registry includes both bodyless HEAD routes', () => {
 const routes = routeInventory(readFileSync(new URL('../../bootstrap/app.php', import.meta.url),'utf8'));
 assert.equal(routes.filter(r=>r.method==='HEAD').length,2);
 assert.ok(routes.some(r=>r.route==='/services/{id}/paid-access/private-pages'));
 assert.ok(routes.some(r=>r.route==='/services/{id}/store/quotes'));
 assert.ok(routes.filter(r=>r.method==='GET').length>21);
});
test('explicit HEAD routes are parsed without swallowing GET requirements',()=>{
 assert.deepEqual(routeInventory(`$app->router()->get('/x',$h); $app->router()->add('HEAD','/x',$h);`),[{method:'GET',route:'/x'},{method:'HEAD',route:'/x'}]);
});
test('dynamic and unsupported add registrations fail closed',()=>{
 for(const text of [`add($method,'/x',$h)`,`add('PUT','/x',$h)`,`add('HEAD',$path,$h)`,`add('HEAD','/x'.$tail,$h)`,`add('HEAD',"/x/$id",$h)`]) assert.throws(()=>routeInventory('$app->router()->'+text));
});
test('duplicate HEAD registrations fail closed',()=>{
 assert.throws(()=>routeInventory(`$app->router()->add('HEAD','/x',$h);$app->router()->add('HEAD','/x',$h);`),/Duplicate route/);
});
