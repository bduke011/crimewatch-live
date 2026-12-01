<?php
declare(strict_types=1);
require_once __DIR__.'/member-lib.php';
require_once __DIR__.'/newsdesk-lib.php';
require_once __DIR__.'/daily-edition-core.php';

header('Cache-Control: private, no-store');
header('Vary: Cookie');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','HEAD','POST'],true)){header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
try{cw_session();$reader=cw_reader();}
catch(Throwable $e){http_response_code(503);header('Content-Type: text/plain; charset=utf-8');echo 'Sign-in is temporarily unavailable.';exit;}
if(!$reader || !isset($reader['id']) || (int)$reader['id']<1){
    if($method==='POST'){http_response_code(401);exit;}
    header('Location: account.php',true,303);exit;
}
$readerId=(int)$reader['id'];
$displayName='';
$profileName=$reader['name']??null;
if(is_string($profileName)&&!str_contains($profileName,'@')&&preg_match('/^\s*([^\s\p{C}]{1,24})(?=\s|$)/u',$profileName,$nameParts)===1){
    $displayName=$nameParts[1];
}
$prefCounty=cwde_read_county($reader['area']??null);
$now=time();$day=cwde_local_date($now);
$csrf=$_SESSION['csrf']??'';
if(!is_string($csrf)||strlen($csrf)<32){$csrf=bin2hex(random_bytes(32));$_SESSION['csrf']=$csrf;}
$prefError='';$newsError=false;
$saved=$method==='GET'&&!array_key_exists('story',$_GET)&&($_SESSION['cw_de_saved_reader']??null)===$readerId;
if($saved)unset($_SESSION['cw_de_saved_reader']);
$prefs=['county'=>$prefCounty,'sections'=>CWDE_DEFAULT];
try {
    $db=cwde_prefs_database();
    $prefs=cwde_prefs_read($db,$readerId,$prefCounty);
    if($method==='POST'){
        $posted=$_POST['csrf']??null;
        if(!is_string($posted)||!hash_equals($csrf,$posted)){
            http_response_code(403);$prefError='Your session changed. Refresh this page and try again.';
        }else{
            $county=$_POST['county']??null;
            if(!is_string($county)||!isset(CWDE_COUNTIES[$county]))throw new InvalidArgumentException('Choose a coverage area.');
            $sections=cwde_read_sections($_POST['sections']??null,true);
            cwde_prefs_save($db,$readerId,$county,$sections);
            $_SESSION['cw_de_saved_reader']=$readerId;
            header('Location: daily-edition.php#preferences',true,303);exit;
        }
    }
}catch(InvalidArgumentException $e){http_response_code(422);$prefError=$e->getMessage();}
catch(Throwable $e){http_response_code(503);$prefError='Edition preferences are temporarily unavailable. Try again later.';}
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();

$storyRequested=array_key_exists('story',$_GET);$storyId=$_GET['story']??null;
$validStoryId=is_string($storyId)&&preg_match('/^[a-f0-9]{64}$/D',$storyId);
$topics=$prefs['sections'];
$localCounties=$prefs['county']==='all'?['polk','san-jacinto']:[$prefs['county']];
$needCounties=[];
if($storyRequested&&$validStoryId)$needCounties=['polk','san-jacinto','texas'];
elseif(!$storyRequested){
    if(in_array('local',$topics,true))$needCounties=$localCounties;
    if(in_array('texas',$topics,true))$needCounties[]='texas';
}
$rows=[];$story=null;
if($needCounties){
    try{
        $rows=nd_store(cw_config()['dir'],static fn(array $store):array=>cwde_news_rows($store,$needCounties));
    }catch(Throwable $e){$newsError=true;http_response_code(503);}
}
if($storyRequested&&$validStoryId&&!$newsError){
    foreach(cwde_project($rows,$needCounties,$now) as $item){if($item['revision']===$storyId){$story=$item;break;}}
}
if($storyRequested&&!$story&&!$newsError)http_response_code(404);
$sections=cwde_story_sections($rows,$prefs,$now);
$isLead=true;
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $story?cwde_h($story['title']).' | ':'';?>My Daily Edition | CrimeWatch</title>
<link rel="stylesheet" href="daily-edition.css">
</head><body>
<a class="skip" href="#content">Skip to stories</a>
<header class="top"><div class="wrap top-inner"><a class="brand" href="./">CRIMEWATCH <span>LIVE</span></a><nav aria-label="CrimeWatch"><a href="./">Map</a><a href="news.php">News</a><a href="account.php">Account</a></nav></div></header>
<main id="content" class="wrap">
<header class="masthead">
<div class="editionline"><time datetime="<?=cwde_h($day)?>"><?=cwde_h(cwde_day_name($now))?></time><span><?php if($displayName!==''&&!$storyRequested): ?>Prepared for <?=cwde_h($displayName)?><?php else: ?>East Texas · Reader Edition<?php endif; ?></span></div>
<p class="overline">CRIMEWATCH LIVE PRESENTS</p>
<h1><a href="daily-edition.php">My Daily Edition</a></h1>
<p class="tagline">Your county. Your Texas. Your morning read.</p>
</header>
<?php if($storyRequested): ?>
<section class="reading">
<a class="back" href="daily-edition.php">← Back to my edition</a>
<?php if($story): ?>
<article>
<p class="overline"><?=cwde_h($story['county']==='texas'?'Texas News':CWDE_COUNTIES[$story['county']])?></p>
<h2><?=cwde_h($story['title'])?></h2>
<p class="storydate"><time datetime="<?=cwde_h(cwde_local_date($story['ts']))?>"><?=cwde_h(cwde_day_name($story['ts'],'F j, Y'))?></time><?php if(is_string($story['source']??null)&&$story['source']!==''): ?> · <?=cwde_h($story['source'])?><?php endif; ?></p>
<?php if(is_array($story['photo']??null)): ?><figure class="story-photo"><img src="news-photo.php?story=<?=cwde_h($story['revision'])?>" alt="<?=cwde_h((string)($story['photo']['alt']??''))?>" decoding="async"><?php if(!empty($story['photo']['credit'])): ?><figcaption><?=cwde_h((string)$story['photo']['credit'])?></figcaption><?php endif; ?></figure><?php endif; ?>
<p class="bodycopy"><?=cwde_h($story['summary'])?></p>
<?php if($story['source_url']): ?><p><a class="source" href="<?=cwde_h($story['source_url'])?>" rel="noopener noreferrer" target="_blank">Open original source ↗</a></p><?php endif; ?>
</article>
<?php else: ?>
<h2><?=$newsError?'Stories are temporarily unavailable.':'This story is not available.'?></h2>
<p><?=$newsError?'Try this page again in a little while.':'Return to your edition to see published stories.'?></p>
<?php endif; ?>
</section>
<?php else: ?>
<div class="paper-bar">
<nav aria-label="Sections"><?php foreach($topics as $t): ?><a href="#section-<?=cwde_h($t)?>"><?=cwde_h(CWDE_TOPICS[$t])?></a><?php endforeach; ?></nav>
<a class="customize" href="#preferences">Customize edition</a>
</div>
<?php if($prefError!==''): ?><p class="notice error" role="alert"><?=cwde_h($prefError)?></p><?php elseif($saved): ?><p class="notice" role="status">Your edition preferences are saved.</p><?php endif; ?>
<?php foreach($sections as $topic=>$items): ?>
<section class="section" id="section-<?=cwde_h($topic)?>" aria-labelledby="label-<?=cwde_h($topic)?>">
<div class="section-head"><h2 id="label-<?=cwde_h($topic)?>"><?=cwde_h(CWDE_TOPICS[$topic])?></h2><?php if($topic==='local'): ?><span><?=cwde_h(CWDE_COUNTIES[$prefs['county']])?></span><?php endif; ?></div>
<?php if(in_array($topic,['local','texas'],true)): ?>
<?php if(!$items): ?><p class="empty"><?=$newsError?'Stories could not load. Please try again.':'No published stories in this section yet.'?></p>
<?php else: ?><div class="story-grid">
<?php foreach($items as $item): $lead=$isLead;$isLead=false; ?>
<article class="story<?=$lead?' lead':''?>">
<div class="story-meta"><span><?=cwde_h($lead?'Lead story':($item['county']==='texas'?'Statewide':CWDE_COUNTIES[$item['county']]))?></span><time datetime="<?=cwde_h(cwde_local_date($item['ts']))?>"><?=cwde_h(cwde_day_name($item['ts'],'M j, Y'))?></time></div>
<h3><a href="daily-edition.php?story=<?=cwde_h($item['revision'])?>"><?=cwde_h($item['title'])?></a></h3>
<?php if($lead&&is_array($item['photo']??null)): ?><figure class="story-photo"><img src="news-photo.php?story=<?=cwde_h($item['revision'])?>" alt="<?=cwde_h((string)($item['photo']['alt']??''))?>" decoding="async"><?php if(!empty($item['photo']['credit'])): ?><figcaption><?=cwde_h((string)$item['photo']['credit'])?></figcaption><?php endif; ?></figure><?php endif; ?>
<p><?=cwde_h(cwde_blurb($item['summary']))?></p>
<a class="read" href="daily-edition.php?story=<?=cwde_h($item['revision'])?>" aria-label="<?=cwde_h('Read: '.$item['title'])?>">Read story →</a>
</article>
<?php endforeach; ?>
</div><?php endif; ?>
<?php elseif($topic==='legislation'): ?>
<div class="brief"><span class="overline">AT THE CAPITOL</span><h3>Follow Texas bills from filing to final action</h3><p>Find bill histories, hearings and votes. A proposal is not a law.</p><a class="read" href="texas-legislation.html">Open the CrimeWatch bill guide →</a><a class="source" href="https://capitol.texas.gov/Search/BillSearch.aspx" rel="noopener noreferrer" target="_blank">Search the official bill database ↗</a></div>
<?php else: ?>
<div class="brief"><span class="overline">OPTIONAL READING</span><h3>Today’s Word</h3><p>Read Joel Osteen’s devotional on the publisher’s website.</p><a class="source" href="https://www.joelosteen.com/inspiration/todays-word" rel="noopener noreferrer" target="_blank">Open the original source ↗</a></div>
<?php endif; ?>
</section>
<?php endforeach; ?>
<section class="settings" id="preferences" aria-labelledby="preferences-title">
<div><p class="overline">MAKE IT YOURS</p><h2 id="preferences-title">Customize your edition</h2><p>Pick a coverage area and arrange the sections in the order you want to read them.</p></div>
<form action="daily-edition.php#preferences" method="post">
<input type="hidden" name="csrf" value="<?=cwde_h($csrf)?>">
<label class="county">Local news area<select name="county"><?php foreach(CWDE_COUNTIES as $id=>$label): ?><option value="<?=cwde_h($id)?>"<?=$id===$prefs['county']?' selected':''?>><?=cwde_h($label)?></option><?php endforeach; ?></select></label>
<fieldset><legend>Section order</legend><div class="slots"><?php for($i=0;$i<count(CWDE_TOPICS);$i++): $value=$topics[$i]??''; ?><label>Section <?=($i+1)?><select name="sections[]"><option value=""<?=$value===''?' selected':''?>>None</option><?php foreach(CWDE_TOPICS as $id=>$label): ?><option value="<?=cwde_h($id)?>"<?=$id===$value?' selected':''?>><?=cwde_h($label)?></option><?php endforeach; ?></select></label><?php endfor; ?></div></fieldset>
<button type="submit">Save my edition</button>
</form>
</section>
<?php endif; ?>
</main><footer class="wrap footer"><span>CRIMEWATCH LIVE</span><a href="privacy.html">Privacy</a></footer>
</body></html>
