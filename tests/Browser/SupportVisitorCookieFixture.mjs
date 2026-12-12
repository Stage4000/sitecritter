import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';

export async function visitorAccess(page,site='browser-site-000001'){
 return page.locator('body').evaluate(async(_,key)=>{
  const response=await fetch('/support-api.php',{method:'POST',credentials:'same-origin',
   headers:{'Content-Type':'application/json'},body:JSON.stringify({site:key,action:'visitor-cookie-status',visitor_transport:'cookie-v1'})});
  if(!response.ok)throw Error('Synthetic visitor access status failed.');
  return response.json();
 },site);
}

// Browser-controller access only, for fixture tests that must prove an old
// bearer no longer authorizes legacy clients. The widget cannot read it.
export async function fixtureBearer(context,site='browser-site-000001'){
 const name='__Host-sc-visitor-'+createHash('sha256').update(site).digest('hex');
 const cookie=(await context.cookies()).find(c=>c.name===name);
 assert.equal(cookie?.httpOnly,true);
 const token=cookie.value.split('.').at(-1);
 assert.match(token,/^[a-f0-9]{64}$/);
 return token;
}

// Playwright's server-side interception must forward the browser's
// partitioned Cookie header to preserve the request being delayed.
export async function forwardVisitorRoute(route){
 const request=route.request(),headers=await request.allHeaders();
 const site=request.postDataJSON()?.site;
 assert.equal(typeof site,'string');
 const name='__Host-sc-visitor-'+createHash('sha256').update(site).digest('hex');
 if(!(headers.cookie??'').split(/;\s*/).some(value=>value.startsWith(name+'='))){
  // Network interception may omit the Chromium partitioned cookie from
  // its header snapshot. Restore it only for this local synthetic origin.
  const origin=new URL(request.url());
  assert.equal(origin.hostname,'localhost');
  const jar=await request.frame().page().context().cookies();
  const matching=jar.filter(cookie=>cookie.name===name&&cookie.httpOnly&&cookie.secure&&cookie.domain===origin.hostname);
  assert.equal(matching.length,1);
  headers.cookie=[headers.cookie, name+'='+matching[0].value].filter(Boolean).join('; ');
 }
 return route.fetch({headers});
}

export function visitorPost(page,site,action,data={}){
 return page.locator('body').evaluate(async(_,request)=>{
  const response=await fetch('/support-api.php',{method:'POST',credentials:'same-origin',
   headers:{'Content-Type':'application/json'},body:JSON.stringify(request)});
  return {status:response.status,body:await response.json(),cacheControl:response.headers.get('cache-control')};
 },{site,action,visitor_transport:'cookie-v1',...data});
}
