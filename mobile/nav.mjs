const icon = paths => `<svg viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
const tabs = [
 ['map','Map','index.html','<path d="m3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2zM9 3v16m6-14v16"/>'],
 ['arrests','Daily Arrests','index.html?view=arrests','<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 9h6m-6 4h6m-6 4h4"/>'],
 ['news','News','news.html','<path d="M6 4h14v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8h2m2 0h8m-8 4h8m-8 4h5"/><path d="M6 4v14"/>'],
 ['account','Account','account.html','<circle cx="12" cy="8" r="3.2"/><path d="M5 20v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2"/>'],
 ['privacy','Privacy','privacy.html','<path d="M12 22s7-3.6 7-10V5l-7-3-7 3v7c0 6.4 7 10 7 10z"/><path d="m9 12 2 2 4-4"/>']
];
export function bottomMenu(active){
 const fromMap=active==='map';
 return `<nav class="cw-bottom-menu" aria-label="CrimeWatch main menu">${tabs.map(([id,label,href,path])=>`<a href="${href}" data-tab="${id}"${fromMap&&id==='map'?' id="mapTab" role="button" aria-pressed="true"':fromMap&&id==='arrests'?' id="arrestsTab" role="button" aria-pressed="false"':''}${id===active?' aria-current="page"':''}>${icon(path)}<span>${label}</span></a>`).join('')}</nav>`;
}
