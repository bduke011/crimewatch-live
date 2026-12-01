const byId=id=>document.getElementById(id);
const edition=new URLSearchParams(location.search).get('edition')==='texas'?'texas':'local';
const list=byId('story-list'), article=byId('article'), status=byId('news-status'), filters=byId('county-filter');
const areas={polk:'Polk County','san-jacinto':'San Jacinto County',texas:'Texas News'};
const dateFormat=new Intl.DateTimeFormat('en-US',{dateStyle:'medium',timeZone:'America/Chicago'});
let stories=[], county=edition==='texas'?'texas':'', attempt=0, lastFocus=null;
function el(tag,text,className){const e=document.createElement(tag);if(text)e.textContent=text;if(className)e.className=className;return e;}
function date(value){const d=new Date(value);return Number.isFinite(+d)?dateFormat.format(d):'';}
function image(story,showCaption){
 if(!story.photo||!(/^[a-f0-9]{64}$/).test(story.id))return null;
 const figure=el('figure',null,'cw-story-photo');
 const photo=el('img'); photo.alt=story.photo.alt||'';photo.setAttribute('data-native-image','news-photo.php?story='+story.id);
 photo.addEventListener('error',()=>figure.remove(),{once:true});figure.append(photo);
 if(showCaption){const caption=[story.photo.caption,story.photo.credit?'Photo: '+story.photo.credit:''].filter(Boolean).join(' · ');if(caption)figure.append(el('figcaption',caption));}
 return figure;
}
function meta(story){const m=el('p',null,'cw-story-meta');m.append(el('span',areas[story.county]||'News'),el('time',date(story.publishedAt)));return m;}
function originalSource(story){
 if(typeof story.sourceUrl!=='string'||!window.CWOpenOriginalSource)return null;
 let url;
 try{url=new URL(story.sourceUrl);}catch{return null;}
 if(url.protocol!=='https:'||url.username||url.password)return null;
 const block=el('div',null,'cw-story-original');
 const button=el('button','Open original source ↗','cw-story-back');button.type='button';
 const error=el('p',null,'cw-story-source');error.setAttribute('role','status');
 button.onclick=async()=>{
  button.disabled=true;error.textContent='';
  try{await window.CWOpenOriginalSource(url.href);}
  catch{error.textContent='Couldn’t open the original source. Try again.';}
  finally{button.disabled=false;}
 };
 block.append(button,error);
 return block;
}
function showList(){
 article.hidden=true;article.replaceChildren();byId('edition').hidden=false;
 if(lastFocus?.isConnected){lastFocus.focus({preventScroll:true});lastFocus=null;}
}
function showRoute(){
 const story=stories.find(s=>'#'+s.id===location.hash);
 if(!story){showList();return;}
 byId('edition').hidden=true;article.hidden=false;article.replaceChildren();
 const back=el('button','‹  Back to stories','cw-story-back');back.type='button';back.onclick=()=>{history.replaceState(null,'',location.pathname+location.search);showList();};
 const title=el('h2',story.title);title.tabIndex=-1;
 article.append(back,meta(story),title);
 const photo=image(story,true);if(photo)article.append(photo);
 article.append(el('p',story.summary,'cw-story-copy'),el('p',[story.source,date(story.issuedAt)].filter(Boolean).join(' · '),'cw-story-source'));
 const original=originalSource(story);if(original)article.append(original);
 window.scrollTo(0,0);title.focus({preventScroll:true});
}
function render(){
 list.replaceChildren();for(const [i,story] of stories.entries()){
  const card=el('article',null,'cw-story-card'+(i===0?' cw-story-lead':''));
  const photo=image(story,false);if(photo)card.append(photo);
  const content=el('div',null,'cw-story-card-body');
  const title=el('h3'),link=el('a',story.title);link.href='#'+story.id;
  link.onclick=()=>{lastFocus=link;};
  title.append(link);content.append(meta(story),title,el('p',story.summary,'cw-story-preview'),el('span','Read story  ›','cw-story-action'));card.append(content);list.append(card);
 }
}
async function load(){
 const id=++attempt;status.hidden=false;status.textContent='Loading stories…';
 try{
  const result=await fetch('member-news-api.php?county='+encodeURIComponent(county),{cache:'no-store'});
  if(id!==attempt)return;
  if(result.status===401){if(window.CW_NATIVE)await window.CWClearSession();location.replace('welcome.html');return;}
  if(!result.ok)throw Error('Unavailable');
  const data=await result.json();
  if(id!==attempt)return;
  if(!Array.isArray(data.stories))throw Error('Invalid response');
  stories=data.stories.filter(s=>s&&/^[a-f0-9]{64}$/.test(s.id)&&typeof s.title==='string'&&typeof s.summary==='string'&&(county?s.county===county:['polk','san-jacinto'].includes(s.county)));
  status.hidden=stories.length>0;status.textContent='No published stories in this edition yet.';
  render();showRoute();
 }catch{
  if(id!==attempt)return;
  status.textContent='Couldn’t load the News Desk. Tap Refresh to try again.';
 }
}
if(edition==='texas'){
 filters.hidden=true;byId('edition-title').textContent='Latest Texas news';
 document.querySelector('[data-edition="local"]').removeAttribute('aria-current');document.querySelector('[data-edition="texas"]').setAttribute('aria-current','page');
}
byId('refresh-news').onclick=load;
for(const button of filters.querySelectorAll('button'))button.onclick=()=>{
 county=button.dataset.county;
 for(const option of filters.querySelectorAll('button'))option.setAttribute('aria-pressed',String(option===button));
 stories=[];list.replaceChildren();void load();
};
addEventListener('hashchange',showRoute);
await load();
