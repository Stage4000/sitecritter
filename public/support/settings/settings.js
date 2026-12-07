const $=id=>document.getElementById(id),say=(s,error=false)=>{$('status').textContent=s;$('status').dataset.error=String(error)};
let user=0,csrf='',workspace=0,version=0,detail=null,loadedWorkspace=0,epoch=0,saving=false,needsReload=false,dirty=new Set();
const retryKey='sc-support-setup-retry';
function clear(){epoch++;user=0;csrf='';workspace=0;version=0;detail=null;loadedWorkspace=0;needsReload=false;dirty.clear();$('password').value='';
 for(const id of ['setup','detail'])$(id).hidden=true;
 for(const id of ['name','create-name','site-name','origin','embed'])$(id).value='';
 for(const id of ['workspace','member','site','members'])$(id).replaceChildren();
 $('preview').hidden=true;$('launcher-mode').value='floating';$('launcher-mode').disabled=true;$('workspace-title').textContent='Workspace settings';
}
function option(value,text){const e=document.createElement('option');e.value=String(value);e.textContent=text;return e}
async function api(action,data={},get=false){
 if(!navigator.onLine)throw Error('You are offline. Reconnect before saving or reloading settings.');
 const response=await fetch('/support-api.php'+(get?'?'+new URLSearchParams({action,workspace,...data}):''),{credentials:'same-origin',cache:'no-store',...(get?{}:{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf,'X-Support-User':String(user)},body:JSON.stringify({action,workspace,...data})})});
 const result=await response.json();
 if(!response.ok){if([401,403].includes(response.status))clear();const e=Error(result.error||'Support settings are unavailable.');e.status=response.status;throw e}
 if(result.user_id&&user&&Number(result.user_id)!==user){clear();try{sessionStorage.removeItem(retryKey)}catch{}throw Error('Account changed. Reload this page before continuing.')}
 return result;
}
async function list(){const r=await api('setup-workspaces',{},true);user=Number(r.user_id);csrf=r.csrf;$('setup').hidden=false;
 const current=String(workspace);$('workspace').replaceChildren(option('','Choose workspace'),...r.workspaces.map(w=>option(w.id,w.name+(Number(w.enabled)?'':' · Disabled'))));$('workspace').value=current;return r.workspaces;
}
async function load(keep=false){
 const g=epoch,target=workspace;
 loadedWorkspace=0;$('detail').hidden=true;
 const r=await api('setup-detail',{workspace:target},true);
 if(g!==epoch||target!==workspace)return false;
 if(Number(r.workspace?.id)!==target||!Number.isSafeInteger(Number(r.workspace.version))||Number(r.workspace.version)<1)throw Error('The selected workspace could not be confirmed. Open its settings again.');
 detail=r;version=Number(r.workspace.version);loadedWorkspace=target;$('detail').hidden=false;$('workspace-title').textContent=r.workspace.name;
 if(!keep||!dirty.has('workspace-edit')){$('name').value=r.workspace.name;$('enabled').checked=r.workspace.enabled;$('recovery-days').value=r.workspace.recovery_days;}
 $('members').replaceChildren(...r.members.map(m=>{const li=document.createElement('li');li.textContent=m.name+' · '+m.role+' · '+(Number(m.active)?'Membership active':'Membership disabled');return li}));
 const selected=$('member').value,candidates=new Map([...r.members,...r.candidates].map(m=>[String(m.id),m]));
 $('member').replaceChildren(option('','Choose member'),...[...candidates.values()].map(m=>option(m.id,m.name+' ('+m.email+')')));$('member').value=selected;
 const selectedSite=$('site').value;$('site').replaceChildren(option('0','Create site'),...r.sites.map(s=>option(s.id,s.name+(Number(s.enabled)?'':' · Disabled'))));$('site').value=r.sites.some(s=>String(s.id)===selectedSite)?selectedSite:'0';
 if(!keep||!dirty.has('site-edit'))siteFields();
 return true;
}
function siteFields(){const s=detail?.sites.find(s=>String(s.id)===$('site').value);
 $('site-name').value=s?.name||'';$('origin').value=s?.origin||'';$('color').value=s?.color||'#17654b';$('site-enabled').checked=Boolean(Number(s?.enabled));
 embedCode(s);
 $('preview').hidden=!s||!Number(s.enabled)||!detail.workspace.enabled;
 if(s)$('preview').href='/support-widget.php?site='+encodeURIComponent(s.public_key);
 $('preview-note').textContent=s&&Number(s.enabled)&&detail.workspace.enabled?'This preview uses the same public widget as the embed.':'Enable both the workspace and the selected site before previewing the widget.';
}
function embedCode(s=detail?.sites.find(s=>String(s.id)===$('site').value)){
 $('launcher-mode').disabled=!s;
 const launcher=$('launcher-mode').value==='links-only'?' data-launcher="links-only"':'';
 $('embed').value=s?'<a data-sitecritter-support="'+s.public_key+'" href="'+location.origin+'/support-widget.php?site='+s.public_key+'" target="_blank" rel="noopener noreferrer">Contact support</a>\n<script async src="'+location.origin+'/support/embed.js" data-site="'+s.public_key+'"' + launcher + '></script>':'';
}
$('launcher-mode').onchange=()=>embedCode();
async function digest(value){return [...new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(value))))].map(n=>n.toString(16).padStart(2,'0')).join('')}
async function change(action,data,form){
 if(saving)return;if(action!=='create-workspace'&&(!workspace||loadedWorkspace!==workspace||$('detail').hidden)){say('Open the selected workspace before saving its settings.',true);return}if(needsReload){say('Reload current settings before saving again. Your inputs are kept.',true);return}if(!$('password').reportValidity())return;
 const password=$('password').value;$('password').value='';saving=true;let sent=false,retrying=false;const generation=epoch;
 try{
  let pending=null;try{pending=JSON.parse(sessionStorage.getItem(retryKey)||'null')}catch{throw Error('Retry storage is unavailable. Enable temporary browser storage before changing settings.')}
  if(pending&&pending.user!==user){sessionStorage.removeItem(retryKey);pending=null;}
  retrying=pending!==null;
  const requestVersion=pending?pending.version:action==='create-workspace'?0:version;
  const hash=await digest([action,workspace,requestVersion,data]);
  if(pending&&(pending.hash!==hash||pending.action!==action||pending.workspace!==workspace)){throw Error('An uncertain request has different inputs. Retry it unchanged, or clear its retry record and review the saved settings before making a new change.')}
  pending??={user,workspace,version:requestVersion,action,hash,id:crypto.randomUUID()};sessionStorage.setItem(retryKey,JSON.stringify(pending));
  sent=true;const result=await api('setup-'+action,{data,version:requestVersion,operation_id:pending.id,password});if(generation!==epoch)return;
  sessionStorage.removeItem(retryKey);dirty.delete(form);if(action==='create-workspace')$('create-name').value='';workspace=Number(result.workspace_id);history.replaceState(null,'','?workspace='+workspace);
  const rows=await list();if(rows.some(w=>Number(w.id)===workspace)){await load(true);if(result.site_id){$('site').value=String(result.site_id);siteFields();}say('Saved. Current settings are shown.');}else{clear();await list();say('Saved. Your manager access changed; choose another workspace.');}
 }catch(e){if(e.status>=400&&e.status<500){if(sent&&!retrying){try{sessionStorage.removeItem(retryKey)}catch{}}if(e.status===409&&e.message.startsWith('Settings changed.'))needsReload=true;}if(generation===epoch)say((!sent||e.status?e.message:'Save could not be confirmed. Your inputs and retry identity are kept. Retry the unchanged request.') ,true);else say(e.message,true);}
 finally{saving=false}
}
$('choose').onsubmit=async e=>{
 e.preventDefault();if(saving)return;
 const target=Number($('workspace').value);if(!target)return;
 if(dirty.size&&!confirm('Discard the unsaved setup inputs and open another workspace?'))return;
 const g=++epoch;dirty.clear();workspace=target;loadedWorkspace=0;detail=null;version=0;needsReload=false;$('detail').hidden=true;$('password').value='';
 try{if(await load())say('Current settings loaded.')}catch(e){if(g===epoch)say(e.message,true)}
};
$('create').onsubmit=e=>{e.preventDefault();change('create-workspace',{name:$('create-name').value},'create')};
$('workspace-edit').onsubmit=e=>{e.preventDefault();change('workspace',{name:$('name').value,enabled:$('enabled').checked,recovery_days:Number($('recovery-days').value)},'workspace-edit')};
$('member-edit').onsubmit=e=>{e.preventDefault();change('member',{user:Number($('member').value),role:$('role').value,active:$('member-active').checked},'member-edit')};
$('site-edit').onsubmit=e=>{e.preventDefault();change('site',{site:Number($('site').value),name:$('site-name').value,origin:$('origin').value,color:$('color').value,enabled:$('site-enabled').checked},'site-edit')};
$('member').onchange=()=>{const m=detail?.members.find(m=>String(m.user_id??m.id)===$('member').value);$('role').value=m?.role||'agent';$('member-active').checked=Boolean(Number(m?.active));};
$('site').onchange=()=>{siteFields();dirty.delete('site-edit')};
$('reload').onclick=async()=>{if(saving||loadedWorkspace!==workspace)return;const g=epoch;try{if(await load(true)){needsReload=false;say('Current settings loaded. Unsaved inputs are kept; review them before saving.')}}catch(e){if(g===epoch)say(e.message,true)}};
$('clear-retry').onclick=()=>{if(confirm('The uncertain change may already be saved. Clear its retry record, then reload and review current settings before another change?')){try{sessionStorage.removeItem(retryKey);say('Retry record cleared. Reload current settings before another change.')}catch{say('Browser retry storage is unavailable.',true)}}};
$('revoke-visitors').onclick=()=>{const site=Number($('site').value);if(!site){say('Choose an existing widget site first.',true);return}if(confirm('Sign visitors out and revoke recovery codes for this site? Staff ticket history remains.'))change('revoke-visitors',{site},'site-edit')};
for(const id of ['create','workspace-edit','member-edit','site-edit'])$(id).addEventListener('input',()=>dirty.add(id));
window.addEventListener('pagehide',clear);window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()});
(async()=>{try{const rows=await list(),id=Number(new URL(location.href).searchParams.get('workspace'));if(rows.some(w=>Number(w.id)===id)){workspace=id;$('workspace').value=String(id);await load();}say(rows.length?'Choose a workspace or create a disabled one.':'No managed workspace yet. You can create a disabled workspace.');}catch(e){say(e.message,true)}})();
