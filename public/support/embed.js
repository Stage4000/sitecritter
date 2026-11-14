// Load asynchronously: <script async src="https://panel.example/support/embed.js" data-site="PUBLIC_SITE_KEY"></script>
// No cookies or host-page DOM access are required by the widget.
(()=>{
 const script=document.currentScript;if(!script)return;
 const site=script.dataset.site;if(!/^[A-Za-z0-9_-]{16,64}$/.test(site||''))return;
 const base=new URL(script.src);if(base.protocol!=='https:')return;
 const button=document.createElement('button');button.type='button';button.textContent='Contact support';
 button.setAttribute('aria-expanded','false');button.setAttribute('aria-haspopup','dialog');
 const frame=document.createElement('iframe');frame.title='Support conversation';frame.loading='lazy';frame.hidden=true;
 frame.referrerPolicy='no-referrer';frame.setAttribute('sandbox','allow-scripts allow-same-origin allow-forms');
 // Deliberately use attributes, not HTML insertion. Host CSS can theme these class names.
 button.className='sitecritter-support-toggle';frame.className='sitecritter-support-frame';
 button.addEventListener('click',()=>{
  const opening=frame.hidden;frame.hidden=!opening;button.setAttribute('aria-expanded',String(opening));
  if(opening&&!frame.src){frame.src=new URL('/support-widget.php?site='+encodeURIComponent(site),base).href}
  if(opening)frame.focus();
 });
 frame.addEventListener('keydown',event=>{if(event.key==='Escape'){frame.hidden=true;button.setAttribute('aria-expanded','false');button.focus()}});
 const attach=()=>document.body.append(button,frame);
 if(document.body)attach();else document.addEventListener('DOMContentLoaded',attach,{once:true});
})();
