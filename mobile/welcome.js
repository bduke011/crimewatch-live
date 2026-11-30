(async()=>{
 try{
  await window.CWReady;
  if(window.CWHasSession?.()) location.replace('index.html');
 }catch{}
})();
