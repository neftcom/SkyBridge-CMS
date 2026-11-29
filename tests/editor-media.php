<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/editor-media.php';
$dir=sys_get_temp_dir().'/sps-editor-media-'.bin2hex(random_bytes(8));mkdir($dir,0700);
$count=0;
function check_editor_media($ok,$label) {global $count;if(!$ok)throw new LogicException($label);$count++;}
try {
    foreach(['page'] as $scope)check_editor_media(sps_editor_media_scope($scope),'Allowed scope');
    foreach(['newstape','jobs','scientific','events','../news','editor','',[],null] as $scope)check_editor_media(!sps_editor_media_scope($scope),'Denied scope');
    $file=$dir.'/upload';
    file_put_contents($file,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4////fwAJ+wP9KobjigAAAABJRU5ErkJggg=='));
    check_editor_media(sps_editor_media_type($file,'image')===['mime'=>'image/png','ext'=>'png'],'Detected PNG');
    check_editor_media(sps_editor_media_type($file,'file')['ext']==='png','Image as attachment');
    check_editor_media(sps_media_type_matches('png',$file)&&!sps_media_type_matches('jpg',$file),'Common upload inspection');
    $valid=file_get_contents($file);
    file_put_contents($file,substr($valid,0,8));
    check_editor_media(!sps_media_type_matches('png',$file)&&sps_editor_media_type($file,'image')===null,'Signature alone is insufficient');
    file_put_contents($file,substr($valid,0,33));
    if (function_exists('imagecreatefrompng')&&sps_image_memory_budget()>16*1024*1024+8)
        check_editor_media(!sps_media_type_matches('png',$file),'Bounded decoder rejects truncated image');
    file_put_contents($file,$valid);
    $digest=hash_file('sha256',$file);$name=sps_editor_media_name($digest,'png');
    check_editor_media($name==='asset_'.$digest.'.png','Stable name');
    check_editor_media(sps_editor_media_existing($file,$digest),'Existing matching content');
    check_editor_media(!sps_editor_media_existing($dir.'/absent',$digest),'Missing file');
    try{sps_editor_media_existing($file,str_repeat('0',64));throw new LogicException('Bad digest accepted');}catch(RuntimeException $error){$count++;}
    symlink($file,$dir.'/link');
    check_editor_media(sps_editor_media_type($dir.'/link','image')===null,'Reject symlink');
    try{sps_editor_media_existing($dir.'/link',$digest);throw new LogicException('Link accepted');}catch(RuntimeException $error){$count++;}
    file_put_contents($file,"plain text\n");
    check_editor_media(sps_editor_media_type($file,'file')===['mime'=>'text/plain','ext'=>'txt'],'Text file');
    check_editor_media(sps_editor_media_type($file,'image')===null,'Text not image');
    check_editor_media(!sps_media_type_matches('png',$file)&&!sps_media_type_matches('php',$file),'No extension-only acceptance');
    try{sps_editor_media_name($digest,'php');throw new LogicException('PHP accepted');}catch(InvalidArgumentException $error){$count++;}
    echo "PASS: $count editor media checks.\n";
} finally {foreach(glob($dir.'/*') as $p)unlink($p);rmdir($dir);}
