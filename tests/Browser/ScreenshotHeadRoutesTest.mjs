import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { routeInventory } from './screenshot-inventory.mjs';
test('Actual registry includes bodyless private downloads and public Forum HEAD routes', () => {
 const routes = routeInventory(readFileSync(new URL('../../bootstrap/app.php', import.meta.url),'utf8'));
 assert.equal(routes.filter(r=>r.method==='HEAD').length,6);
 for(const route of ['/community/{publicationKey}', '/community/{publicationKey}/categories/{categoryId}', '/community/{publicationKey}/threads/{threadId}']) {
  assert.ok(routes.some(r=>r.method==='HEAD' && r.route===route));
  assert.ok(routes.some(r=>r.method==='GET' && r.route===route));
 }
 assert.ok(routes.some(r=>r.method==='HEAD' && r.route==='/my-access/{portalKey}/pages/{pageId}/attachments/{generation}'));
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
test('Binary attachment HEAD must use the same explicit PDF handler as GET', () => {
 const route = '/my-access/{portalKey}/pages/{pageId}/attachments/{generation}';
 const registration = "$app->router()->add('HEAD','" + route + "', [App\\Controllers\\MemberDownloadController::class, 'pageAttachment']);";
 assert.deepEqual(routeInventory(registration), [{ method:'HEAD', route }]);
 assert.throws(() => routeInventory(registration.replace('pageAttachment', 'page')), /Binary download route handler changed/);
});
