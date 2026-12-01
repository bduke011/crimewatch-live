<?php
declare(strict_types=1);
require_once __DIR__.'/member-lib.php';
require_once __DIR__.'/newsdesk-lib.php';

nd_headers();
header('Cache-Control: no-store, private');
header('Vary: Authorization');
if (($_SERVER['REQUEST_METHOD']??'GET') !== 'GET') {
    header('Allow: GET');
    cw_json(['error'=>'Method not allowed.'],405);
}
cw_native_required();
$county=$_GET['county']??'';
if (!in_array($county,['','polk','san-jacinto','texas'],true)) {
    cw_json(['error'=>'Unknown coverage area.'],400);
}
function cw_news_source_url($value): ?string {
    if (!is_string($value) || !filter_var($value,FILTER_VALIDATE_URL)) return null;
    $parts=parse_url($value);
    if (is_array($parts) && in_array(strtolower(rtrim($parts['host']??'','.')),['crimewatch.live','www.crimewatch.live'],true)
        && in_array(strtolower(rawurldecode($parts['path']??'')),['/local/news-story-editor.php','/local/reader-submissions.php','/local/newsdesk-admin.php'],true)) return null;
    return is_array($parts) && strtolower($parts['scheme']??'')==='https'
        && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) ? $value : null;
}
try {
    $rows=nd_store(cw_config()['dir'],static function(array $store) use($county): array {
        $rows=$county !== '' ? nd_reader_rows($store,$county)
            : array_merge(nd_reader_rows($store,'polk'),nd_reader_rows($store,'san-jacinto'));
        if ($county === '') {
            usort($rows,static fn(array $a,array $b): int => strcmp($b['at'],$a['at']));
            $rows=array_slice($rows,0,80);
        }
        $sources=[];
        foreach ($store['stories']??[] as $story) {
            if (!is_array($story) || ($story['status']??'')!=='published') continue;
            $revision=$story['revision']??null;
            if (is_string($revision)) $sources[$revision]=cw_news_source_url($story['source_url']??null);
        }
        foreach ($rows as &$row) {
            $row['app_source_url']=cw_news_source_url($row['source_url']??null)
                ?? ($sources[$row['revision']??'']??null);
        }
        unset($row);
        return $rows;
    });
    $stories=[];
    foreach ($rows as $r) {
        $id=$r['revision']??'';
        if (!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)) continue;
        $photo=$r['photo']??null;
        $stories[]=[
            'id'=>$id, 'county'=>$r['county'], 'title'=>$r['title'],
            'summary'=>$r['summary'], 'publishedAt'=>$r['at'],
            'issuedAt'=>$r['issued_at'], 'source'=>$r['source'], 'sourceUrl'=>$r['app_source_url'],
            'photo'=>is_array($photo) ? [
                'alt'=>(string)($photo['alt']??''), 'credit'=>(string)($photo['credit']??''),
                'caption'=>(string)($photo['caption']??'')
            ] : null,
        ];
    }
    cw_json(['stories'=>$stories]);
} catch (Throwable) {
    cw_json(['error'=>'The News Desk is temporarily unavailable.'],503);
}
