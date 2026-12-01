<?php
declare(strict_types=1);

const CWDE_COUNTIES = ['all'=>'Polk & San Jacinto','polk'=>'Polk County','san-jacinto'=>'San Jacinto County'];
const CWDE_TOPICS = ['local'=>'Local News','texas'=>'Texas News','legislation'=>'Texas Legislation','devotional'=>'Daily Devotional'];
const CWDE_DEFAULT = ['local','texas','legislation'];

function cwde_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function cwde_read_county(mixed $value): string {
    return is_string($value) && isset(CWDE_COUNTIES[$value]) ? $value : 'all';
}
function cwde_read_sections(mixed $list, bool $strict = false): array {
    if (!is_array($list) || count($list)>count(CWDE_TOPICS)) {
        if ($strict) throw new InvalidArgumentException('Choose up to four sections.');
        return CWDE_DEFAULT;
    }
    $seen=[];
    foreach ($list as $topic) {
        if ($topic==='') continue;
        if (!is_string($topic) || !isset(CWDE_TOPICS[$topic]) || isset($seen[$topic])) {
            if ($strict) throw new InvalidArgumentException('Each section can only be used once.');
            return CWDE_DEFAULT;
        }
        $seen[$topic]=true;
    }
    if (!$seen) {
        if ($strict) throw new InvalidArgumentException('Choose at least one section.');
        return CWDE_DEFAULT;
    }
    return array_keys($seen);
}
function cwde_prefs_database(): PDO {
    $db=cw_member_db();
    // Deliberately create no state on read. An explicit Save creates the small table
    // and trigger together; reader deletion does not rely on a foreign_keys pragma.
    return $db;
}
function cwde_prefs_read(PDO $db,int $readerId,string $defaultCounty): array {
    if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='cw_daily_edition_prefs'")->fetchColumn()) {
        return ['county'=>$defaultCounty,'sections'=>CWDE_DEFAULT];
    }
    $st=$db->prepare('SELECT county,sections FROM cw_daily_edition_prefs WHERE reader_id=?');
    $st->execute([$readerId]);$row=$st->fetch(PDO::FETCH_ASSOC);
    return $row
      ? ['county'=>cwde_read_county($row['county']),'sections'=>cwde_read_sections(json_decode($row['sections'],true))]
      : ['county'=>$defaultCounty,'sections'=>CWDE_DEFAULT];
}
function cwde_prefs_save(PDO $db,int $readerId,string $county,array $sections): void {
    $db->beginTransaction();
    try {
        $db->exec('CREATE TABLE IF NOT EXISTS cw_daily_edition_prefs(reader_id INTEGER PRIMARY KEY,county TEXT NOT NULL,sections TEXT NOT NULL)');
        $db->exec('CREATE TRIGGER IF NOT EXISTS cw_daily_edition_delete AFTER DELETE ON readers BEGIN DELETE FROM cw_daily_edition_prefs WHERE reader_id=OLD.id; END');
        // An account deleted by a concurrent request must not acquire new orphan preferences.
        $st=$db->prepare('INSERT INTO cw_daily_edition_prefs(reader_id,county,sections) SELECT id,?,? FROM readers WHERE id=? AND verified_at IS NOT NULL ON CONFLICT(reader_id) DO UPDATE SET county=excluded.county,sections=excluded.sections');
        $st->execute([$county,json_encode($sections,JSON_THROW_ON_ERROR),$readerId]);
        if ($st->rowCount()!==1) throw new RuntimeException('Active reader not found.');
        $db->commit();
    } catch (Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
}
function cwde_source(mixed $value): ?string {
    if (!is_string($value)||!filter_var($value,FILTER_VALIDATE_URL)) return null;
    $parts=parse_url($value);
    if (is_array($parts) && in_array(strtolower(rtrim($parts['host']??'','.')),['crimewatch.live','www.crimewatch.live'],true)
        && in_array(strtolower(rawurldecode($parts['path']??'')),['/local/news-story-editor.php','/local/reader-submissions.php','/local/newsdesk-admin.php'],true)) return null;
    return is_array($parts)&&strtolower($parts['scheme']??'')==='https'
        &&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass']) ? $value : null;
}
// Support deployed projections that omit the revision and source URL. Join on
// the exact published snapshot only, never the underlying incoming draft.
function cwde_news_rows(array $store,array $counties): array {
    $index=[];$byRevision=[];$rows=[];
    $snapshotKey=static function(mixed $county,array $row): ?string {
        if(!is_string($county)||!is_string($row['title']??null)||!is_string($row['summary']??null)||!is_string($row['at']??null))return null;
        return hash('sha256',serialize([$county,$row['title'],$row['summary'],$row['at']]));
    };
    foreach($store['stories']??[] as $key=>$story){
        if(!is_array($story)||($story['status']??null)!=='published'||!is_array($story['publication']??null))continue;
        $rev=$story['revision']??$key;
        if(!is_string($rev)||!preg_match('/^[a-f0-9]{64}$/D',$rev))continue;
        $id=$snapshotKey($story['county']??null,$story['publication']);
        if($id===null)continue;
        $meta=['revision'=>$rev,'source_url'=>cwde_source($story['source_url']??null),'snapshot'=>$id];
        $byRevision[$rev]=$meta;
        $index[$id]=array_key_exists($id,$index)?null:$meta;
    }
    foreach($counties as $county){
        foreach(nd_reader_rows($store,$county) as $row){
            if(!is_array($row))continue;
            $snapshot=$snapshotKey($row['county']??null,$row);$rev=$row['revision']??null;
            $meta=is_string($rev)?($byRevision[$rev]??null):($index[$snapshot??'']??null);
            if(!$meta||$snapshot!==$meta['snapshot'])continue;
            $row['revision']=$meta['revision'];
            $row['source_url']=cwde_source($row['source_url']??$row['url']??null)??$meta['source_url'];
            $rows[]=$row;
        }
    }
    return $rows;
}
function cwde_timestamp(mixed $value): int {
    if (!is_string($value)||!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D',$value))return 0;
    $parsed=strtotime($value);
    return $parsed===false?0:$parsed;
}
function cwde_project(array $rows,array $counties,int $now): array {
    $index=[];
    foreach($rows as $row){
        if(!is_array($row))continue;
        $id=$row['revision']??null;$ts=cwde_timestamp($row['at']??null);
        if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||$ts<=0||$ts>$now
          ||!in_array($row['county']??null,$counties,true)
          ||!is_string($row['title']??null)||trim($row['title'])===''
          ||!is_string($row['summary']??null)||trim($row['summary'])==='')continue;
        $row['ts']=$ts;
        $row['source_url']=cwde_source($row['source_url']??$row['url']??null);
        $index[$id]=$row;
    }
    $items=array_values($index);
    usort($items,static fn(array $a,array $b): int => ($b['ts']<=>$a['ts'])?:strcmp($a['revision'],$b['revision']));
    return $items;
}
function cwde_local_date(int $ts): string {
    return (new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone('America/Chicago'))->format('Y-m-d');
}
function cwde_day_name(int $ts,string $format='l, F j, Y'): string {
    return (new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone('America/Chicago'))->format($format);
}
function cwde_blurb(string $text): string {
    $text=trim(preg_replace('/\s+/u',' ',$text)??'');
    if(preg_match('/^(.{1,215})(?:\s+|\z)/us',$text,$match))return $match[1].(strlen($match[1])<strlen($text)?'…':'');
    return preg_match('/^.{1,215}/us',$text,$m)?$m[0].'…':'';
}
function cwde_story_sections(array $rows,array $prefs,int $now): array {
    $out=[];$local=$prefs['county']==='all'?['polk','san-jacinto']:[$prefs['county']];
    foreach($prefs['sections'] as $section){
        $out[$section]=match($section){
            'local'=>array_slice(cwde_project($rows,$local,$now),0,5),
            'texas'=>array_slice(cwde_project($rows,['texas'],$now),0,4),
            default=>[],
        };
    }
    return $out;
}
