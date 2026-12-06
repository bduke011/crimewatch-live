import {mkdir,readFile,writeFile,readdir,cp} from 'node:fs/promises';
import {existsSync} from 'node:fs';
import {build} from 'esbuild';
import sharp from 'sharp';
await mkdir('dist-mobile',{recursive:true});
for(const file of await readdir('public')) {
 if(!/\.(html|css|js|svg)$/.test(file))continue;
 let content=await readFile('public/'+file,'utf8');
 if(file.endsWith('.html')) {
  content=content.replace('width=device-width,initial-scale=1','width=device-width,initial-scale=1,viewport-fit=cover');
  content=content.replace(/https:\/\/unpkg.com\/leaflet@1.9.4\/dist\//g,'vendor/leaflet/').replace(/https:\/\/unpkg.com\/leaflet.markercluster@1.5.3\/dist\//g,'vendor/cluster/');
  content=content.replace(/\s+integrity="[^"]*"/g,'');
  content=content.replace('</head>','<link rel="stylesheet" href="mobile.css"><script src="mobile.js"></script></head>');
  if(file==='index.html')content=content.replace(/<h3>Privacy<\/h3><p>[\s\S]*?<\/p>/,'<h3>Privacy</h3><p>No account is needed. Searches are sent to CrimeWatch’s server to search public records. Saved reports stay on this device. If you enable alerts, your chosen area, notification token, and watched report IDs are sent to CrimeWatch. Map tiles load from OpenStreetMap; map software and the interface are bundled with the app. There are no advertising or analytics trackers. The web host may retain normal access logs. <a href="privacy.html">Read the app privacy information</a>.</p>');
 }
 if(file==='app.js') content=(content+'\n'+await readFile('mobile/map-location.js','utf8')).replace("state.selectedRecord=r;","state.selectedRecord=r;document.dispatchEvent(new CustomEvent('crimewatch:detail',{detail:r}));");
 if(file.endsWith('.css'))content=content.replace(/@import\s+url\([^)]*fonts.googleapis[^)]*\);?/g,'');
 await writeFile('dist-mobile/'+file,content);
}
for(const file of ['saved.html','privacy.html','settings.html','mobile.css'])await cp('mobile/'+file,'dist-mobile/'+file);
await mkdir('dist-mobile/vendor',{recursive:true});
await cp('node_modules/leaflet/dist','dist-mobile/vendor/leaflet',{recursive:true});
await cp('node_modules/leaflet.markercluster/dist','dist-mobile/vendor/cluster',{recursive:true});
await cp('node_modules/leaflet/LICENSE','dist-mobile/vendor/leaflet/LICENSE');
await cp('node_modules/leaflet.markercluster/MIT-LICENCE.txt','dist-mobile/vendor/cluster/MIT-LICENCE.txt');
await build({entryPoints:['mobile/bridge.js'],bundle:true,format:'iife',outfile:'dist-mobile/mobile.js',target:'safari15',minify:true});
await mkdir('mobile/assets',{recursive:true});
const svg='<svg xmlns="http://www.w3.org/2000/svg" width="1024" height="1024" viewBox="0 0 1024 1024"><rect width="1024" height="1024" fill="#080e18"/><circle cx="512" cy="512" r="352" fill="#102536"/><path d="M735 288a316 316 0 1 0 0 448M512 334v178l196-112" fill="none" stroke="#6ce5ed" stroke-width="65" stroke-linecap="round"/><circle cx="512" cy="512" r="48" fill="#6ce5ed"/></svg>';
await sharp(Buffer.from(svg)).png().toFile('mobile/assets/AppIcon.png');
const splashIcon=await sharp(Buffer.from(svg)).resize(420,420).png().toBuffer();
const splash=await sharp({create:{width:2732,height:2732,channels:3,background:'#080e18'}}).composite([{input:splashIcon,gravity:'centre'}]).png().toBuffer();
for(const name of ['splash-2732x2732.png','splash-2732x2732-1.png','splash-2732x2732-2.png'])await writeFile('ios/App/App/Assets.xcassets/Splash.imageset/'+name,splash);
await cp('mobile/assets/AppIcon.png','ios/App/App/Assets.xcassets/AppIcon.appiconset/AppIcon-512@2x.png');
if(existsSync('android/app/src/main/res')){
 const res='android/app/src/main/res';
 const launchers={mdpi:48,hdpi:72,xhdpi:96,xxhdpi:144,xxxhdpi:192};
 const foregrounds={mdpi:108,hdpi:162,xhdpi:216,xxhdpi:324,xxxhdpi:432};
 for(const [density,size] of Object.entries(launchers)){
  const dir=`${res}/mipmap-${density}`;
  await mkdir(dir,{recursive:true});
  const icon=await sharp(Buffer.from(svg)).resize(size,size).png().toBuffer();
  await writeFile(`${dir}/ic_launcher.png`,icon);
  await writeFile(`${dir}/ic_launcher_round.png`,icon);
 }
 for(const [density,size] of Object.entries(foregrounds)){
  const mark=Math.round(size*0.62);
  const glyph=await sharp(Buffer.from(svg)).resize(mark,mark).png().toBuffer();
  const plate=await sharp({create:{width:size,height:size,channels:4,background:'#080e18'}}).composite([{input:glyph,gravity:'centre'}]).png().toBuffer();
  await writeFile(`${res}/mipmap-${density}/ic_launcher_foreground.png`,plate);
 }
 const splashes={
  'drawable/splash.png':[480,320],
  'drawable-port-mdpi/splash.png':[320,480],'drawable-port-hdpi/splash.png':[480,800],'drawable-port-xhdpi/splash.png':[720,1280],'drawable-port-xxhdpi/splash.png':[960,1600],'drawable-port-xxxhdpi/splash.png':[1280,1920],
  'drawable-land-mdpi/splash.png':[480,320],'drawable-land-hdpi/splash.png':[800,480],'drawable-land-xhdpi/splash.png':[1280,720],'drawable-land-xxhdpi/splash.png':[1600,960],'drawable-land-xxxhdpi/splash.png':[1920,1280]
 };
 for(const [name,[width,height]] of Object.entries(splashes)){
  const mark=Math.round(Math.min(width,height)*0.36);
  const glyph=await sharp(Buffer.from(svg)).resize(mark,mark).png().toBuffer();
  const image=await sharp({create:{width,height,channels:3,background:'#080e18'}}).composite([{input:glyph,gravity:'centre'}]).png().toBuffer();
  await mkdir(`${res}/${name.slice(0,name.lastIndexOf('/'))}`,{recursive:true});
  await writeFile(`${res}/${name}`,image);
 }
}
console.log('Bundled CrimeWatch: local UI, local map libraries, HTTPS data transport, saved reports.');
