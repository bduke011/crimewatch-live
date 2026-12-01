<?php
declare(strict_types=1);
require_once __DIR__.'/member-lib.php';
require_once __DIR__.'/newsdesk-lib.php';
require_once __DIR__.'/news-story-editor-lib.php';
nd_headers();
header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' blob:; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
if(!cw_owner_signed()){header('Location: admin.php',true,303);exit;}
cw_admin();cw_session();
$csrf=(string)($_SESSION['csrf']??'');$method=$_SERVER['REQUEST_METHOD']??'GET';$dir=cw_config()['dir'];
if(!in_array($method,['GET','POST'],true)){http_response_code(405);exit;}
$id=$method==='POST'?($_POST['draft']??''):($_GET['draft']??'');
if(!is_string($id)||($id!==''&&!preg_match('/^[a-f0-9]{32}$/D',$id))){http_response_code(400);exit('Invalid story reference.');}
if($id==='')$id=bin2hex(random_bytes(16));
$error=''; $record=null; $form=[]; $recent=[];
if($method==='POST'){
    if($csrf===''||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);exit('Refresh the editor and try again.');}
    $stored=null; $committed=false;
    $sheriff=($_POST['action']??null)==='sheriff';
    try {
        if($sheriff) {
            $result=nd_store($dir,function(array &$state){return cwed_sheriff_save($state,$_POST);},true);
            $_SESSION['cw_editor_flash']=$result['status']==='pending'?'San Jacinto Sheriff announcement added to pending review. Nothing was published.':'This announcement was already received.';
            header('Location: news-story-editor.php#sheriff',true,303);exit;
        }
        $photo=cwed_photo($_FILES['photo']??[],$_POST);
        if($photo){
            $stored=cwed_write_photo($dir,$photo['data']);
            $photo=['file'=>$stored,'alt'=>$photo['alt'],'credit'=>$photo['credit'],'rights'=>true];
        }
        $result=nd_store($dir,function(array &$state)use($id,$photo){return cwed_save($state,$_POST,$id,$photo);},true);
        $committed=$result['status']==='pending';
        $_SESSION['cw_editor_flash']=$committed?'Saved to News Desk pending review. Nothing was published.':'No story changes to save.';
    }catch(InvalidArgumentException $ex){$error=$ex->getMessage();http_response_code(422);}
    catch(Throwable $ex){error_log('CrimeWatch story editor: '.get_class($ex));$error='The draft could not be saved. Try again.';http_response_code(503);}
    finally {if($stored&&!$committed)@unlink(cwed_media_file($dir,$stored));}
    if($error===''){header('Location: news-story-editor.php?draft='.$id,true,303);exit;}
}
try{
    [$record,$recent]=nd_store($dir,function(array $state)use($id){
        $list=[];
        foreach($state['stories'] as $entry){
            if(($entry['editor_owner']??false)!==true)continue;
            $url=$entry['source_url']??'';
            if(!is_string($url)||!preg_match('~^https://crimewatch\.live/local/news-story-editor\.php\?draft=([a-f0-9]{32})$~D',$url,$m))continue;
            unset($list[$m[1]]);$list[$m[1]]=$entry;
        }
        return [cwed_latest($state,$id),array_slice(array_reverse($list,true),0,25,true)];
    });
}catch(Throwable){http_response_code(503);exit('News Desk storage is unavailable.');}
if(array_key_exists('photo',$_GET)||array_key_exists('download',$_GET)){
    if($method!=='GET'||!is_string($record['editor_photo']['file']??null)){http_response_code(404);exit;}
    try{$file=cwed_media_file($dir,$record['editor_photo']['file']);}catch(Throwable){http_response_code(404);exit;}
    if(!is_file($file)||is_link($file)){http_response_code(404);exit;}
    header('Content-Type: image/jpeg');header('Content-Length: '.filesize($file));
    header('Content-Disposition: '.(isset($_GET['download'])?'attachment':'inline').'; filename="crimewatch-story-photo.jpg"');
    readfile($file);exit;
}
$form=$record??[];
if($method==='POST'&&!($sheriff??false))foreach(['county','title','summary','evidence','category','photo_alt','photo_credit'] as $k)if(is_string($_POST[$k]??null))$form[$k]=$_POST[$k];
$form['photo_alt']??=$record['editor_photo']['alt']??'';
$form['photo_credit']??=$record['editor_photo']['credit']??'';
$revision=$method==='POST'&&!($sheriff??false)&&is_string($_POST['revision']??null)?$_POST['revision']:($record['revision']??'');
$val=fn(string $key)=>nd_e((string)($form[$key]??''));
$message=(string)($_SESSION['cw_editor_flash']??'');unset($_SESSION['cw_editor_flash']);
$categories=[''=>'General','meeting'=>'Meeting','community-event'=>'Community event','roads'=>'Roads','weather'=>'Weather','public-notice'=>'Public notice','sheriff-update'=>'Sheriff update','correction'=>'Correction'];
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Original story editor · CrimeWatch News Desk</title><link rel="stylesheet" href="news-story-editor.css"><script src="news-story-editor.js" defer></script>
<body><main><header class="mast"><a href="newsdesk-admin.php">← News Desk</a><span>CRIMEWATCH / EDITORIAL</span></header>
<h1>Original story editor</h1><p>Write and preview a CrimeWatch story. Saving sends it to News Desk for your separate approval.</p>
<?php if($error!==''):?><p class="error" role="alert"><?=nd_e($error)?></p><?php endif;?>
<?php if($message!==''):?><p role="status"><?=nd_e($message)?> <a href="newsdesk-admin.php">Open News Desk</a></p><?php endif;?>
<div class="workbench"><form method="post" enctype="multipart/form-data" data-editor>
<input type="hidden" name="csrf" value="<?=nd_e($csrf)?>"><input type="hidden" name="draft" value="<?=nd_e($id)?>"><input type="hidden" name="revision" value="<?=nd_e($revision)?>">
<div class="two"><label>County <select name="county" required><option value="">Choose county</option><?php foreach(['polk'=>'Polk','san-jacinto'=>'San Jacinto'] as $code=>$label):?><option value="<?=$code?>" <?=($form['county']??'')===$code?'selected':''?>><?=$label?></option><?php endforeach;?></select></label>
<label>Category <select name="category"><?php foreach($categories as $code=>$label):?><option value="<?=nd_e($code)?>" <?=($form['category']??'')===$code?'selected':''?>><?=nd_e($label)?></option><?php endforeach;?></select></label></div>
<label>Headline <input name="title" maxlength="180" required value="<?=$val('title')?>"></label>
<label>Story text <textarea name="summary" rows="7" maxlength="900" required><?=$val('summary')?></textarea></label>
<label>Verification notes <textarea name="evidence" rows="3" maxlength="1000" placeholder="How did you confirm this? These notes are private."><?=$val('evidence')?></textarea></label>
<fieldset><legend>Optional story photo</legend><p>JPG, PNG or WebP up to 4 MB, 6,000 pixels per side, and 12 megapixels. Fits a 16:9 frame without cropping.</p>
<label>Photo <input name="photo" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-help"></label><div id="photo-help" data-photo-status role="status"></div>
<label>Alt text <input name="photo_alt" maxlength="180" value="<?=$val('photo_alt')?>"></label>
<label>Photo credit <input name="photo_credit" maxlength="100" value="<?=$val('photo_credit')?>"></label>
<label class="check"><input name="photo_rights" type="checkbox" value="yes"> CrimeWatch has permission to publish this photo.</label>
<?php if(!empty($record['editor_photo'])):?><label class="check"><input name="remove_photo" type="checkbox" value="yes"> Remove the current draft photo.</label><a href="?draft=<?=nd_e($id)?>&amp;download=1">Download normalized draft photo</a><?php endif;?>
</fieldset><div class="buttons"><button type="submit">Save to pending review</button><a href="news-story-editor.php">Start new story</a></div>
</form><aside><article data-preview aria-label="Article preview"><span>STORY PREVIEW</span><h2 data-preview-title><?=($form['title']??'')!==''?$val('title'):'Your headline'?></h2>
<?php $oldPhoto=empty($record['editor_photo'])?'':'?draft='.$id.'&photo=1';?>
<figure data-preview-photo <?=$oldPhoto===''?'hidden':''?>><img data-preview-image data-original="<?=nd_e($oldPhoto)?>" <?=$oldPhoto!==''?'src="'.nd_e($oldPhoto).'"':''?> alt="<?=nd_e((string)($record['editor_photo']['alt']??''))?>"><figcaption data-preview-credit><?=nd_e((string)($record['editor_photo']['credit']??''))?></figcaption></figure>
<p data-preview-copy><?=($form['summary']??'')!==''?$val('summary'):'Your story will appear here as you write.'?></p></article>
<section class="recent"><h2>Recent original stories</h2><?php if(!$recent):?><p>None yet.</p><?php endif;?><ul><?php foreach($recent as $key=>$item):?><li><a href="?draft=<?=nd_e($key)?>"><?=nd_e((string)$item['title'])?></a> <small><?=nd_e((string)$item['status'])?></small></li><?php endforeach;?></ul></section></aside></div>
<?php if(cwed_sheriff_enabled()):?>
<section class="recent" id="sheriff" aria-labelledby="sheriff-heading"><h2 id="sheriff-heading">San Jacinto Sheriff · public Facebook announcement</h2>
<p>Paste the official public post’s link and write a short CrimeWatch draft. The site does not fetch Facebook. Every new item stays in News Desk pending review.</p>
<?php $sjv=fn(string $key)=>nd_e(($sheriff??false)&&is_string($_POST[$key]??null)?$_POST[$key]:''); ?>
<form method="post"><input type="hidden" name="csrf" value="<?=nd_e($csrf)?>"><input type="hidden" name="action" value="sheriff">
<label>Official public post link <input name="source_url" type="url" required maxlength="600" value="<?=$sjv('source_url')?>"></label>
<label>Post date and time with offset <input name="issued_at" required maxlength="38" placeholder="2026-11-30T10:30:00-06:00" value="<?=$sjv('issued_at')?>"></label>
<label>CrimeWatch headline <input name="title" required maxlength="180" value="<?=$sjv('title')?>"></label>
<label>CrimeWatch draft <textarea name="summary" required maxlength="900" rows="5"><?=$sjv('summary')?></textarea></label>
<label>Verification notes <textarea name="evidence" required maxlength="1000" rows="2" placeholder="What does the public announcement confirm?"><?=$sjv('evidence')?></textarea></label>
<button type="submit">Add Facebook announcement to pending review</button></form></section>
<?php endif;?>
</main></body></html>
