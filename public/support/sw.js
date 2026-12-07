// Network-only inbox: only the app launch URL has a static offline fallback.
// Background push is intentionally deferred until a configured reviewed transport exists.
self.addEventListener('install',()=>self.skipWaiting());
self.addEventListener('activate',event=>event.waitUntil(self.clients.claim()));


// The worker never reads or writes caches, session data, drafts or the outbox.
// An HTTP error or sign-in response is still a real server response, not offline.
self.addEventListener('fetch',event=>{
 const request=event.request;
 if(request.method!=='GET'||request.mode!=='navigate')return;
 const url=new URL(request.url);
 if(url.origin!==self.location.origin||url.pathname!=='/support/'||url.search!=='')return;
 event.respondWith(fetch(request,{cache:'no-store'}).catch(()=>new Response(offlineLaunch,{
  status:503,
  headers:{
   'Content-Type':'text/html; charset=utf-8',
   'Cache-Control':'private, no-store',
   'Content-Security-Policy':"default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
   'Referrer-Policy':'no-referrer',
   'X-Content-Type-Options':'nosniff'
  }
 })));
});

const offlineLaunch=`<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Support is offline | SiteCritter</title>
<style>
:root{color-scheme:light dark;font:100%/1.55 system-ui,sans-serif}
body{margin:0;background:#eff7f2;color:#102019}
main{box-sizing:border-box;margin:0 auto;padding:clamp(1rem,5vw,3rem);max-width:38rem}
h1{font-size:clamp(1.5rem,6vw,2.5rem);line-height:1.2;margin-block:.5em}
a{box-sizing:border-box;display:inline-flex;align-items:center;min-height:44px;padding:.35rem .8rem;border-radius:.4rem;background:#14523e;color:#fff;font-weight:700}
a:focus-visible{outline:.18rem solid currentColor;outline-offset:-.35rem}
@media(prefers-color-scheme:dark){body{background:#102019;color:#ecf7f1}a{background:#bbf1d6;color:#102019}}
</style>
</head><body><main><p>SiteCritter Support</p><h1>Support is offline</h1>
<p>The inbox needs a connection. No conversations or drafts are available on this screen.</p>
<p>If you have a reply open in another tab, leave that tab open. Reconnecting does not automatically send it.</p>
<a href="/support/">Try opening Support again</a></main></body></html>`;
