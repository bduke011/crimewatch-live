import assert from 'node:assert/strict';
import test from 'node:test';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {phonePage} from './phone-pages.mjs';
const read=p=>readFileSync(p,'utf8');
test('app menu order, active tab, and all destinations are bundled inside the app',()=>{
 for(const [source,page,current] of [['community-ui/index.html','index.html','map'],['community-ui/account.php','account.html','account'],['community-ui/privacy.html','privacy.html','privacy'],['mobile/news.html','news.html','news'],['community-ui/texas-legislation.html','texas-legislation.html','news']]){
  const html=phonePage(read(source),page);
  const nav=html.split('<nav class="cw-bottom-menu"')[1].split('</nav>')[0];
  assert.deepEqual([...nav.matchAll(/data-tab="([^"]+)"/g)].map(m=>m[1]),['map','arrests','news','account','privacy']);
  assert.match(nav,new RegExp('data-tab="'+current+'"[^>]*aria-current="page"'));
  assert.doesNotMatch(nav,/https?:|news\.php/);
 }
 const legislation=phonePage(read('community-ui/texas-legislation.html'),'texas-legislation.html');
 assert.doesNotMatch(legislation,/crimewatch\.live\/local\/news\.php/);
 assert.match(legislation,/news\.html\?edition=texas/);
});
test('welcome provides distinct sign-in, sign-up, and reset entry points; returning users skip it',async()=>{
 const html=read('mobile/welcome.html');
 for(const route of ['signin','signup','reset'])assert.ok(html.includes('account.html?entry='+route));
 assert.doesNotMatch(html,/checkout|subscribe/i);
 for(const signedIn of [true,false]){
  let destination='';
  await vm.runInNewContext(read('mobile/welcome.js'),{window:{CWReady:Promise.resolve(),CWHasSession:()=>signedIn},location:{replace:p=>destination=p}});
  assert.equal(destination,signedIn?'index.html':'');
 }
});
test('news only uses the app member API and no longer routes to the host website',()=>{
 const source=read('mobile/news.js');
 assert.match(source,/fetch\('member-news-api\.php\?county='/);
 assert.doesNotMatch(source,/innerHTML|Browser\.open|https:|window\.open/);
 assert.match(source,/response|Array\.isArray\(data\.stories\)/);
 const bridge=read('mobile/member-bridge.js');
 assert.match(bridge,/'member-news-api\.php'/);assert.match(bridge,/\/local\/news-photo\.php/);
 assert.doesNotMatch(bridge.split('window.CWOpenNewsReference=')[1].split('const originalFetch')[0],/crimewatch\.live|Authorization|Bearer/);
});
test('Forgot Password opens reset directly, requests an email code, and returns to reports after verifying',async()=>{
 const els={};const email={value:'reader@example.test'},password={value:'a test password'},code={value:'01234567'};
 const button={disabled:false};
 const ele=id=>els[id]??={hidden:false,textContent:'',classList:{toggle(){},add(){}},elements:{name:{value:''},area:{value:'polk',replaceChildren(){}},email,password,confirmPassword:{value:'a test password'},agree:{checked:true},code},reset(){},scrollIntoView(){},insertBefore(){},querySelector(){return button;}};
 const requests=[];let next='',stored='';
 const ctx={URLSearchParams,Option:class{},location:{hash:'',search:'?entry=reset',replace:value=>next=value},localStorage:{setItem(){}},document:{body:ele('body'),createElement:()=>ele('new'),getElementById:ele},window:{CW_NATIVE:true,CWNotificationStatus:async()=>false,CWStoreSession:async t=>stored=t},fetch:async(url,opt={})=>{
  if(opt.body)requests.push([url,JSON.parse(opt.body)]);
  const data=url.includes('catalog')?{counties:[{id:'polk',label:'Polk',active:true}]}:url.includes('request-password')?{challenge:'fixture'}:url.includes('confirm-password')?{token:'fixture-token',reader:{email:'reader@example.test',name:'',area:'polk'}}:{reader:null};
  return {ok:true,json:async()=>data};
 }};
 vm.runInNewContext(read('mobile/member-account.js'),ctx);
 await new Promise(r=>setTimeout(r,0));
 assert.equal(ele('passwordTitle').textContent,'Reset Password');assert.equal(ele('signIn').hidden,true);
 await ele('passwordForm').onsubmit({preventDefault(){},target:ele('passwordForm')});
 assert.equal(ele('passwordCodeForm').hidden,false);
 assert.equal(requests[0][0],'reader-auth-api.php?action=request-password');assert.equal(requests[0][1].native,true);
 await ele('passwordCodeForm').onsubmit({preventDefault(){},target:ele('passwordCodeForm')});
 assert.equal(requests[1][0],'reader-auth-api.php?action=confirm-password');assert.equal(requests[1][1].challenge,'fixture');assert.equal(requests[1][1].code,'01234567');
 assert.equal(stored,'fixture-token');assert.equal(next,'index.html');
});
