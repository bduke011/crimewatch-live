<?php
declare(strict_types=1);
function ca_db(): PDO {
 static $db;
 if($db)return $db;
 $dir=getenv('CRIMEWATCH_ALERT_DATA')?:__DIR__.'/data';
 if(!is_dir($dir))mkdir($dir,0700,true);
 $db=new PDO('sqlite:'.$dir.'/alerts.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $db->exec('PRAGMA busy_timeout=15000; PRAGMA journal_mode=WAL;');
 $db->exec('CREATE TABLE IF NOT EXISTS devices(id TEXT PRIMARY KEY,secret TEXT NOT NULL,token TEXT UNIQUE NOT NULL,settings TEXT NOT NULL,watched TEXT NOT NULL,enabled INTEGER NOT NULL,created INTEGER NOT NULL,touched INTEGER NOT NULL,near_cursor INTEGER NOT NULL,daily_cursor INTEGER NOT NULL,update_cursor INTEGER NOT NULL,near_sent INTEGER NOT NULL DEFAULT 0,update_sent INTEGER NOT NULL DEFAULT 0,daily_day TEXT NOT NULL DEFAULT "",platform TEXT NOT NULL DEFAULT \'apns\');
 CREATE TABLE IF NOT EXISTS known(id TEXT PRIMARY KEY,hash TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS events(seq INTEGER PRIMARY KEY AUTOINCREMENT,kind TEXT NOT NULL,incident TEXT NOT NULL,created INTEGER NOT NULL);
 CREATE INDEX IF NOT EXISTS events_created ON events(created);
 CREATE TABLE IF NOT EXISTS meta(name TEXT PRIMARY KEY,value TEXT);
 CREATE TABLE IF NOT EXISTS limits(ip TEXT PRIMARY KEY,window INTEGER NOT NULL,count INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS deliveries(id TEXT PRIMARY KEY,device TEXT NOT NULL,kind TEXT NOT NULL,cursor INTEGER NOT NULL,day TEXT NOT NULL,payload TEXT NOT NULL,created INTEGER NOT NULL);');
 ca_migrate($db);
 return $db;
}
function ca_migrate(PDO $db): void {
 $names=[];
 foreach($db->query('PRAGMA table_info(devices)') as $col)$names[]=$col['name'];
 if($names&&!in_array('platform',$names,true))$db->exec("ALTER TABLE devices ADD COLUMN platform TEXT NOT NULL DEFAULT 'apns'");
}
function ca_platform(mixed $value): string {
 if($value===null||$value==='')return 'apns';
 if($value==='apns'||$value==='fcm')return $value;
 throw new InvalidArgumentException('Invalid notification platform.');
}
function ca_normalize_token(mixed $token, string $platform): string {
 if(!is_string($token))throw new InvalidArgumentException('Invalid notification token.');
 if($platform==='apns'){
  if(!preg_match('/^[a-fA-F0-9]{32,512}$/',$token))throw new InvalidArgumentException('Invalid notification token.');
  return strtolower($token);
 }
 if(!preg_match('/^[A-Za-z0-9:_\-\.]{20,4096}$/',$token))throw new InvalidArgumentException('Invalid notification token.');
 return $token;
}
function ca_read_config(): ?array {
 $path=__DIR__.'/config.json';
 if(!is_file($path))return null;
 $json=json_decode((string)file_get_contents($path),true);
 return is_array($json)?$json:null;
}
function ca_fcm_enabled(?array $config): bool {
 if(!$config||!isset($config['fcm'])||!is_array($config['fcm']))return false;
 $fcm=$config['fcm'];
 if(($fcm['enabled']??false)!==true)return false;
 $project=$fcm['projectId']??'';
 $path=$fcm['serviceAccountPath']??'';
 return is_string($project)&&preg_match('/^[a-z][a-z0-9-]{3,61}$/',$project)&&is_string($path)&&$path!==''&&is_file($path);
}
function ca_transport(array $device, ?array $config): string {
 if(($device['platform']??'apns')==='fcm')return ca_fcm_enabled($config)?'fcm':'skip';
 return 'apns';
}
function ca_fcm_message(string $token, array $delivery): array {
 $stored=json_decode($delivery['payload']??'',true);
 if(!is_array($stored))throw new RuntimeException('Invalid delivery payload');
 $title=$stored['aps']['alert']['title']??'CrimeWatch';
 $body=$stored['aps']['alert']['body']??'';
 $kind=is_string($stored['kind']??null)&&in_array($stored['kind'],['nearby','daily','updates'],true)?$stored['kind']:'nearby';
 return ['message'=>[
  'token'=>$token,
  'notification'=>['title'=>$title,'body'=>$body],
  'data'=>['kind'=>$kind],
  'android'=>[
   'priority'=>'HIGH',
   'ttl'=>'3600s',
   'collapse_key'=>'crimewatch-'.$kind,
   'notification'=>['channel_id'=>'crimewatch_alerts','sound'=>'default','tag'=>(string)($delivery['id']??'')],
  ],
 ]];
}
function ca_fcm_jwt(array $account, ?int $now=null): string {
 $now=$now??time();
 $email=$account['client_email']??'';
 $key=$account['private_key']??'';
 $aud=is_string($account['token_uri']??null)&&$account['token_uri']!==''?$account['token_uri']:'https://oauth2.googleapis.com/token';
 if(!is_string($email)||!str_contains($email,'@')||!is_string($key)||!str_contains($key,'PRIVATE KEY'))throw new RuntimeException('FCM service account is incomplete');
 $encode=fn($v)=>rtrim(strtr(base64_encode($v),'+/','-_'),'=');
 $data=$encode(json_encode(['alg'=>'RS256','typ'=>'JWT'],JSON_THROW_ON_ERROR)).'.'.$encode(json_encode(['iss'=>$email,'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>$aud,'iat'=>$now,'exp'=>$now+3600],JSON_THROW_ON_ERROR));
 if(!openssl_sign($data,$sig,$key,OPENSSL_ALGO_SHA256))throw new RuntimeException('FCM signing failed');
 return $data.'.'.$encode($sig);
}
function ca_fcm_access_token(array $account): string {
 static $cache=['token'=>'','exp'=>0,'email'=>''];
 if($cache['token']!==''&&$cache['email']===$account['client_email']&&$cache['exp']>time()+60)return $cache['token'];
 $assertion=ca_fcm_jwt($account);
 $ch=curl_init($account['token_uri']??'https://oauth2.googleapis.com/token');
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$assertion]),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded']]);
 $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$json=json_decode($body?:'{}',true);
 if($status!==200||!is_array($json)||empty($json['access_token'])||!is_string($json['access_token']))throw new RuntimeException('FCM authentication failed');
 $cache=['token'=>$json['access_token'],'exp'=>time()+(int)($json['expires_in']??3600),'email'=>$account['client_email']];
 return $cache['token'];
}
function ca_send_fcm(array $config, string $token, array $delivery): array {
 try{
  $project=$config['fcm']['projectId']??'';
  if(!is_string($project)||!preg_match('/^[a-z][a-z0-9-]{3,61}$/',$project))return [0,'invalid-project'];
  $account=json_decode((string)file_get_contents($config['fcm']['serviceAccountPath']),true);
  if(!is_array($account))return [0,'invalid-account'];
  $access=ca_fcm_access_token($account);
  $ch=curl_init('https://fcm.googleapis.com/v1/projects/'.$project.'/messages:send');
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(ca_fcm_message($token,$delivery),JSON_THROW_ON_ERROR),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$access,'Content-Type: application/json']]);
  $resp=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$json=json_decode($resp?:'{}',true);
  if($status===200)return [200,''];
  $reason='';
  if(is_array($json)&&isset($json['error'])&&is_array($json['error'])){
   $reason=is_string($json['error']['status']??null)?$json['error']['status']:'';
   foreach(is_array($json['error']['details']??null)?$json['error']['details']:[] as $detail){if(is_array($detail)&&!empty($detail['errorCode'])&&is_string($detail['errorCode']))$reason=$detail['errorCode'];}
  }
  if($status===404||in_array($reason,['UNREGISTERED','NOT_FOUND','SENDER_ID_MISMATCH'],true))return [410,$reason];
  return [$status?:0,$reason];
 }catch(Throwable $e){error_log('CrimeWatch FCM send failed: '.get_class($e));return [0,'unavailable'];}
}
function ca_archive(): PDO {return new PDO('sqlite:'.(getenv('CRIMEWATCH_ARCHIVE')?:dirname(__DIR__).'/public_html/data/crimewatch.sqlite'),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
function ca_settings(array $s):array {
 $s['locationMode']=$s['locationMode']??'fixed';$s['backgroundLocation']=$s['backgroundLocation']??false;$s['locationUpdatedAt']=$s['locationUpdatedAt']??0;
 if(!in_array($s['locationMode'],['fixed','current'],true)||!is_bool($s['backgroundLocation'])||!is_numeric($s['locationUpdatedAt'])||$s['locationUpdatedAt']<0||$s['locationUpdatedAt']>time()+300)throw new InvalidArgumentException('Invalid location preferences.');
 foreach(['enabled','nearby','daily','updates'] as $k)if(!isset($s[$k])||!is_bool($s[$k]))throw new InvalidArgumentException('Invalid alert switches.');
 if(!is_string($s['agency']??null)||!preg_match('/^[a-z0-9-]{1,50}$/',$s['agency']))throw new InvalidArgumentException('Invalid area.');
 $c=$s['center']??null;if(!is_array($c)||count($c)!==2||!is_numeric($c[0])||!is_numeric($c[1])||$c[0]< -90||$c[0]>90||$c[1]< -180||$c[1]>180)throw new InvalidArgumentException('Invalid center.');
 if(!in_array($s['radius']??null,[1,3,5,10,25],true))throw new InvalidArgumentException('Invalid radius.');
 if(!is_array($s['categories']??null)||count($s['categories'])>4||array_diff($s['categories'],['person','property','drugs','other']))throw new InvalidArgumentException('Invalid categories.');
 if(!is_int($s['hour']??null)||$s['hour']<0||$s['hour']>23||!is_string($s['timezone']??null)||!in_array($s['timezone'],DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true))throw new InvalidArgumentException('Invalid summary time.');
 if($s['enabled']&&(!$s['nearby']&&!$s['daily']&&!$s['updates']||($s['nearby']||$s['daily'])&&!count($s['categories'])))throw new InvalidArgumentException('Choose alert types and categories.');
 $s['center']=[round((float)$c[0],3),round((float)$c[1],3)];$s['locationUpdatedAt']=(int)$s['locationUpdatedAt'];
 return array_intersect_key($s,array_flip(['enabled','nearby','daily','updates','agency','center','radius','categories','hour','timezone','locationMode','backgroundLocation','locationUpdatedAt']));
}
function ca_fresh(array $s,int $now):bool{return ($s['locationMode']??'fixed')!=='current'||(($s['locationUpdatedAt']??0)>$now-21600&&($s['locationUpdatedAt']??0)<=$now+300);}
function ca_matches(array $r,array $s):bool {
 if((($s['locationMode']??'fixed')!=='current'&&$r['agency']!==$s['agency'])||!in_array($r['category'],$s['categories'],true)||$r['lat']===null||$r['lng']===null)return false;
 $a=deg2rad((float)$r['lat']);$b=deg2rad((float)$s['center'][0]);$dl=deg2rad((float)$r['lng']-(float)$s['center'][1]);
 $h=sin(($a-$b)/2)**2+cos($a)*cos($b)*sin($dl/2)**2;
 return 3958.7613*2*asin(sqrt(min(1,$h)))<=(float)$s['radius'];
}
function ca_public(array $r):array {return array_intersect_key($r,array_flip(['id','agency','date','time','offense','category','location','lat','lng','details']));}
function ca_seq(PDO $db):int{return (int)$db->query('SELECT COALESCE(MAX(seq),0) FROM events')->fetchColumn();}
function ca_scan(PDO $db,PDO $archive,int $now):void {
 $first=!$db->query("SELECT value FROM meta WHERE name='baseline'")->fetchColumn();
 $find=$db->prepare('SELECT hash FROM known WHERE id=?');$save=$db->prepare('INSERT INTO known VALUES(?,?) ON CONFLICT(id) DO UPDATE SET hash=excluded.hash');$event=$db->prepare('INSERT INTO events(kind,incident,created) VALUES(?,?,?)');
 $db->beginTransaction();try{
 foreach($archive->query('SELECT id,agency,date,time,offense,category,location,lat,lng,details FROM incidents') as $r){$payload=json_encode(ca_public($r),JSON_THROW_ON_ERROR);$hash=hash('sha256',$payload);$find->execute([$r['id']]);$old=$find->fetchColumn();if($old===$hash)continue;
 if(!$first&&($old!==false||$r['date']>=gmdate('Y-m-d',$now-30*86400)))$event->execute([$old===false?'new':'update',$payload,$now]);$save->execute([$r['id'],$hash]);
 }
 $db->exec("INSERT OR REPLACE INTO meta VALUES('baseline','1')");$db->commit();}catch(Throwable $e){$db->rollBack();throw $e;}
}
function ca_plan(PDO $db,array $d,int $now):array {
 $s=json_decode($d['settings'],true);if(!$d['enabled']||!$s['enabled'])return[];
 $watch=json_decode($d['watched'],true);$near=[];$daily=[];$updates=[];$max=ca_seq($db);
 $q=$db->prepare('SELECT * FROM events WHERE seq>? AND created>=? ORDER BY seq');$q->execute([min($d['near_cursor'],$d['daily_cursor'],$d['update_cursor']),$d['created']]);
 foreach($q as $e){$r=json_decode($e['incident'],true);if($e['kind']==='new'&&ca_matches($r,$s)){if($e['seq']>$d['near_cursor'])$near[$r['id']]=true;if($e['seq']>$d['daily_cursor'])$daily[$r['id']]=true;}
 if($e['kind']==='update'&&$e['seq']>$d['update_cursor']&&isset($watch[$r['id']])&&$e['seq']>$watch[$r['id']])$updates[$r['id']]=true;
 }
 $plans=[];$local=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone($s['timezone']));$day=$local->format('Y-m-d');
 if(ca_fresh($s,$now)&&$s['nearby']&&count($near)&&$now-(int)$d['near_sent']>=3600)$plans[]=['kind'=>'nearby','count'=>count($near),'cursor'=>$max,'day'=>''];
 if(ca_fresh($s,$now)&&$s['daily']&&(int)$local->format('G')>=$s['hour']&&$d['daily_day']!==$day)$plans[]=['kind'=>'daily','count'=>count($daily),'cursor'=>$max,'day'=>$day];
 if($s['updates']&&count($updates)&&$now-(int)$d['update_sent']>=3600)$plans[]=['kind'=>'updates','count'=>count($updates),'cursor'=>$max,'day'=>''];
 return $plans;
}
function ca_payload(array $plan):array {
 $n=$plan['count'];$body=match($plan['kind']){'nearby'=>"$n new ".($n===1?'incident':'incidents')." reported in your saved area.",'daily'=>"$n newly collected ".($n===1?'report matches':'reports match')." your area since your last summary.",'updates'=>"Published details changed for $n saved ".($n===1?'report.':'reports.')};
 return ['aps'=>['alert'=>['title'=>$plan['kind']==='daily'?'Your neighborhood summary':($plan['kind']==='updates'?'Saved report updates':'CrimeWatch nearby'),'body'=>$body],'sound'=>'default','thread-id'=>'crimewatch-'.$plan['kind']],'kind'=>$plan['kind']];
}
