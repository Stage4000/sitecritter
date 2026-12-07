import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { routeInventory } from './screenshot-inventory.mjs';
test('Actual registry includes bodyless private downloads, approved catalog photos and public reading HEAD routes', () => {
 const routes = routeInventory(readFileSync(new URL('../../bootstrap/app.php', import.meta.url),'utf8'));
 assert.equal(routes.filter(r=>r.method==='HEAD').length,12);
 for(const route of ['/community/{publicationKey}', '/community/{publicationKey}/categories/{categoryId}', '/community/{publicationKey}/threads/{threadId}',
  '/store/{publicationKey}', '/store/{publicationKey}/list', '/store/{publicationKey}/products/{productId}', '/store/{publicationKey}/media/{mediaFilename}',
  '/services/{id}/store/publication/preview/media/{mediaFilename}']) {
  assert.ok(routes.some(r=>r.method==='HEAD' && r.route===route));
  assert.ok(routes.some(r=>r.method==='GET' && r.route===route));
 }
 assert.ok(routes.some(r=>r.method==='HEAD' && r.route==='/my-access/{portalKey}/pages/{pageId}/attachments/{generation}'));
 assert.ok(routes.some(r=>r.route==='/services/{id}/paid-access/private-pages'));
 assert.ok(routes.some(r=>r.route==='/services/{id}/store/quotes'));
 assert.ok(routes.filter(r=>r.method==='GET').length>21);
});
test('Catalog image exclusions require the exact GET and HEAD image handlers', () => {
 const route='/store/{publicationKey}/media/{mediaFilename}';
 for(const method of ['get','HEAD']) {
  const start=method==='HEAD'?"add('HEAD',":"get(";
  const declaration="$app->router()->"+start+"'"+route+"', [App\\Controllers\\PublicStoreCatalogController::class, 'media']);";
  assert.equal(routeInventory(declaration).length,1);
  assert.throws(()=>routeInventory(declaration.replace("'media'","'index'")),/Image route handler changed/);
 }
});
test('Verification-file exclusion requires the exact private GET and HEAD download handler', () => {
 const path='/services/{id}/connection/challenge/{challengeId}';
 for(const method of ['get','HEAD']) {
  const start=method==='HEAD'?"add('HEAD',":"get(";
  const declaration="$app->router()->"+start+"'"+path+"', [App\\Controllers\\SiteConnectionController::class, 'download']);";
  assert.equal(routeInventory(declaration).length,1);
  assert.throws(()=>routeInventory(declaration.replace("'download'","'workspace'")),/Text download route handler changed/);
 }
});
test('Store catalog CSV exclusion requires its exact GET attachment handler', () => {
 const route='/services/{id}/store/products/catalog.csv';
 const registration="$app->router()->get('"+route+"', [App\\Controllers\\StoreProductsController::class, 'catalogWorksheet']);";
 assert.deepEqual(routeInventory(registration), [{method:'GET', route}]);
 assert.throws(()=>routeInventory(registration.replace("'catalogWorksheet'","'index'")),/Text download route handler changed/);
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
