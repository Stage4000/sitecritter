const labels={open:'Open',pending:'Pending',resolved:'Resolved'};
const make=(tag,text)=>{const element=document.createElement(tag);element.textContent=text;return element;};
const integer=value=>['number','string'].includes(typeof value)&&/^[1-9][0-9]*$/.test(String(value))&&Number.isSafeInteger(Number(value))?Number(value):null;

/** Transient selection only: never stores drafts, replies or ticket data offline. */
export class SupportBatchTriage {
 constructor({api,reload,canMutate}){
  this.root=document.getElementById('support-batch');this.api=api;this.reload=reload;this.canMutate=canMutate;
  this.scope='';this.generation=0;this.selected=new Map();this.current=new Map();this.agents=new Map();this.reviewed=null;this.pending=false;this.paused=false;
  this.el=id=>document.getElementById('batch-'+id);
  this.el('form').addEventListener('submit',event=>{event.preventDefault();this.review();});
  this.el('apply').onclick=()=>this.apply();this.el('back').onclick=()=>this.back();this.el('recover').onclick=()=>this.recover();
  this.el('clear').onclick=()=>{if(this.pending||this.paused||this.reviewed)return;this.selected.clear();this.el('choices').querySelectorAll('input').forEach(input=>input.checked=false);this.count();this.message('Selection cleared.');};
 }
 message(text,error=false){this.el('feedback').textContent=text;this.el('feedback').dataset.error=String(error);this.el('feedback').setAttribute('role',error?'alert':'status');}
 count(){const elsewhere=[...this.selected.keys()].filter(key=>!this.current.has(key)).length;this.el('count').textContent=this.selected.size?this.selected.size+' of 20 tickets selected.'+(elsewhere?' '+elsewhere+' selections are on other queue pages.':''):'No tickets selected.';this.el('clear').disabled=!this.selected.size||this.pending||this.paused||Boolean(this.reviewed);}
 clearPrivate(){
  ++this.generation;this.scope='';this.selected.clear();this.current.clear();this.agents.clear();this.reviewed=null;this.pending=false;this.paused=false;
  this.el('choices').replaceChildren();this.el('reviewed').replaceChildren();this.el('confirmation').hidden=true;this.el('form').hidden=false;this.el('fields').disabled=false;this.el('review').disabled=false;
  this.el('apply').disabled=false;this.el('back').disabled=false;this.el('recover').hidden=true;this.el('recover').disabled=false;this.el('status').value='keep';
  this.el('assignment').replaceChildren(make('option','Keep each assignment'),make('option','Unassigned'));
  this.el('assignment').options[0].value='keep';this.el('assignment').options[1].value='unassigned';this.message('');this.count();this.root.open=false;this.root.hidden=true;
 }
 sync(scope,tickets,agents){
  if(this.scope!==scope){this.clearPrivate();this.scope=scope;}
  this.root.hidden=false;this.agents=new Map(agents.map(agent=>[String(agent.id),String(agent.name)]));
  const select=this.el('assignment'),old=select.value;
  if(document.activeElement!==select&&!this.reviewed){
   const choices=[['keep','Keep each assignment'],['unassigned','Unassigned'],...this.agents.entries()];
   select.replaceChildren(...choices.map(([value,label])=>{const option=make('option',label);option.value=value;return option;}));
   select.value=[...select.options].some(option=>option.value===old)?old:'keep';
  }
  this.current=new Map();const previous=new Map([...this.el('choices').children].map(label=>[label.dataset.ticket,label]));const rows=[];
  for(const ticket of tickets){
   const id=integer(ticket.id),version=integer(ticket.version);
   if(id===null||version===null||!Object.hasOwn(labels,ticket.status))continue;
   const key=String(id),copy={id,version,subject:String(ticket.subject),status:ticket.status,assigned:ticket.assigned_user_id===null?null:String(ticket.assigned_user_id)};
   this.current.set(key,copy);let label=previous.get(key);
   if(!label){label=make('label','');label.className='support-batch-choice';label.dataset.ticket=key;const input=document.createElement('input');input.type='checkbox';
    input.onchange=()=>{
     if(input.checked){if(this.selected.size>=20){input.checked=false;this.message('Select at most 20 tickets. Clear a selection before choosing another.',true);return;}this.selected.set(key,{...this.current.get(key)});}
     else this.selected.delete(key);this.count();
    };label.append(input,make('span',''));
   }
   label.querySelector('input').checked=this.selected.has(key);label.querySelector('span').textContent='Ticket #'+id+' · '+copy.subject+' · '+labels[copy.status];rows.push(label);
  }
  const container=this.el('choices');for(const oldRow of [...container.children])if(!rows.includes(oldRow))oldRow.remove();
  rows.forEach((row,index)=>{if(container.children[index]!==row)container.insertBefore(row,container.children[index]||null);});this.count();
 }
 agent(value){return value===null?'Unassigned':this.agents.get(String(value))||'Agent #'+value;}
 review(){
  if(this.pending||this.paused)return;
  const status=this.el('status').value,assignment=this.el('assignment').value;
  if(!this.selected.size){this.message('Select at least one ticket before reviewing changes.',true);return;}
  if(status==='keep'&&assignment==='keep'){this.message('Choose a status or assignment change first.',true);return;}
  this.reviewed={tickets:[...this.selected.values()].map(ticket=>({...ticket})),status,assignment};
  this.el('reviewed').replaceChildren(...this.reviewed.tickets.map(ticket=>{
   const item=make('li',''),heading=make('strong','Ticket #'+ticket.id+' · '+ticket.subject);
   const targetStatus=status==='keep'?ticket.status:status,targetAssigned=assignment==='keep'?ticket.assigned:assignment==='unassigned'?null:assignment;
   item.append(heading,make('p','Status: '+labels[ticket.status]+' → '+labels[targetStatus]+'. Assignment: '+this.agent(ticket.assigned)+' → '+this.agent(targetAssigned)+'.'));
   const remove=make('button','Remove ticket #'+ticket.id+' from batch');remove.type='button';remove.dataset.batchRemove='true';
   remove.onclick=()=>{if(this.pending||this.paused)return;this.selected.delete(String(ticket.id));const choice=this.el('choices').querySelector('[data-ticket="'+ticket.id+'"] input');if(choice)choice.checked=false;this.back();this.count();this.message('Ticket #'+ticket.id+' removed. Review the remaining selection again.');};item.append(remove);return item;
  }));
  this.el('fields').disabled=true;this.el('review').disabled=true;this.el('form').hidden=true;this.el('confirmation').hidden=false;this.message('Review every selected ticket before applying this batch.');this.el('heading').focus();
 }
 back(){if(this.pending||this.paused)return;this.reviewed=null;this.el('confirmation').hidden=true;this.el('form').hidden=false;this.el('fields').disabled=false;this.el('review').disabled=false;this.el('apply').disabled=false;this.el('back').disabled=false;this.count();this.el('review').focus();}
 receipt(result,reviewed){
  if(!result||!Array.isArray(result.tickets)||result.tickets.length!==reviewed.tickets.length||!Number.isInteger(result.updated)||!Number.isInteger(result.unchanged))return false;
  const originals=new Map(reviewed.tickets.map(ticket=>[ticket.id,ticket])),seen=new Set();let changed=0;
  for(const row of result.tickets){
   const id=integer(row?.id),original=originals.get(id);if(!original||seen.has(id)||integer(row.workspace_id)!==Number(this.scope.split(':')[0]))return false;seen.add(id);
   const status=reviewed.status==='keep'?original.status:reviewed.status;
   const assigned=reviewed.assignment==='keep'?original.assigned:reviewed.assignment==='unassigned'?null:reviewed.assignment;
   if(!Object.hasOwn(row,'assigned_user_id'))return false;
   const actualAssigned=row.assigned_user_id===null?null:integer(row.assigned_user_id);
   if(row.assigned_user_id!==null&&actualAssigned===null)return false;
   if(row.subject!==original.subject||row.status!==status||(assigned===null?actualAssigned!==null:actualAssigned!==integer(assigned)))return false;
   const difference=original.status!==status||original.assigned!==assigned;
   if(integer(row.version)!==original.version+Number(difference))return false;changed+=Number(difference);
  }
  return result.updated===changed&&result.unchanged===reviewed.tickets.length-changed;
 }
 async apply(){
  if(this.pending||this.paused||!this.reviewed)return;
  if(!this.canMutate()){this.message('Finish the current pending inbox operation before applying ticket changes.',true);return;}
  const reviewed=this.reviewed,generation=this.generation;this.pending=true;this.el('apply').disabled=true;this.el('back').disabled=true;this.message('Saving the reviewed ticket changes…');
  this.el('reviewed').querySelectorAll('[data-batch-remove]').forEach(button=>button.disabled=true);
  let result,timer;
  try{result=await Promise.race([this.api('batch-update',{tickets:reviewed.tickets.map(({id,version})=>({id,version})),status:reviewed.status,assignment:reviewed.assignment}),new Promise((resolve,reject)=>{timer=setTimeout(()=>reject(Error('Batch confirmation timed out.')),20000);})]);if(!this.receipt(result,reviewed))throw Error('Unconfirmed batch receipt.');}
  catch(error){if(generation!==this.generation)return;this.pending=false;this.paused=true;this.el('recover').hidden=false;this.message(error.status===409?'A selected ticket changed. Nothing in this batch was updated. Clear the selection, reload and review current tickets.':'The batch result could not be confirmed. Keep this copy open and reload the queue before reviewing another change. No automatic retry will run.',true);return;}
  finally{clearTimeout(timer);}
  if(generation!==this.generation)return;
  this.pending=false;this.selected.clear();this.el('choices').querySelectorAll('input').forEach(input=>input.checked=false);this.back();this.count();
  this.message(result.updated+' tickets updated; '+result.unchanged+' already matched.');
  try{await this.reload();}catch{if(generation===this.generation)this.message('Ticket changes were saved, but the queue could not reload. Refresh the inbox to see current tickets.',true);}
 }
 async recover(){
  if(this.pending)return;const generation=this.generation;this.el('recover').disabled=true;
  try{await this.reload();if(generation!==this.generation)return;this.paused=false;this.reviewed=null;this.selected.clear();this.el('confirmation').hidden=true;this.el('form').hidden=false;this.el('fields').disabled=false;this.el('review').disabled=false;this.el('apply').disabled=false;this.el('back').disabled=false;this.el('recover').hidden=true;this.el('choices').querySelectorAll('input').forEach(input=>input.checked=false);this.count();this.message('Selection cleared. Review the current queue before choosing another change.');}
  catch{if(generation===this.generation)this.message('The queue could not reload. Keep this copy open and try reloading again.',true);}
  finally{if(generation===this.generation)this.el('recover').disabled=false;}
 }
}
