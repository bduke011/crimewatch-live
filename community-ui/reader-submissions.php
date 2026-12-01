<?php
declare(strict_types=1);
require_once __DIR__.'/reader-submissions-lib.php';
cwrs_headers();
cw_session();
$method=$_SERVER['REQUEST_METHOD']??'GET';
$queue=($_GET['queue']??null)==='1';
$download=$_GET['media']??null;
$owner=$queue||$download!==null;
$reader=$owner?null:cw_reader();
$authorized=$owner?cw_owner_signed():($reader && (int)($reader['id']??0)>0);
$error='';$saved='';$rows=[];
if(!$authorized)http_response_code(401);
elseif(!in_array($method,['GET','POST'],true)||($download!==null&&$method!=='GET')){
 header('Allow: GET, POST');http_response_code(405);$error='This action is unavailable.';
}
else{
 try{
  if($download!==null)cwrs_download(cwrs_id($download));
  if($method==='POST'){
   if(!$_POST&&(int)($_SERVER['CONTENT_LENGTH']??0)>0)throw new InvalidArgumentException('The upload exceeded the server limit or could not be read.');
   $token=$_POST['csrf']??null;
   if(!is_string($token)||!is_string($_SESSION['csrf']??null)||!hash_equals($_SESSION['csrf'],$token)){http_response_code(403);throw new InvalidArgumentException('Your session expired. Reload the page and try again.');}
   if($queue){
    if(($_POST['action']??null)!=='review')throw new InvalidArgumentException('Unknown action.');
    cwrs_review($_POST);header('Location: reader-submissions.php?queue=1&saved=1',true,303);exit;
   }
   if(($_POST['action']??null)!=='submit')throw new InvalidArgumentException('Unknown action.');
   $id=cwrs_add((int)$reader['id'],$_POST,$_FILES['media']??[]);
   $_SESSION['cwrs_receipt']=['reader'=>(int)$reader['id'],'id'=>$id];
   header('Location: reader-submissions.php',true,303);exit;
  }
  if($queue){
   $filter=$_GET['status']??'pending';
   if(!in_array($filter,['pending','approved','rejected'],true))$filter='pending';
   $st=cwrs_db()->prepare('SELECT * FROM submissions WHERE status=? ORDER BY submitted_at DESC LIMIT 100');
   $st->execute([$filter]);$rows=$st->fetchAll();
   if(($_GET['saved']??null)==='1')$saved='Decision saved. Nothing was published.';
  }elseif(($_SESSION['cwrs_receipt']['reader']??null)===(int)$reader['id']){
   unset($_SESSION['cwrs_receipt']);$saved='Sent to the editor for private review. Nothing was published.';
  }
 }catch(InvalidArgumentException $e){if(http_response_code()<400)http_response_code(422);$error=$e->getMessage();}
 catch(Throwable $e){http_response_code(503);$error='Reader submissions is temporarily unavailable. Try again later.';error_log('CrimeWatch reader submissions: '.get_class($e));}
}
$h='cwrs_escape';
$value=static function(string $k):string{$v=$_POST[$k]??'';return is_string($v)?cwrs_escape($v):'';};
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $queue?'Reader review queue':'Submit a story' ?> | CrimeWatch</title>
<link rel="stylesheet" href="reader-submissions.css"></head>
<body><header><a href="./">CrimeWatch <small>LIVE</small></a><nav aria-label="CrimeWatch"><a href="news.php">News</a>
<?php if($queue):?><a href="newsdesk-admin.php">News Desk</a><?php else:?><a href="account.php">Account</a><?php endif;?></nav></header>
<main>
<p class="eyebrow"><?= $queue?'PRIVATE NEWS DESK':'COMMUNITY CONTRIBUTORS' ?></p>
<h1><?= $queue?'Reader submissions':'Submit a story' ?></h1>
<?php if(!$authorized):?>
<p class="panel"><?= $owner?'This page requires the CrimeWatch owner account.':'Sign in with a verified CrimeWatch reader account to send a story.' ?> <a href="<?= $owner?'newsdesk-admin.php':'account.php' ?>"><?= $owner?'Open News Desk':'Open account sign-in' ?></a></p>
<?php else:?>
<?php if($error!==''):?><p class="error" role="alert"><?= $h($error) ?></p><?php endif;?>
<?php if($saved!==''):?><p class="success" role="status"><?= $h($saved) ?></p><?php endif;?>
<?php if($queue):?>
<p>Private leads from readers. Verify the facts, context and media clearance before approving. A queue approval is not publication; use the regular News Desk editor for any story you decide to publish.</p>
<nav class="filters" aria-label="Queue status"><?php foreach(['pending','approved','rejected'] as $tab):?><a href="?queue=1&amp;status=<?= $tab ?>"<?= ($filter??'pending')===$tab?' aria-current="page"':'' ?>><?= ucfirst($tab) ?></a><?php endforeach;?></nav>
<?php if(!$rows&&$error===''):?><p class="panel">No submissions in this view.</p><?php endif;?>
<?php foreach($rows as $row):?>
<article class="panel">
<p class="eyebrow"><?= $h(CWRS_COUNTIES[$row['county']]??'Other') ?> · <?= $h($row['event_date']) ?> · <?= $h($row['status']) ?></p>
<h2><?= $h($row['headline']) ?></h2>
<p><strong>Location:</strong> <?= $h($row['location']) ?></p>
<p class="preserve"><?= $h($row['facts']) ?></p>
<?php if($row['evidence']!==''):?><h3>Verification notes supplied by reader</h3><p class="preserve"><?= $h($row['evidence']) ?></p><?php endif;?>
<?php if($row['source_url']!==''):?><p><a href="<?= $h($row['source_url']) ?>" target="_blank" rel="noopener noreferrer">Open the submitted source ↗</a></p><?php endif;?>
<?php if($row['media']!==''):?><p><a href="?media=<?= $h($row['id']) ?>">Download private attachment</a> · <?= $h($row['media_mime']) ?> · <?= $h(round((int)$row['media_size']/1024)) ?> KB</p>
<p><strong>Uploader’s declaration only;</strong> ownership has not been independently verified. Terms <?= $h($row['license_version']) ?> accepted at <?= $h(gmdate('Y-m-d H:i',(int)$row['submitted_at'])) ?> UTC.</p>
<blockquote><?= $h($row['license_text']) ?></blockquote><?php endif;?>
<?php if($row['status']==='pending'):?>
<form class="decision" method="post" action="?queue=1">
<input type="hidden" name="action" value="review"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><input type="hidden" name="id" value="<?= $h($row['id']) ?>">
<label>Editorial decision note <textarea name="decision_note" rows="2" maxlength="1000" required></textarea></label>
<label class="check"><input type="checkbox" name="reviewed" value="1"> I reviewed the facts, evidence and any media clearance.</label>
<div class="actions"><button name="decision" value="approved">Approve for editing</button><button class="secondary" name="decision" value="rejected">Reject</button></div>
</form>
<?php else:?><p><strong>Editorial decision:</strong> <?= $h($row['decision_note']) ?></p><?php endif;?>
</article>
<?php endforeach;?>
<?php else:?>
<p>Tell us what happened and how we can check it. This is not an emergency or police reporting service. Your submission is private while we review it. Sending it does not guarantee coverage. Do not send private addresses or identify minors.</p>
<form class="panel" method="post" enctype="multipart/form-data" action="reader-submissions.php">
<input type="hidden" name="action" value="submit"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><input type="hidden" name="terms_version" value="<?= $h(CWRS_TERMS) ?>">
<label>Headline <input name="headline" maxlength="160" value="<?= $value('headline') ?>" required></label>
<div class="form-grid">
<label>County <select name="county" required><option value="">Select a county</option><?php foreach(CWRS_COUNTIES as $key=>$label):?><option value="<?= $h($key) ?>"<?= ($_POST['county']??null)===$key?' selected':'' ?>><?= $h($label) ?></option><?php endforeach;?></select></label>
<label>Date it happened <input name="event_date" type="date" value="<?= $value('event_date') ?>" required></label>
</div>
<label>Where it happened <input name="location" maxlength="180" value="<?= $value('location') ?>" placeholder="City, intersection or general location" required></label>
<label>What happened? <textarea name="facts" rows="6" maxlength="6000" required><?= $value('facts') ?></textarea></label>
<label>Source link <input name="source_url" type="url" maxlength="1000" placeholder="https://" value="<?= $value('source_url') ?>"></label>
<label>How can the editor verify it? <textarea name="evidence" rows="3" maxlength="2000"><?= $value('evidence') ?></textarea></label>
<fieldset><legend>Optional original photo or video</legend>
<label>Choose one file <input name="media" type="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,.mov,.mp4"></label>
<p class="tip">JPEG, PNG or WebP up to 8 MB; MP4 or MOV up to 24 MB. Add a source link, verification notes, or your own media.</p>
<label class="check"><input type="checkbox" name="owns_media" value="1"> <?= $h(CWRS_RIGHTS) ?></label>
<p class="tip">Required if you attach a file. If you don’t own it, don’t upload it. Read the <a href="reader-submission-terms.php">Submission Terms</a>.</p>
</fieldset>
<button type="submit">Send for editorial review</button></form>
<?php endif;?>
<?php endif;?>
</main><footer><a href="reader-submission-terms.php">Submission Terms</a> · <a href="privacy.html">Privacy</a></footer>
</body></html>
