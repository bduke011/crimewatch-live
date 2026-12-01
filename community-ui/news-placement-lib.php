<?php
declare(strict_types=1);
require_once __DIR__.'/ads-lib.php';

const CWE_AD_SLOTS = [
 'news-top' => 'Top banner',
 'news-left' => 'Left sidebar',
 'news-right' => 'Right sidebar',
 'news-inline' => 'Between stories',
];
const CWE_LAYOUT_KEY = 'news-placement-layout-v1';

function cwe_ad_layout_read(): array {
 $q=cw_db()->prepare('SELECT value FROM settings WHERE key=?');
 $q->execute([CWE_LAYOUT_KEY]);
 $value=$q->fetchColumn();
 return is_string($value) ? json_decode($value,true,16,JSON_THROW_ON_ERROR)
  : ['revision'=>0,'slots'=>array_fill_keys(array_keys(CWE_AD_SLOTS),null)];
}

function cwe_ad_layout_save(array $draft): array {
 $revision=$draft['revision']??null;
 $slots=$draft['slots']??null;
 if(!is_int($revision)||$revision<0||!is_array($slots)||count($slots)!==count(CWE_AD_SLOTS))
  throw new InvalidArgumentException('Invalid layout. Refresh and try again.');
 $db=cw_db();
 $db->exec('BEGIN IMMEDIATE');
 try {
  $current=cwe_ad_layout_read();
  if($current['revision']!==$revision) throw new DomainException('The layout changed. Reload and apply your changes again.');
  $check=$db->prepare('SELECT 1 FROM ads WHERE id=?');
  $layout=[];
  foreach(CWE_AD_SLOTS as $slot=>$_){
   if(!array_key_exists($slot,$slots))throw new InvalidArgumentException('Unknown ad placement.');
   $id=$slots[$slot];
   if($id!==null) {
    if(!is_int($id)||$id<1)throw new InvalidArgumentException('Choose an existing ad or leave this slot empty.');
    $check->execute([$id]);
    if(!$check->fetchColumn())throw new InvalidArgumentException('An ad is no longer available. Refresh and try again.');
    $check->closeCursor();
   }
   $layout[$slot]=$id;
  }
  $new=['revision'=>$revision+1,'slots'=>$layout];
  $db->prepare('INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value')
   ->execute([CWE_LAYOUT_KEY,json_encode($new,JSON_THROW_ON_ERROR)]);
  $db->exec('COMMIT');
  return $new;
 } catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}

function cwe_ad_layout_visible(string $area): array {
 $layout=cwe_ad_layout_read()['slots'];
 $ads=array_column(cw_public_ads(),null,'id');
 $result=[];
 foreach(CWE_AD_SLOTS as $slot=>$_){
  $ad=$ads[$layout[$slot]??0]??null;
  if(!$ad||!in_array($ad['area'],['all',$area],true))continue;
  $result[$slot]=array_intersect_key($ad,array_flip(['id','business','headline','body','image']));
 }
 return $result;
}
