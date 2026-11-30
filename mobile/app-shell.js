const nav=document.querySelector('.cw-bottom-menu');
if(nav){
 const map=document.querySelector('#mapTab'),arrests=document.querySelector('#arrestsTab');
 if(map&&arrests){
  const links=[map,arrests];
  function sync(){
   for(const link of links) {
    if(link.getAttribute('aria-pressed')==='true') link.setAttribute('aria-current','page');
    else link.removeAttribute('aria-current');
   }
   document.body.classList.toggle('cw-arrests-screen',arrests.getAttribute('aria-pressed')==='true');
  }
  if(new URLSearchParams(location.search).get('view')==='arrests'){
   map.setAttribute('aria-pressed','false');arrests.setAttribute('aria-pressed','true');
  }
  for(const link of links){
   link.addEventListener('click',event=>{if(typeof link.onclick==='function'){event.preventDefault();history.replaceState(null,'',link.href);if(window.scrollY>16)window.scrollTo(0,0);}});
   link.addEventListener('keydown',event=>{if(event.key===' '){event.preventDefault();link.click();}});
   new MutationObserver(sync).observe(link,{attributes:true,attributeFilter:['aria-pressed']});
  }
  sync();
 }
}

if(document.body.classList.contains('cw-privacy-screen')){
 const apply=()=>{if(new URLSearchParams(location.search).get('from')==='welcome'||!window.CWHasSession?.()){
  document.body.classList.add('cw-signed-out');document.querySelector('header a').href='welcome.html';
 }};
 Promise.resolve(window.CWReady).then(apply,apply);
}
