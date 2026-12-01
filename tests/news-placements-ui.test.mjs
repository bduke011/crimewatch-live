import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source=name=>readFileSync(new URL('../community-ui/'+name,import.meta.url),'utf8');
function fake(tag='div'){
 return {tag,children:[],dataset:{},events:{},textContent:'',append(...items){this.children.push(...items);},replaceChildren(...items){this.children=items;},addEventListener(name,fn){this.events[name]=fn;},focus(){this.focused=true;},classList:{add(){},remove(){}},querySelector(sel){const key=sel.match(/data-slot="([^"]+)"/)?.[1];return key?this.children.find(e=>e.dataset.slot===key)?.children.find(e=>e.tag==='select'):null;}};
}
const settle=()=>new Promise(resolve=>setImmediate(resolve));
test('owner dropdown and drag/drop build a draft; saved layout is explicit and CSRF protected',async()=>{
 const board=fake(), status=fake(), palette=fake(), slots=fake(), save=fake();
 const nodes={'[role="status"]':status,'[data-ad-palette]':palette,'[data-ad-placements]':slots,'[data-ad-save]':save};
 board.querySelector=selector=>nodes[selector];
 const slotsList={'news-top':'Top banner','news-left':'Left sidebar','news-right':'Right sidebar','news-inline':'Between stories'};
 const config={layout:{revision:0,slots:Object.fromEntries(Object.keys(slotsList).map(k=>[k,null]))},slots:slotsList,csrf:'fixture-token',
  ads:[{id:7,business:'Local hardware',headline:'Open Saturday',status:'active'}]};
 const calls=[];
 const fetch=async(url,options)=>{calls.push([url,options]);return {ok:true,json:async()=>options.method?{layout:{...JSON.parse(options.body),revision:1}}:config};};
 vm.runInNewContext(source('news-placement-editor.js'),{document:{querySelector:()=>board,createElement:fake},fetch});
 await settle();
 assert.deepEqual(slots.children.map(x=>x.dataset.slot),Object.keys(slotsList));
 assert.equal(save.disabled,true);
 let types=['application/x-crimewatch-ad'];const transfer={types,getData:()=> '7',setData(){}};
 slots.children[1].events.drop({preventDefault(){},dataTransfer:transfer});
 const select=slots.children[2].children[1];select.value='7';select.events.change();
 assert.equal(calls.length,1,'placing ads should not save without a click');
 assert.equal(save.disabled,false);
 await save.events.click();
 assert.equal(calls[1][1].headers['X-CSRF-Token'],'fixture-token');
 assert.deepEqual(JSON.parse(calls[1][1].body),{revision:0,slots:{'news-top':null,'news-left':7,'news-right':7,'news-inline':null}});
 assert.equal(save.disabled,true);
});
test('reader displays labeled ads using textContent and local image paths, leaving empty slots hidden',async()=>{
 const top=fake(), inline=fake();top.hidden=true;inline.hidden=true;
 const root={dataset:{county:'polk'},querySelector:s=>s.includes('news-top')?top:s.includes('news-inline')?inline:null};
 const malicious='<img src=x onerror=alert(1)>';
 const fetch=async(url)=>{assert.match(url,/county=polk$/);return {ok:true,json:async()=>({ads:{'news-top':{business:'Local store',headline:malicious,image:'x.png'}}})};};
 vm.runInNewContext(source('news-placement-reader.js'),{document:{querySelector:()=>root,createElement:fake},fetch});
 await settle();
 assert.equal(top.hidden,false);
 assert.equal(inline.hidden,true);
 assert.deepEqual(top.children[0].children.map(el=>el.textContent),['Advertisement',malicious,'Local store']);
});
