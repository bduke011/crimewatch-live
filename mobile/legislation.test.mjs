import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
const html=readFileSync(new URL('../community-ui/texas-legislation.html',import.meta.url),'utf8');
const index=readFileSync(new URL('../community-ui/index.html',import.meta.url),'utf8');
const script=readFileSync(new URL('../community-ui/texas-legislation.js',import.meta.url),'utf8');
const bridge=readFileSync(new URL('./member-bridge.js',import.meta.url),'utf8');
test('app navigation includes the bill directory, both chambers and current statutes',()=>{
 assert.match(index,/href="texas-legislation\.html">News &amp; Legislation</);
 for(const value of ['housefiled','senatefiled','statutes.capitol.texas.gov','BillSearch.aspx','<option value="90R"'])assert.ok(html.includes(value));
});
test('official lookup normalizes a bill number, preserves session and rejects nonbill input',()=>{
 let submit, destination;
 const bill={value:' sb 0237 ',addEventListener(){},setAttribute(){},focus(){},removeAttribute(){}};
 const error={};
 const form={action:'https://capitol.texas.gov/BillLookup/History.aspx',elements:{LegSess:{value:'90R'}},addEventListener(type,handler){submit=handler;}};
 vm.runInNewContext(script,{URL,document:{querySelector:s=>({form,'#cwBill':bill,'#bill-error':error})[s],querySelectorAll:()=>[]},window:{},location:{set href(v){destination=v;}}});
 submit({preventDefault(){}});
 assert.equal(destination,'https://capitol.texas.gov/BillLookup/History.aspx?Bill=SB237&LegSess=90R');
 destination=null;bill.value='arbitrary';submit({preventDefault(){}});assert.equal(destination,null);assert.match(error.textContent,/bill or joint resolution/);
});
test('native references use the browser without the API bearer token',()=>{
 const block=bridge.split('window.CWOpenNewsReference=')[1].split('const originalFetch')[0];
 assert.match(block,/allowed.get\(url.origin\)\?\.has\(url.pathname\)/);
 assert.match(block,/Browser.open\(\{url:url.href\}\)/);
 assert.doesNotMatch(block,/Authorization|Bearer|CapacitorHttp/);
});
