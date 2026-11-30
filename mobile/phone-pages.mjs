import {bottomMenu} from './nav.mjs';
const header=label=>'<header class="cw-app-header"><a href="index.html" class="cw-brand"><span class="cw-brand-mark" aria-hidden="true">◎</span>CrimeWatch</a>'+label+'</header>';
export function phonePage(html,filename){
 const settings={
  'index.html':['map','cw-map-screen cw-checking-entry'],
  'account.html':['account','cw-account-screen cw-signed-out'],
  'privacy.html':['privacy','cw-privacy-screen'],
  'news.html':['news','cw-native-news'],
  'texas-legislation.html':['news','cw-native-news cw-legislation']
 }[filename];
 if(!settings)return html;
 if(filename==='index.html'){
  html=html.replace(/<header>[\s\S]*?<\/header>/,header('<button id="about">About reports</button>'))
   .replace(/<nav aria-label="Main views">[\s\S]*?<\/nav>/,'<p id="connection" role="status">Connecting to the report archive…</p>')
   .replace('KNOW WHAT’S HAPPENING NEAR YOU','YOUR COMMUNITY')
   .replace('<h1>A closer look at home.</h1><p>Local reports, mapped. Daily arrests, in one place.</p>','<h1><span class="cw-map-title-map">Activity Map</span><span class="cw-map-title-arrests">Daily Arrests</span></h1><p class="cw-map-desc-map">Explore reported activity near you.</p><p class="cw-map-desc-arrests">Browse published booking reports by county.</p>')
   .replace(/<\/p><a class="admin-link"[\s\S]*?<\/footer>/,'</p></footer>');
 }
 if(filename==='account.html'){
  html=html.replace(/<header>[\s\S]*?<\/header>/,header('<a class="cw-auth-back" href="welcome.html">Welcome</a>'))
   .replace('YOUR COMMUNITY, REMEMBERED','WELCOME BACK')
   .replace('<h1>Your reader account</h1>','<h1>Sign In</h1>')
   .replace('Set or reset password</button>','Forgot Password?</button>')
   .replace('Create an account</button>','Create Account</button>')
   .replace('I have read the <a href="privacy.html">privacy notice</a>. This creates a reader account if I am new.','I have read the <a href="privacy.html">privacy notice</a>.')
   .replace('<button id="backToSignIn"','<button id="requestNewCode" type="button" hidden>Request a new code</button><button id="backToSignIn"');
 }
 if(filename==='texas-legislation.html'){
  html=html.replace(/<link rel="stylesheet" href="texas-legislation.css[^"]*">/,'<link rel="stylesheet" href="news-mobile.css">')
   .replace(/<header[\s\S]*?<\/header>/,header('<span class="cw-header-label">TEXAS CAPITOL</span>'))
   .replace('<main>','<main class="cw-news-main">')
   .replace('class="mast"','class="cw-news-hero"').replace('class="eyebrow"','class="cw-kicker"')
   .replace('<section aria-labelledby="find-bill">','<nav class="cw-news-segments" aria-label="News editions"><a href="news.html">Local</a><a href="news.html?edition=texas">Texas</a><a href="texas-legislation.html" aria-current="page">Legislation</a></nav><p id="reference-error" role="status"></p><section aria-labelledby="find-bill">')
   .replaceAll('<section aria-labelledby=','<section class="cw-leg-panel" aria-labelledby=')
   .replaceAll('class="grid"','class="cw-leg-links"')
   .replace('Open official bill history','View official bill history')
   .replace('Browse every subject directly at the Texas Legislature.','Official links open in a sheet you can close to return here.');
 }
 return html.replace(/<body(?: class="[^"]*")?>/,'<body class="member-mobile '+settings[1]+'">')
  .replace('</body>',bottomMenu(settings[0])+'<script type="module" src="app-shell.js"></script></body>');
}
