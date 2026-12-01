(() => {
 const board=document.querySelector('[data-news-placement-editor]');
 if(!board)return;
 const endpoint='news-placement-api.php?action=editor';
 const status=board.querySelector('[role="status"]');
 const palette=board.querySelector('[data-ad-palette]');
 const slots=board.querySelector('[data-ad-placements]');
 const save=board.querySelector('[data-ad-save]');
 let config, current, saving=false;
 const element=(tag,value)=>{const el=document.createElement(tag); if(value)el.textContent=value;return el;};
 const describe=ad=>[ad.business, ad.headline, ad.status==='active'?'':ad.status].filter(Boolean).join(' · ');
 const adFor=id=>config.ads.find(ad=>Number(ad.id)===id);
 function change(slot,id){current.slots[slot]=id;renderSlots();sync();slots.querySelector('[data-slot="'+slot+'"] select')?.focus();}
 function sync(){save.disabled=saving||!current||JSON.stringify(current.slots)===JSON.stringify(config.layout.slots);}
 function renderSlots(){
  slots.replaceChildren();
  for(const [slot,title] of Object.entries(config.slots)){
   const panel=element('div');panel.dataset.slot=slot;panel.className='cwe-layout-slot';
   const label=element('label',title);const select=element('select');select.id='cwe-'+slot;label.htmlFor=select.id;
   const empty=element('option','No ad');empty.value='';select.append(empty);
   for(const ad of config.ads){const option=element('option',describe(ad));option.value=String(ad.id);select.append(option);}
   select.value=current.slots[slot]??'';select.addEventListener('change',()=>change(slot,select.value?Number(select.value):null));
   panel.addEventListener('dragover',e=>{if(e.dataTransfer.types.includes('application/x-crimewatch-ad')){e.preventDefault();e.dataTransfer.dropEffect='copy';panel.classList.add('cwe-dragover');}});
   panel.addEventListener('dragleave',()=>panel.classList.remove('cwe-dragover'));
   panel.addEventListener('drop',e=>{panel.classList.remove('cwe-dragover');if(!e.dataTransfer.types.includes('application/x-crimewatch-ad'))return;e.preventDefault();const id=Number(e.dataTransfer.getData('application/x-crimewatch-ad'));if(Number.isSafeInteger(id)&&adFor(id))change(slot,id);});
   panel.append(label,select);slots.append(panel);
  }
 }
 async function request(options){
  const response=await fetch(endpoint,{cache:'no-store',credentials:'same-origin',...options});
  const data=await response.json();
  if(!response.ok)throw new Error(data.error||'Could not update ad placements.');
  return data;
 }
 async function load(){
  try {
   config=await request();
   current=JSON.parse(JSON.stringify(config.layout));
   palette.replaceChildren();
   for(const ad of config.ads){
    const item=element('li',describe(ad));item.draggable=true;
    item.addEventListener('dragstart',e=>{e.dataTransfer.setData('application/x-crimewatch-ad',String(ad.id));e.dataTransfer.effectAllowed='copy';});
    palette.append(item);
   }
   if(config.ads.length===0)palette.append(element('li','Create an ad in the Advertising Desk first.'));
   renderSlots();sync();status.textContent='';
  }catch(error){status.textContent=error.message;}
 }
 save.addEventListener('click',async()=>{
  if(save.disabled)return;
  saving=true;sync();status.textContent='Saving placement…';
  const next=JSON.parse(JSON.stringify(current));
  try{
   const result=await request({method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':config.csrf},body:JSON.stringify(next)});
   config.layout=result.layout;current.revision=result.layout.revision;status.textContent='News ad placements saved.';
  }catch(error){status.textContent=error.message;}
  finally{saving=false;sync();}
 });
 void load();
})();