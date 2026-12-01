<?php
declare(strict_types=1);
require_once __DIR__.'/member-lib.php';

const CWRS_TERMS='2026-12-01-v1';
const CWRS_RIGHTS='I am the copyright owner of every photo or video I upload. I keep ownership and give CrimeWatch nonexclusive permission to review, edit, publish and republish the files with its coverage, without a limit on the number of uses.';
const CWRS_MAX_IMAGE=8*1024*1024;
const CWRS_MAX_VIDEO=24*1024*1024;
const CWRS_MAX_STORAGE=96*1024*1024;
const CWRS_COUNTIES=['polk'=>'Polk','san-jacinto'=>'San Jacinto','liberty'=>'Liberty','angelina'=>'Angelina','other'=>'Other'];

function cwrs_headers(): void {
 header('Cache-Control: private, no-store');
 header('X-Content-Type-Options: nosniff');
 header('X-Frame-Options: DENY');
 header('Referrer-Policy: no-referrer');
 header('X-Robots-Tag: noindex, nofollow');
 header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}
function cwrs_escape(mixed $s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cwrs_dir(): string {
 $base=realpath(cw_config()['dir']);$doc=realpath((string)($_SERVER['DOCUMENT_ROOT']??''));
 if(!$base||!$doc||$doc==='/'||$base===$doc||str_starts_with($base,$doc.DIRECTORY_SEPARATOR))throw new RuntimeException('Private storage unavailable');
 $dir=$base.'/reader-submissions-v1';
 if(!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir))throw new RuntimeException('Private storage unavailable');
 if(is_link($dir)||realpath($dir)!==$dir)throw new RuntimeException('Private storage unavailable');
 @chmod($dir,0700);
 return $dir;
}
function cwrs_db(): PDO {
 static $db;
 if($db instanceof PDO)return $db;
 $file=cwrs_dir().'/queue.sqlite';
 if(is_link($file))throw new RuntimeException('Private storage unavailable');
 $db=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 @chmod($file,0600);
 $db->exec("PRAGMA busy_timeout=5000;CREATE TABLE IF NOT EXISTS submissions(
 id TEXT PRIMARY KEY, reader_id INTEGER NOT NULL, headline TEXT NOT NULL, facts TEXT NOT NULL, event_date TEXT NOT NULL, location TEXT NOT NULL, county TEXT NOT NULL, evidence TEXT NOT NULL, source_url TEXT NOT NULL,
 media TEXT NOT NULL DEFAULT '', media_mime TEXT NOT NULL DEFAULT '', media_size INTEGER NOT NULL DEFAULT 0, license_version TEXT NOT NULL DEFAULT '', license_text TEXT NOT NULL DEFAULT '',
 status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','rejected')), submitted_at INTEGER NOT NULL, decided_at INTEGER, decision_note TEXT NOT NULL DEFAULT ''
 );CREATE INDEX IF NOT EXISTS cwrs_submitted ON submissions(reader_id,submitted_at);CREATE INDEX IF NOT EXISTS cwrs_queue ON submissions(status,submitted_at);");
 return $db;
}
function cwrs_text(array $input,string $key,int $max,bool $required=false): string {
 $v=$input[$key]??'';
 if(!is_string($v)||!preg_match('//u',$v))throw new InvalidArgumentException('Check '.$key.'.');
 $v=trim(str_replace(["\r\n","\r"],"\n",$v));
 if(strlen($v)>$max||($required&&$v==='')||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))throw new InvalidArgumentException('Check '.$key.'.');
 return $v;
}
function cwrs_url(string $v): string {
 if($v==='')return '';
 $p=parse_url($v);
 if(!filter_var($v,FILTER_VALIDATE_URL)||!is_array($p)||strtolower($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'])||isset($p['pass']))throw new InvalidArgumentException('Use an HTTPS source link without sign-in information.');
 return $v;
}
function cwrs_fields(array $input): array {
 $county=cwrs_text($input,'county',20,true);
 if(!isset(CWRS_COUNTIES[$county]))throw new InvalidArgumentException('Choose a county.');
 $date=cwrs_text($input,'event_date',10,true);
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('America/Chicago'));
 $today=new DateTimeImmutable('today',new DateTimeZone('America/Chicago'));
 if(!$d||$d->format('Y-m-d')!==$date||$d>$today)throw new InvalidArgumentException('Enter a real event date, no later than today.');
 $evidence=cwrs_text($input,'evidence',2000);
 $url=cwrs_url(cwrs_text($input,'source_url',1000));
 return [
  'headline'=>cwrs_text($input,'headline',160,true),'facts'=>cwrs_text($input,'facts',6000,true),
  'event_date'=>$date,'location'=>cwrs_text($input,'location',180,true),'county'=>$county,
  'evidence'=>$evidence,'source_url'=>$url
 ];
}
function cwrs_media(array $upload,string $attested,string $version): array {
 $error=$upload['error']??UPLOAD_ERR_NO_FILE;
 if($error===UPLOAD_ERR_NO_FILE)return ['mime'=>'','size'=>0,'tmp'=>'','license_version'=>'','license_text'=>''];
 if($error!==UPLOAD_ERR_OK)throw new InvalidArgumentException('The upload did not finish. Check the file size and try again.');
 if($attested!=='1'||$version!==CWRS_TERMS)throw new InvalidArgumentException('Confirm that you own the file and agree to the current submission terms.');
 $tmp=$upload['tmp_name']??'';
 if(!is_string($tmp)||!is_uploaded_file($tmp))throw new InvalidArgumentException('Invalid upload.');
 $size=filesize($tmp);
 if(!$size||$size>CWRS_MAX_VIDEO)throw new InvalidArgumentException('Files must be no larger than 24 MB.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
 if(in_array($mime,['image/jpeg','image/png','image/webp'],true)){
  $dimensions=@getimagesize($tmp);
  if($size>CWRS_MAX_IMAGE||!$dimensions||$dimensions[0]<1||$dimensions[1]<1||$dimensions[0]>6000||$dimensions[1]>6000||$dimensions[0]*$dimensions[1]>24000000||($dimensions['mime']??'')!==$mime)throw new InvalidArgumentException('Images must be JPEG, PNG or WebP, under 8 MB and up to 24 megapixels.');
 }elseif($mime==='video/mp4'||$mime==='video/quicktime'){
  $prefix=file_get_contents($tmp,false,null,0,16);
  if(!is_string($prefix)||strlen($prefix)<16||substr($prefix,4,4)!=='ftyp')throw new InvalidArgumentException('Upload an MP4 or MOV video.');
 }else throw new InvalidArgumentException('Use JPEG, PNG, WebP, MP4 or MOV.');
 return ['mime'=>$mime,'size'=>$size,'tmp'=>$tmp,'license_version'=>CWRS_TERMS,'license_text'=>CWRS_RIGHTS];
}
function cwrs_add(int $reader,array $input,array $upload): string {
 $f=cwrs_fields($input);$m=cwrs_media($upload,cwrs_text($input,'owns_media',1),cwrs_text($input,'terms_version',24));
 if(!$m['size']&&$f['evidence']===''&&$f['source_url']==='')throw new InvalidArgumentException('Add a source link, tell the editor how to verify the story, or attach your original media.');
 $db=cwrs_db();$id=bin2hex(random_bytes(16));$file='';$stored=false;$db->exec('BEGIN IMMEDIATE');
 try{
  $st=$db->prepare('SELECT COUNT(*) FROM submissions WHERE reader_id=? AND submitted_at>=?');$st->execute([$reader,time()-86400]);
  if((int)$st->fetchColumn()>=3)throw new InvalidArgumentException('Please limit submissions to three per day.');
  if((int)$db->query('SELECT COUNT(*) FROM submissions')->fetchColumn()>=5000)throw new InvalidArgumentException('The review queue is full. Please try later.');
  if($m['size']){
   $total=(int)$db->query('SELECT COALESCE(SUM(media_size),0) FROM submissions')->fetchColumn();
   $dir=cwrs_dir();$free=disk_free_space($dir);
   if($total+$m['size']>CWRS_MAX_STORAGE||$free===false||$free-$m['size']<32*1024*1024)throw new InvalidArgumentException('The media queue is full. You can submit a source link or verification notes instead.');
   $file=$dir.'/'.$id.'.upload';
   if(!move_uploaded_file($m['tmp'],$file))throw new RuntimeException('Upload could not be stored');
   $stored=true;if(!chmod($file,0600))throw new RuntimeException('Unable to protect upload');
  }
  $db->prepare('INSERT INTO submissions(id,reader_id,headline,facts,event_date,location,county,evidence,source_url,media,media_mime,media_size,license_version,license_text,submitted_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$id,$reader,$f['headline'],$f['facts'],$f['event_date'],$f['location'],$f['county'],$f['evidence'],$f['source_url'],$stored?basename($file):'',$m['mime'],$m['size'],$m['license_version'],$m['license_text'],time()]);
  $db->exec('COMMIT');return $id;
 }catch(Throwable $e){$db->exec('ROLLBACK');if($stored)@unlink($file);throw $e;}
}
function cwrs_id(mixed $id): string {
 if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Invalid submission.');
 return $id;
}
function cwrs_review(array $input): void {
 $id=cwrs_id($input['id']??null);$decision=cwrs_text($input,'decision',8,true);$note=cwrs_text($input,'decision_note',1000,true);
 if(!in_array($decision,['approved','rejected'],true))throw new InvalidArgumentException('Choose a valid decision.');
 if($decision==='approved'&&($input['reviewed']??null)!=='1')throw new InvalidArgumentException('Confirm that you reviewed the facts, evidence and any media clearance.');
 $st=cwrs_db()->prepare("UPDATE submissions SET status=?,decision_note=?,decided_at=? WHERE id=? AND status='pending'");
 $st->execute([$decision,$note,time(),$id]);
 if($st->rowCount()!==1)throw new InvalidArgumentException('This submission is no longer pending.');
}
function cwrs_download(string $id): never {
 $st=cwrs_db()->prepare('SELECT media,media_mime,media_size FROM submissions WHERE id=?');$st->execute([$id]);$r=$st->fetch();
 $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','video/mp4'=>'mp4','video/quicktime'=>'mov'];
 if(!$r||($r['media']??'')!==$id.'.upload'||!isset($ext[$r['media_mime']])){http_response_code(404);exit;}
 $path=cwrs_dir().'/'.$r['media'];
 if(is_link($path)||!is_file($path)||filesize($path)!==(int)$r['media_size']){http_response_code(404);exit;}
 header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="reader-upload.'.$ext[$r['media_mime']].'"');
 header('Content-Length: '.(int)$r['media_size']);readfile($path);exit;
}
