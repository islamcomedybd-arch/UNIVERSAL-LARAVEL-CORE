<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>AI Messaging · Lead Pipeline</title>
<style>
:root{--ink:#172b3a;--muted:#667887;--line:#dce5eb;--brand:#0b5266;--bg:#f5f8fa;--soft:#eef5f7}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
header{height:66px;background:#082d3b;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 22px;gap:12px}header strong{font-size:16px}header nav{display:flex;gap:14px;flex-wrap:wrap}header a{color:#d8edf2;text-decoration:none}
main{max-width:1600px;margin:22px auto;padding:0 18px}.toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}
h1{font-size:23px;margin:0}.toolbar input,.toolbar select,.field input,.field select,.field textarea{border:1px solid var(--line);border-radius:8px;padding:9px 11px;background:#fff;color:var(--ink);font:inherit}
.toolbar .search{min-width:250px;flex:1;max-width:420px}.workspace select{min-width:180px}
.notice{padding:10px 12px;border-radius:8px;background:#fff4df;color:#735116;margin-bottom:14px;display:none}.notice.success{background:#eaf7ef;color:#1e6940}
.metrics{display:grid;grid-template-columns:repeat(5,minmax(150px,1fr));gap:10px;margin:0 0 16px}.metric{background:#fff;border:1px solid var(--line);border-radius:10px;padding:12px}.metric small{display:block;color:var(--muted);font-size:11px}.metric strong{display:block;font-size:19px;margin-top:4px;overflow-wrap:anywhere}.board{display:grid;grid-template-columns:repeat(7,minmax(230px,1fr));gap:12px;align-items:start;overflow-x:auto;padding-bottom:12px}
.column{background:#edf2f5;border:1px solid var(--line);border-radius:12px;min-height:400px;padding:10px}
.column-head{display:flex;justify-content:space-between;align-items:center;padding:4px 3px 10px;font-weight:700}.count{font-size:11px;background:#fff;border-radius:99px;padding:2px 8px;color:var(--muted)}
.lead{background:#fff;border:1px solid var(--line);border-radius:10px;padding:12px;margin-bottom:9px;box-shadow:0 3px 12px #0b304008}
.lead h3{font-size:14px;margin:0 0 3px;overflow-wrap:anywhere}.sub{font-size:11px;color:var(--muted);margin-bottom:8px;overflow-wrap:anywhere}
.pill{display:inline-block;border-radius:99px;background:var(--soft);padding:2px 7px;font-size:10px;color:var(--brand);margin-bottom:8px}
.field{display:flex;flex-direction:column;gap:3px;margin:7px 0}.field label{font-size:11px;color:var(--muted)}.field input,.field select,.field textarea{width:100%;padding:7px;font-size:12px}
.row{display:flex;gap:6px;align-items:center}.row>*{min-width:0;flex:1}
button{border:1px solid var(--line);border-radius:7px;background:#fff;color:var(--ink);padding:7px 9px;cursor:pointer;font:inherit;font-size:12px}
button.primary{background:var(--brand);color:#fff;border-color:var(--brand)}button:disabled{opacity:.45;cursor:not-allowed}
.history{font-size:11px;color:var(--muted);margin-top:8px}.history p{margin:5px 0;padding:6px;background:#f7fafb;border-radius:6px;white-space:pre-wrap;overflow-wrap:anywhere}
.empty{color:var(--muted);font-size:12px;text-align:center;padding:24px 6px}
@media(max-width:900px){.metrics{grid-template-columns:repeat(2,minmax(130px,1fr))}}@media(max-width:700px){main{padding:0 10px;margin:12px auto}header{padding:0 12px}.board{grid-template-columns:repeat(7,minmax(220px,78vw))}}
</style>
</head>
<body>
<header>
<strong>Universal Core · Lead Pipeline</strong>
<nav><a href="{{ url('/admin/ai-messaging/inbox') }}?tenant_id={{ $selectedTenantId }}">Unified Inbox</a><a href="{{ url('/admin/ai-messaging/channels') }}?tenant_id={{ $selectedTenantId }}">Channels</a><a href="{{ url('/dashboard') }}">Dashboard</a></nav>
</header>
<main>
<div class="toolbar">
<h1>Sales pipeline</h1>
<label class="workspace">Workspace
<select id="tenant-select" aria-label="Workspace">
@foreach ($tenants as $tenant)
<option value="{{ $tenant['id'] }}" @selected($tenant['id'] === $selectedTenantId)>{{ $tenant['name'] }}</option>
@endforeach
</select>
</label>
<input id="search" class="search" type="search" placeholder="Search customer, email or contact" aria-label="Search leads">
</div>
<p id="notice" class="notice" role="status"></p>
@if ($canViewAnalytics)
<section id="metrics" class="metrics" aria-label="Lead analytics"><p class="sub">Loading sales metrics…</p></section>
@endif
<section id="board" class="board" aria-label="Lead stages"></section>
</main>
<script>
(() => {
const tenantId=@json($selectedTenantId), canManage=@json($canManage), canViewAnalytics=@json($canViewAnalytics);
const stages=[
 ['new','New'],['qualified','Qualified'],['proposal','Proposal'],['negotiation','Negotiation'],['nurture','Nurture'],['won','Won'],['lost','Lost']
];
const board=document.getElementById('board'), notice=document.getElementById('notice');
let searchTerm='', leads=[], busy=false;
const headers={'Accept':'application/json','Content-Type':'application/json','X-Tenant-ID':String(tenantId),'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content};
const showNotice=(message,success=false)=>{notice.textContent=message;notice.className=success?'notice success':'notice';notice.style.display=message?'block':'none';};
async function api(path,options={}){
 const response=await fetch('/api/ai-messaging/inbox'+path,{credentials:'same-origin',...options,headers:{...headers,...(options.headers||{})}});
 const payload=await response.json().catch(()=>({}));
 if(!response.ok)throw new Error(payload.message||'The request could not be completed.');
 return payload;
}
function el(tag,cls,text){const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=text;return node;}
function render(){
 board.replaceChildren();
 for(const [stage,label] of stages){
  const items=leads.filter(x=>x.lead_stage===stage);
  const col=el('section','column');const head=el('div','column-head');
  head.append(el('span','',label),el('span','count',String(items.length)));col.append(head);
  if(!items.length)col.append(el('p','empty','No leads in this stage.'));
  for(const lead of items)col.append(renderLead(lead));
  board.append(col);
 }
}
function renderLead(lead){
 const card=el('article','lead');
 card.append(el('h3','',lead.customer_name||lead.external_contact_id));
 card.append(el('div','sub',(lead.customer_email||lead.external_contact_id)+' · '+lead.provider));
 card.append(el('span','pill',lead.channel_label||lead.lead_source||'Messaging lead'));
 const source=el('div','sub','Source: '+(lead.lead_source||lead.provider)+' · Last activity: '+(lead.last_message_at?new Date(lead.last_message_at).toLocaleDateString():'—'));
 card.append(source);
 if(canManage){
  const stageField=el('div','field');stageField.append(el('label','','Stage'));
  const stageSelect=document.createElement('select');
  for(const [value,label] of stages){const option=document.createElement('option');option.value=value;option.textContent=label;option.selected=value===lead.lead_stage;stageSelect.append(option);}
  stageField.append(stageSelect);card.append(stageField);
  const valueRow=el('div','row');
  const valueField=el('div','field');valueField.append(el('label','','Estimated value'));
  const valueInput=document.createElement('input');valueInput.type='number';valueInput.min='0';valueInput.step='0.01';valueInput.placeholder='0.00';valueInput.value=lead.lead_value??'';valueField.append(valueInput);
  const currencyField=el('div','field');currencyField.append(el('label','','Currency'));
  const currencyInput=document.createElement('input');currencyInput.maxLength=3;currencyInput.value=lead.lead_currency||'BDT';currencyField.append(currencyInput);
  valueRow.append(valueField,currencyField);card.append(valueRow);
  const save=el('button','primary','Save changes');
  save.addEventListener('click',async()=>{
   save.disabled=true;
   try{const payload={stage:stageSelect.value,value:valueInput.value===''?null:Number(valueInput.value),currency:currencyInput.value.toUpperCase()};
    await api('/conversations/'+lead.id+'/lead',{method:'PATCH',body:JSON.stringify(payload)});
    showNotice('Lead updated.',true);await load();
   }catch(e){showNotice(e.message);}finally{save.disabled=false;}
  });
  card.append(save);
  const noteField=el('div','field');noteField.append(el('label','','Add internal note'));
  const note=document.createElement('textarea');note.rows=2;note.maxLength=5000;note.placeholder='Record a sales note…';noteField.append(note);card.append(noteField);
  const addNote=el('button','','Add note');
  addNote.addEventListener('click',async()=>{
   if(!note.value.trim())return;addNote.disabled=true;
   try{await api('/conversations/'+lead.id+'/lead-notes',{method:'POST',body:JSON.stringify({note:note.value.trim()})});note.value='';showNotice('Note added.',true);await loadActivities(lead.id,history);}
   catch(e){showNotice(e.message);}finally{addNote.disabled=false;}
  });card.append(addNote);
 }else{
  card.append(el('div','sub',lead.lead_value===null?'No estimated value':Number(lead.lead_value).toLocaleString()+' '+lead.lead_currency));
 }
 const history=el('div','history');
 const historyButton=el('button','','Activity history');
 historyButton.addEventListener('click',()=>loadActivities(lead.id,history));
 history.append(historyButton);card.append(history);
 return card;
}
async function loadActivities(id,target){
 try{
  const result=await api('/conversations/'+id+'/lead-activities');
  target.replaceChildren(el('strong','','Recent activity'));
  for(const activity of result.data||[]){
   const item=el('p','',(activity.activity_type||'update').replaceAll('_',' ')+' · '+new Date(activity.created_at).toLocaleString()+(activity.note?'\n'+activity.note:'')+(activity.previous_stage&&activity.new_stage?'\n'+activity.previous_stage+' → '+activity.new_stage:''));
   target.append(item);
  }
  if(!result.data?.length)target.append(el('p','','No activity recorded yet.'));
 }catch(e){showNotice(e.message);}
}
async function loadMetrics(){
 if(!canViewAnalytics)return;
 const target=document.getElementById('metrics');
 try{
  const result=await api('/analytics'), data=result.data||{};
  const values=(items)=> (items||[]).map(x=>Number(x.value).toLocaleString(undefined,{maximumFractionDigits:2})+' '+x.currency).join(' · ')||'—';
  const metrics=[
   ['Total leads',String(data.total_leads??0)],
   ['Win rate',data.win_rate_percent===null?'—':data.win_rate_percent+'%'],
   ['Open pipeline',values(data.open_pipeline_value)],
   ['Won value',values(data.won_value)],
   ['Pending / overdue follow-ups',(data.pending_follow_ups??0)+' / '+(data.overdue_follow_ups??0)]
  ];
  target.replaceChildren();
  for(const [label,value] of metrics){const card=el('article','metric');card.append(el('small','',label),el('strong','',value));target.append(card);}
 }catch(error){target.replaceChildren(el('p','sub','Sales metrics are unavailable: '+error.message));}
}
async function load(){
 if(busy)return;busy=true;
 try{
  const params=new URLSearchParams({per_page:'100'});if(searchTerm)params.set('q',searchTerm);
  const result=await api('/leads?'+params.toString());leads=result.data||[];render();
 }catch(e){showNotice(e.message);}finally{busy=false;}
}
document.getElementById('tenant-select').addEventListener('change',e=>{location.href='?tenant_id='+encodeURIComponent(e.target.value);});
let searchTimer;
document.getElementById('search').addEventListener('input',e=>{clearTimeout(searchTimer);searchTerm=e.target.value.trim();searchTimer=setTimeout(load,250);});
load();loadMetrics();
})();
</script>
</body>
</html>
