(() => {
 const root=document.querySelector('[data-news-placements]');
 if(!root)return;
 const slots=['news-top','news-left','news-right','news-inline'];
 const county=root.dataset.county||'all';
 if(!['all','polk','san-jacinto','texas'].includes(county))return;
 const element=(tag,value,cls)=>{const el=document.createElement(tag);if(value)el.textContent=value;if(cls)el.className=cls;return el;};
 async function render(){
  try{
   const response=await fetch('news-placement-api.php?action=display&county='+encodeURIComponent(county),{cache:'no-store',credentials:'same-origin'});
   if(!response.ok)return;
   const {ads}=await response.json();
   for(const slot of slots){
    const ad=ads?.[slot], target=root.querySelector('[data-news-ad-slot="'+slot+'"]');
    if(!target||!ad||typeof ad.headline!=='string'||typeof ad.business!=='string')continue;
    const card=element('div','','cwe-sponsored-card');
    const label=element('span','Advertisement','cwe-ad-label');
    card.append(label);
    if(typeof ad.image==='string'&&/^[a-f0-9]{48}\.(jpg|png|webp)$/.test(ad.image)){
     const photo=element('img');photo.alt='';photo.loading='lazy';photo.decoding='async';photo.src='ads-image.php?file='+encodeURIComponent(ad.image);card.append(photo);
    }
    card.append(element('strong',ad.headline,'cwe-ad-headline'),element('span',ad.business,'cwe-ad-business'));
    if(typeof ad.body==='string'&&ad.body){
     const details=element('details');details.append(element('summary','About this advertiser'),element('p',ad.body));card.append(details);
    }
    target.replaceChildren(card);target.hidden=false;
   }
  }catch{/** Advertising failure must not interrupt news. */}
 }
 void render();
})();