// Async enhancement. Host activation is limited to explicit matching Support links.
(()=>{
 const script=document.currentScript;if(!script)return;
 const site=script.dataset.site;if(!/^[A-Za-z0-9_-]{16,64}$/.test(site||''))return;
 const base=new URL(script.src);if(base.protocol!=='https:')return;
 const linksOnly=script.dataset.launcher==='links-only';
 const widget=new URL('/support-widget.php?site='+encodeURIComponent(site),base).href;
 const link=()=>{const a=document.createElement('a');a.href=widget;a.target='_blank';a.rel='noopener noreferrer';a.textContent='Open support in a new tab';return a};
 const matches=anchor=>Boolean(anchor&&anchor.dataset.sitecritterSupport===site&&anchor.href===widget
  &&!anchor.hasAttribute('download')&&(!anchor.target||['_self','_blank'].includes(anchor.target.toLowerCase())));
 const previous=script.previousElementSibling;
 const fallback=linksOnly?null:previous?.tagName==='A'&&matches(previous)?previous:link();
 fallback?.classList.add('sitecritter-support-fallback');
 const attach=()=>{
  if(fallback&&!fallback.isConnected)document.body.append(fallback);
  const dialog=document.createElement('dialog');if(typeof dialog.showModal!=='function')return;
  const stylesheet=document.createElement('link');stylesheet.rel='stylesheet';stylesheet.href=new URL('/support/embed.css?v=visitor-reflow-focus-contrast-4',base).href;
  stylesheet.onload=()=>mount(dialog);
  // If scripts, styling, or dialog support are unavailable, the ordinary link remains usable.
  document.head.append(stylesheet);
 };
 function mount(dialog){
  const id='sitecritter-support-'+crypto.randomUUID();dialog.id=id;dialog.className='sitecritter-support-dialog';
  const button=linksOnly?null:document.createElement('button');
  if(button){
   button.type='button';button.className='sitecritter-support-toggle';button.textContent='Contact support';
   button.setAttribute('aria-expanded','false');button.setAttribute('aria-haspopup','dialog');button.setAttribute('aria-controls',id);
   document.body.append(button);
  }
  const heading=document.createElement('h2');heading.id=id+'-title';heading.textContent='Support conversation';dialog.setAttribute('aria-labelledby',heading.id);
  const close=document.createElement('button');close.type='button';close.textContent='×';close.setAttribute('aria-label','Close support');
  const header=document.createElement('div');header.className='sitecritter-support-heading';header.append(heading,close);
  const frame=document.createElement('iframe');frame.title='Support conversation';frame.loading='lazy';frame.referrerPolicy='no-referrer';
  frame.setAttribute('sandbox','allow-scripts allow-same-origin allow-forms allow-downloads');
  const status=document.createElement('p');status.className='sitecritter-support-status';status.setAttribute('role','status');status.setAttribute('aria-live','polite');
  const retry=document.createElement('button');retry.type='button';retry.textContent='Retry opening support';retry.hidden=true;
  const external=link(),footer=document.createElement('div');footer.className='sitecritter-support-footer';footer.append(status,retry,external);
  dialog.append(header,frame,footer);document.body.append(dialog);
  if(fallback){
   if(document.activeElement!==fallback)fallback.hidden=true;
   else fallback.addEventListener('blur',()=>{fallback.hidden=true},{once:true});
  }
  let ready=false,timer,opener=button;
  const visibility=()=>{if(frame.contentWindow)frame.contentWindow.postMessage({type:'sitecritter-support-visibility',site,open:dialog.open},base.origin)};
  function load(){
   clearTimeout(timer);ready=false;retry.hidden=true;status.textContent='Loading support…';frame.src=widget;
   timer=setTimeout(()=>{if(!ready){status.textContent='Support could not be opened. Retry or open support in a new tab.';retry.hidden=false}},8000);
  }
  function open(trigger){
   if(dialog.open)return;opener=trigger;dialog.showModal();button?.setAttribute('aria-expanded','true');
   if(!ready)load();else visibility();
  }
  button?.addEventListener('click',()=>open(button));
  document.addEventListener('click',event=>{
   if(event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
   const anchor=event.target instanceof Element?event.target.closest('a[data-sitecritter-support]'):null;
   if(!matches(anchor))return;
   event.preventDefault();open(anchor);
  });
  close.addEventListener('click',()=>dialog.close());
  dialog.addEventListener('keydown',event=>{
   if(event.key!=='Tab')return;
   if(event.shiftKey&&event.target===close){event.preventDefault();external.focus()}
   else if(!event.shiftKey&&event.target===external){event.preventDefault();close.focus()}
  });
  function returnFocus(target){
   if(!target?.isConnected||!target.getClientRects().length)return false;
   target.focus();
   return document.activeElement===target;
  }
  dialog.addEventListener('close',()=>{
   clearTimeout(timer);button?.setAttribute('aria-expanded','false');visibility();
   if(returnFocus(opener)||returnFocus(button))return;
   // Inline-only installs have no floating fallback. Use another visible
   // matching host link if a router removed or hid the original opener.
   if(linksOnly)for(const anchor of document.querySelectorAll('a[data-sitecritter-support]')){
    if(matches(anchor)&&returnFocus(anchor))break;
   }
  });
  retry.addEventListener('click',load);
  window.addEventListener('message',event=>{
   const data=event.data;
   if(event.origin!==base.origin||event.source!==frame.contentWindow||!data||typeof data!=='object'||Array.isArray(data)||data.site!==site)return;
   if(data.type==='sitecritter-support-ready'){ready=true;clearTimeout(timer);retry.hidden=true;status.textContent='';visibility()}
   if(data.type==='sitecritter-support-close'&&dialog.open)dialog.close();
  });
 }
 if(document.body)attach();else document.addEventListener('DOMContentLoaded',attach,{once:true});
})();
