<?php
declare(strict_types=1);
// Pass a path to the existing newsdesk-lib.php from an isolated, read-only copy.
if($argc!==2)throw new InvalidArgumentException('Provide the baseline News Desk library path.');
require $argv[1];
require __DIR__.'/../community-ui/news-story-editor-lib.php';
function expect(bool $test,string $reason):void {if(!$test)throw new RuntimeException($reason);}
function denied(callable $operation):void{try{$operation();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected rejected input.');}
$id=str_repeat('a',32);
$st=['policies'=>['manual-polk'=>'auto','sanjac-sheriff-fb'=>'auto'],'stories'=>[],'audit'=>[],'key_hashes'=>[]];
$form=['county'=>'polk','title'=>'Library adds Saturday hours','summary'=>"The library is adding Saturday hours next month.\nOpening time is 9 a.m.",'evidence'=>'Confirmed with the branch manager.'];
$first=cwed_save($st,$form,$id,null);
expect($first['status']==='pending','Owner-authored story must be pending even with an auto policy.');
expect(nd_reader_rows($st)===[],'No pending commercial or editorial draft may become public.');
expect(cwed_latest($st,$id)['revision']===$first['revision'],'Draft opens by the stable reference.');
denied(fn()=>cwed_save($st,$form,$id,null));
$form['revision']=$first['revision'];
expect(cwed_save($st,$form,$id,null)['status']==='duplicate','Unchanged save is a no-op.');
denied(fn()=>cwed_save($st,array_replace($form,['county'=>'san-jacinto']),$id,null));
denied(fn()=>cwed_save($st,array_replace($form,['summary'=>'<script>revealed</script>']),$id,null));
$review=['revision'=>$first['revision'],'version'=>'1','decision'=>'publish','publication_title'=>$form['title'],'publication_summary'=>$form['summary']];
denied(fn()=>nd_review($st,$review));
nd_review($st,$review+['verify'=>'yes']);
expect(count(nd_reader_rows($st))===1,'Existing verified flow can publish the approved article.');
$form['summary']='The library announced an updated opening time of 10 a.m.';
$photo=['file'=>str_repeat('1',48).'.jpg','alt'=>'Library exterior','credit'=>'CrimeWatch','rights'=>true];
$second=cwed_save($st,$form,$id,$photo);
expect($second['status']==='pending','Changes to a published piece create a pending revision.');
expect($st['stories'][$second['revision']]['editor_photo']===$photo,'Normalized photo metadata is stored with the pending revision.');
expect(!array_key_exists('editor_photo',nd_reader_rows($st)[0]),'Private photo is not published by the pending editor.');
expect(nd_reader_rows($st)[0]['summary']!==$form['summary'],'Public version does not change before approval.');
$form['revision']=$second['revision'];
expect(cwed_save($st,$form,$id,null)['status']==='duplicate','Retained photo plus unchanged text does not create a revision.');
$third=cwed_save($st,$form+['remove_photo'=>'yes'],$id,null);
expect($third['status']==='pending'&&$st['stories'][$third['revision']]['editor_photo']===null,'Explicit photo removal is reviewed.');
expect(cwed_media_file('/private',str_repeat('a',48).'.jpg')==='/private/crimewatch-editor-photos/'.str_repeat('a',48).'.jpg','Photo resolvers use a private directory and safe name.');
try {cwed_media_file('/private','../layout.jpg');throw new LogicException('Traversal was not rejected.');}catch(RuntimeException){}
expect(cwed_sheriff_enabled(),'Staged source is enabled for manual-only intake.');
$sheriff=['source_url'=>'https://www.facebook.com/61580423765126/posts/pfbidAnnounceFixture?utm_test=1','issued_at'=>'2025-06-20T14:00:00-05:00','title'=>'Sheriff announces community meeting','summary'=>'The office said it will host a public meeting Friday.','evidence'=>'Owner reviewed the official public announcement.'];
$incoming=cwed_sheriff_save($st,$sheriff);
expect($incoming['status']==='pending','Sheriff announcement must go to Pending regardless of source policy.');
expect($st['stories'][$incoming['revision']]['source']==='sanjac-sheriff-fb','Official source ID retained.');
expect($st['stories'][$incoming['revision']]['source_url']==='https://www.facebook.com/61580423765126/posts/pfbidAnnounceFixture','Canonical post-specific URL, no tracking.');
expect($st['stories'][$incoming['revision']]['publication']===null,'No publication stored for Facebook draft.');
expect(nd_reader_rows($st,'san-jacinto')===[],'No Facebook announcement visible before approval.');
expect(cwed_sheriff_save($st,$sheriff)['status']==='duplicate','Repeat submission is de-duplicated.');
denied(fn()=>cwed_sheriff_save($st,array_replace($sheriff,['source_url'=>'https://www.facebook.com/anotherprofile/posts/test'])));
$st['policies']['sanjac-sheriff-fb']='paused';
denied(fn()=>cwed_sheriff_save($st,$sheriff));
echo "PASS: owner pending-only creation and correction, existing verified publication, private photo handling, canonical manual-only sheriff pending and no public visibility.\n";
