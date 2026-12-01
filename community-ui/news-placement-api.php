<?php
declare(strict_types=1);
require_once __DIR__.'/member-lib.php';
require_once __DIR__.'/news-placement-lib.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

try{
 $method=$_SERVER['REQUEST_METHOD']??'GET';
 $action=$_GET['action']??'display';
 if($method==='GET'&&$action==='display'){
  cw_report_access();
  $area=$_GET['county']??'all';
  if(!in_array($area,['all','polk','san-jacinto','texas'],true))throw new InvalidArgumentException('Unknown edition.');
  cw_json(['ads'=>(object)cwe_ad_layout_visible($area)]);
 }
 if($method==='GET'&&$action==='editor'){
  cw_admin();
  $ads=cw_db()->query('SELECT id,business,headline,status,area FROM ads ORDER BY business COLLATE NOCASE,id')->fetchAll();
  cw_json(['layout'=>cwe_ad_layout_read(),'slots'=>CWE_AD_SLOTS,'ads'=>$ads,'csrf'=>$_SESSION['csrf']]);
 }
 if($method==='POST'&&$action==='editor'){
  cw_admin();cw_csrf();
  cw_json(['layout'=>cwe_ad_layout_save(cw_input())]);
 }
 header('Allow: GET, POST');cw_json(['error'=>'Unknown action or method.'],405);
}catch(InvalidArgumentException $e){cw_json(['error'=>$e->getMessage()],400);}
catch(DomainException $e){cw_json(['error'=>$e->getMessage()],409);}
catch(Throwable $e){error_log('CrimeWatch News placements failed.');cw_json(['error'=>'Placement service is temporarily unavailable.'],503);}
