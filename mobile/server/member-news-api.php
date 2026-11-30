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
try {
    $rows=nd_store(cw_config()['dir'],static function(array $store) use($county): array {
        if ($county !== '') return nd_reader_rows($store,$county);
        $rows=array_merge(nd_reader_rows($store,'polk'),nd_reader_rows($store,'san-jacinto'));
        usort($rows,static fn(array $a,array $b): int => strcmp($b['at'],$a['at']));
        return array_slice($rows,0,80);
    });
    $stories=[];
    foreach ($rows as $r) {
        $id=$r['revision']??'';
        if (!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)) continue;
        $photo=$r['photo']??null;
        $stories[]=[
            'id'=>$id, 'county'=>$r['county'], 'title'=>$r['title'],
            'summary'=>$r['summary'], 'publishedAt'=>$r['at'],
            'issuedAt'=>$r['issued_at'], 'source'=>$r['source'],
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
