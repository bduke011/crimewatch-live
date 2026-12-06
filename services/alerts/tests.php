<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/core.php';
check((curl_version()['features'] & CURL_VERSION_HTTP2)!==0,'APNs requires HTTP/2 support');
function check($yes,$message){if(!$yes)throw new RuntimeException($message);}
$temp=sys_get_temp_dir().'/crimewatch-alert-test-'.bin2hex(random_bytes(8));putenv('CRIMEWATCH_ALERT_DATA='.$temp);
$db=ca_db();$a=new PDO('sqlite::memory:');$a->exec('CREATE TABLE incidents(id TEXT,agency TEXT,date TEXT,time TEXT,offense TEXT,category TEXT,location TEXT,lat REAL,lng REAL,details TEXT)');
$now=1800000000;$date=gmdate('Y-m-d',$now);$insert=$a->prepare('INSERT INTO incidents VALUES(?,?,?,?,?,?,?,?,?,?)');$row=['old','polk',$date,'12:00','THEFT','property','Approximate street',30.79,-94.90,'{}'];$insert->execute($row);
ca_scan($db,$a,$now);check(ca_seq($db)===0,'First scan must baseline, not send old incidents');
$row[0]='new';$insert->execute($row);ca_scan($db,$a,$now+1);check(ca_seq($db)===1,'New report event');ca_scan($db,$a,$now+2);check(ca_seq($db)===1,'Repeated scan must not duplicate');
$row[0]='historical';$row[2]='2001-01-01';$insert->execute($row);ca_scan($db,$a,$now+3);check(ca_seq($db)===1,'Old historical imports must not alert');
$a->exec("UPDATE incidents SET offense='BURGLARY' WHERE id='old'");ca_scan($db,$a,$now+4);check(ca_seq($db)===2,'Changed published content event');
$s=['enabled'=>true,'nearby'=>true,'daily'=>true,'updates'=>true,'agency'=>'polk','center'=>[30.79,-94.90],'radius'=>5,'categories'=>['property'],'hour'=>0,'timezone'=>'America/Chicago'];$s=ca_settings($s);check($s['locationMode']==='fixed','Old settings default to fixed location');
$r=['agency'=>'polk','category'=>'property','lat'=>30.79,'lng'=>-94.90];check(ca_matches($r,$s),'Radius includes center');$r['lat']=null;check(!ca_matches($r,$s),'Unknown coordinates excluded');$r['lat']=32;check(!ca_matches($r,$s),'Outside radius excluded');$r['lat']=30.79;$r['category']='person';check(!ca_matches($r,$s),'Category filter');
$d=['enabled'=>1,'settings'=>json_encode($s),'watched'=>'{"old":0}','created'=>$now,'near_cursor'=>0,'daily_cursor'=>0,'update_cursor'=>0,'near_sent'=>0,'update_sent'=>0,'daily_day'=>''];$p=ca_plan($db,$d,$now+5);check(count($p)===3,'All three enabled alert types');check($p[0]['count']===1&&$p[1]['count']===1&&$p[2]['count']===1,'Counts match filters and watched ids');
$d['enabled']=0;check(ca_plan($db,$d,$now+5)===[],'Master off stops every type');$d['enabled']=1;$d['near_sent']=$now;$d['update_sent']=$now;$d['daily_day']=(new DateTimeImmutable('@'.($now+5)))->setTimezone(new DateTimeZone($s['timezone']))->format('Y-m-d');check(ca_plan($db,$d,$now+5)===[],'Rate limiting and one daily summary');
$d['near_sent']=0;$d['update_sent']=0;$d['near_cursor']=2;$d['daily_cursor']=2;$d['update_cursor']=2;check(ca_plan($db,$d,$now+5)===[],'Acknowledged events cannot re-alert');
$d['update_cursor']=0;$d['watched']='{}';check(ca_plan($db,$d,$now+5)===[],'Removed reports stop update alerts');
$d['watched']='{"old":2}';check(ca_plan($db,$d,$now+5)===[],'Newly watched report skips earlier changes');
try{$bad=$s;$bad['radius']=500;ca_settings($bad);throw new RuntimeException('Bad radius accepted');}catch(InvalidArgumentException $e){}
try{$bad=$s;$bad['timezone']='bad-zone';ca_settings($bad);throw new RuntimeException('Bad timezone accepted');}catch(InvalidArgumentException $e){}
foreach(['nearby','daily','updates'] as $kind){$payload=ca_payload(['kind'=>$kind,'count'=>3]);check(!str_contains(json_encode($payload),'Approximate street'),'Lock screen must not include incident details');}
$moving=$s;$moving['locationMode']='current';$moving['locationUpdatedAt']=$now;
$near=['agency'=>'other-agency','category'=>'property','lat'=>30.79,'lng'=>-94.9];check(ca_matches($near,$moving),'Current location includes all participating agencies');
check(ca_fresh($moving,$now+60),'Fresh current location');check(!ca_fresh($moving,$now+21601),'Old current location expires');
$moving['locationUpdatedAt']=$now-22000;$d['settings']=json_encode($moving);$d['near_cursor']=0;$d['daily_cursor']=0;$d['update_cursor']=0;$d['daily_day']='';$d['watched']='{"old":0}';$plans=ca_plan($db,$d,$now+5);check(count($plans)===1&&$plans[0]['kind']==='updates','Stale location pauses nearby and summary but keeps saved updates');
echo "PASS: current-location cross-agency matching, expiry, and saved-update independence.\n";
$cols=array_column($db->query('PRAGMA table_info(devices)')->fetchAll(),'name');
check(in_array('platform',$cols,true),'Devices record a notification platform');
$legacy=new PDO('sqlite::memory:');
$legacy->exec('CREATE TABLE devices(id TEXT PRIMARY KEY, token TEXT)');
$legacy->exec("INSERT INTO devices VALUES('legacy','abc')");
ca_migrate($legacy);
check($legacy->query('SELECT platform FROM devices')->fetchColumn()==='apns','Migrated devices stay on APNs');
$apns=str_repeat('ab',32);
check(ca_normalize_token(strtoupper($apns),'apns')===$apns,'APNs tokens are stored in lowercase');
$fcm='dK3xY:APA91bHexampleToken_value-1';
check(ca_normalize_token($fcm,'fcm')===$fcm,'FCM tokens keep their case');
try{ca_normalize_token($fcm,'apns');throw new RuntimeException('FCM token accepted as APNs');}catch(InvalidArgumentException $e){}
try{ca_normalize_token('short','fcm');throw new RuntimeException('Short FCM token accepted');}catch(InvalidArgumentException $e){}
check(ca_platform(null)==='apns'&&ca_platform('fcm')==='fcm','Missing platform stays APNs');
try{ca_platform('gcm');throw new RuntimeException('Unknown platform accepted');}catch(InvalidArgumentException $e){}
check(ca_transport(['platform'=>'apns'],['fcm'=>['enabled'=>true]])==='apns','APNs devices never use FCM');
check(ca_transport([],null)==='apns','Devices without a platform stay on APNs');
check(ca_transport(['platform'=>'fcm'],null)==='skip','FCM stays off without configuration');
check(ca_transport(['platform'=>'fcm'],['fcm'=>['enabled'=>false]])==='skip','FCM enabled must be boolean true');
check(ca_transport(['platform'=>'fcm'],['fcm'=>['enabled'=>'true','projectId'=>'crimewatch-live','serviceAccountPath'=>'/tmp/missing-account.json']])==='skip','A string does not enable FCM');
$accountFile=sys_get_temp_dir().'/cw-fcm-account-'.bin2hex(random_bytes(4)).'.json';
file_put_contents($accountFile,'{}');
$ready=['fcm'=>['enabled'=>true,'projectId'=>'crimewatch-live','serviceAccountPath'=>$accountFile]];
check(ca_fcm_enabled($ready),'FCM turns on only with a project and service account file');
check(ca_transport(['platform'=>'fcm'],$ready)==='fcm','Configured Android devices use FCM');
unlink($accountFile);
$stored=ca_payload(['kind'=>'nearby','count'=>2]);
$message=ca_fcm_message('Token:Case',['id'=>'delivery','payload'=>json_encode($stored)]);
check($message['message']['token']==='Token:Case','FCM request keeps the device token');
check($message['message']['data']['kind']==='nearby','FCM data carries the alert kind');
check($message['message']['notification']['title']===$stored['aps']['alert']['title'],'FCM title matches the APNs alert');
check($message['message']['android']['notification']['channel_id']==='crimewatch_alerts','FCM uses the CrimeWatch channel');
check(!str_contains(json_encode($message),'Approximate street'),'FCM lock screen stays free of incident details');
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
check($key!==false,'Test signing key');
openssl_pkey_export($key,$pem);
$jwt=ca_fcm_jwt(['client_email'=>'alerts@crimewatch-placeholder.iam.gserviceaccount.com','private_key'=>$pem,'token_uri'=>'https://oauth2.googleapis.com/token'],1700000000);
$parts=explode('.',$jwt);
check(count($parts)===3,'FCM JWT has three parts');
$claims=json_decode(base64_decode(strtr($parts[1],'-_','+/')),true);
check($claims['scope']==='https://www.googleapis.com/auth/firebase.messaging','FCM JWT requests only messaging');
check(!str_contains($jwt,'PRIVATE KEY'),'FCM JWT does not contain the private key');
$public=openssl_pkey_get_details($key)['key'];
$signature=base64_decode(strtr($parts[2],'-_','+/'));
check(openssl_verify($parts[0].'.'.$parts[1],$signature,$public,OPENSSL_ALGO_SHA256)===1,'FCM JWT signature verifies');
$worker=file_get_contents(__DIR__.'/worker.php');
check(str_contains($worker,"else [\$status,\$reason]=ca_send(\$config,\$fresh['token'],\$delivery);"),'APNs send remains the Apple delivery path');
check(str_contains($worker,"error_log('CrimeWatch APNs response '.\$status.' '.\$reason);"),'APNs failure log is unchanged');
echo "PASS: FCM stays off by default, APNs devices are unchanged, tokens, migration, payload, and JWT.\n";
$db=null;foreach(glob($temp.'/*') as $f)unlink($f);rmdir($temp);echo "PASS: baseline, deduplication, historical suppression, radius, category, updates, off switch, frequency, daily timing, cursors, unwatch, validation, lock-screen privacy.\n";
