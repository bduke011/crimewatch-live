<?php
declare(strict_types=1);
const CWED_PATH = '/local/news-story-editor.php';
const CWED_BYTES = 4194304;
function cwed_reference(string $id): string {
    if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new InvalidArgumentException('Invalid story reference.');
    return 'https://crimewatch.live'.CWED_PATH.'?draft='.$id;
}
function cwed_latest(array $state,string $id): ?array {
    $url=cwed_reference($id); $latest=null;
    foreach ($state['stories'] as $story) {
        if (($story['source_url']??null)===$url && ($story['editor_owner']??false)===true) $latest=$story;
    }
    return $latest;
}
function cwed_input(array $post,string $id,?array $previous): array {
    $county=nd_value($post,'county',16,true);
    $source=match($county){'polk'=>'manual-polk','san-jacinto'=>'manual-sanjac',default=>throw new InvalidArgumentException('Choose a county.')};
    if($previous && $previous['source']!==$source) throw new InvalidArgumentException('The county cannot change on a revision. Start a new story instead.');
    $copy=nd_value($post,'summary',900,true);
    $title=nd_value($post,'title',180,true);
    if(preg_match('~https?://~i',$copy.' '.$title)) throw new InvalidArgumentException('Keep the story text free of URLs. Put verification notes in the separate field.');
    return nd_input(['source'=>$source,'source_url'=>cwed_reference($id),'issued_at'=>$previous['issued_at']??gmdate('Y-m-d\TH:i:s\Z'),'title'=>$title,'summary'=>$copy,'evidence'=>$post['evidence']??'','category'=>$post['category']??'','flags'=>'Owner editorial; explicit approval required']);
}
function cwed_photo(array $file,array $post): ?array {
    $error=$file['error']??UPLOAD_ERR_NO_FILE;
    if($error===UPLOAD_ERR_NO_FILE)return null;
    if($error!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||!is_int($file['size']??null)||$file['size']<1||$file['size']>CWED_BYTES) throw new InvalidArgumentException('Upload a JPG, PNG or WebP photo no larger than 4 MB.');
    if(($post['photo_rights']??'')!=='yes')throw new InvalidArgumentException('Confirm CrimeWatch has the right to use this photo.');
    $alt=nd_value($post,'photo_alt',180,true); $credit=nd_value($post,'photo_credit',100,true);
    $info=@getimagesize($file['tmp_name']);
    if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||min($info[0],$info[1])<1||max($info[0],$info[1])>6000||($info[0]*$info[1])>12000000) throw new InvalidArgumentException('Use a JPG, PNG or WebP up to 6,000 px per side and 12 megapixels.');
    if(!function_exists('imagecreatefromstring'))throw new RuntimeException('Photo processing is unavailable.');
    $source=@imagecreatefromstring(file_get_contents($file['tmp_name']));
    if(!$source)throw new InvalidArgumentException('The photo could not be read.');
    $output=imagecreatetruecolor(1280,720);
    if(!$output)throw new RuntimeException('Photo processing is unavailable.');
    imagefilledrectangle($output,0,0,1279,719,imagecolorallocate($output,27,31,40));
    $ratio=min(1280/$info[0],720/$info[1],1); $w=max(1,(int)round($ratio*$info[0])); $h=max(1,(int)round($ratio*$info[1]));
    if(!imagecopyresampled($output,$source,(int)floor((1280-$w)/2),(int)floor((720-$h)/2),0,0,$w,$h,$info[0],$info[1]))throw new RuntimeException('Photo resize failed.');
    ob_start();$ok=imagejpeg($output,null,87);$bytes=ob_get_clean();
    if(!$ok||!is_string($bytes)||strlen($bytes)<1||strlen($bytes)>CWED_BYTES)throw new RuntimeException('Photo encoding failed.');
    return ['data'=>$bytes,'alt'=>$alt,'credit'=>$credit];
}
function cwed_media_file(string $dir,string $name): string {
    if(!preg_match('/^[a-f0-9]{48}\.jpg$/D',$name))throw new RuntimeException('Invalid draft photo.');
    return $dir.'/crimewatch-editor-photos/'.$name;
}
function cwed_write_photo(string $dir,string $bytes): string {
    $folder=$dir.'/crimewatch-editor-photos';
    if((!is_dir($folder)&&!@mkdir($folder,0700))||is_link($folder))throw new RuntimeException('Private photo storage is unavailable.');
    $name=bin2hex(random_bytes(24)).'.jpg'; $path=cwed_media_file($dir,$name);
    $file=fopen($path,'xb');
    if(!$file)throw new RuntimeException('Could not save the draft photo.');
    $ok=false;
    try { if(!chmod($path,0600)||fwrite($file,$bytes)!==strlen($bytes)||!fflush($file))throw new RuntimeException('Could not save the draft photo.'); $ok=true; }
    finally {fclose($file);if(!$ok)@unlink($path);}
    return $name;
}
function cwed_save(array &$state,array $post,string $id,?array $media): array {
    $prior=cwed_latest($state,$id); 
    if(($post['revision']??'')!==($prior['revision']??''))throw new InvalidArgumentException('A newer revision exists. Reload this story before making edits.');
    $input=cwed_input($post,$id,$prior);
    if($media===null&&($post['remove_photo']??'')!=='yes')$media=$prior['editor_photo']??null;
    // Keep the private image out of the public record. Its file ID makes a photo-only change a new revision.
    $input['editor_owner']=true;
    $input['editor_photo']=$media;
    if($prior&&array_intersect_key($prior,$input)===$input)return ['status'=>'duplicate','revision'=>$prior['revision']];
    // Include the previous revision in the hash, so reverting text still creates a new pending decision.
    if($prior)$input['editor_previous']=$prior['revision'];
    $result=nd_ingest($state,$input,false);
    if($result['status']==='paused')throw new InvalidArgumentException('This county’s manual intake is currently paused.');
    if(!in_array($result['status'],['pending','duplicate'],true))throw new RuntimeException('The story did not enter the review queue.');
    return $result;
}

function cwed_sheriff_enabled(): bool {
    $source=nd_sources()['sanjac-sheriff-fb']??null;
    return is_array($source)&&($source['host']??null)==='www.facebook.com'&&($source['county']??null)==='san-jacinto'
      &&($source['auto']??null)===false&&($source['bridge']??null)===false
      &&is_string($source['path']??null)&&preg_match($source['path'],'/61580423765126/posts/example-approved-path')===1;
}
function cwed_sheriff_save(array &$state,array $post): array {
    if(!cwed_sheriff_enabled())throw new RuntimeException('The San Jacinto Facebook manual source is unavailable.');
    $url=nd_value($post,'source_url',600,true);
    $parsed=parse_url($url);
    if(!is_array($parsed)||($parsed['scheme']??null)!=='https'||($parsed['host']??null)!=='www.facebook.com'||!preg_match('~^/61580423765126/posts/[^/]+/?$~D',$parsed['path']??''))
        throw new InvalidArgumentException('Use a post-specific public permalink from the official San Jacinto County Sheriff’s Facebook account.');
    $copy=nd_value($post,'summary',900,true);
    $title=nd_value($post,'title',180,true);
    if(preg_match('~https?://~i',$copy.' '.$title))throw new InvalidArgumentException('Keep the draft free of URLs. Use the dedicated original link field.');
    $input=nd_input(['source'=>'sanjac-sheriff-fb','source_url'=>$url,'issued_at'=>nd_value($post,'issued_at',38,true),'title'=>$title,'summary'=>$copy,'evidence'=>nd_value($post,'evidence',1000,true),'category'=>'sheriff-update','flags'=>'Manual public Facebook lead; approval required']);
    $result=nd_ingest($state,$input,false);
    if(!in_array($result['status'],['pending','duplicate','paused'],true))throw new RuntimeException('The announcement did not enter the review queue.');
    if($result['status']==='paused')throw new InvalidArgumentException('San Jacinto Sheriff Facebook intake is paused.');
    return $result;
}
