<?php
// Test-only adapter: create through the same file writer as real uploads.
require_once dirname(__DIR__).'/system/core/media-records.php';
function fixture_media_source(string $bytes,bool $text): CmsFilePreparedSource {
    $s=cms_file_stream_temp();try {cms_file_stream_write($s,$bytes);rewind($s);return CmsFilePreparedSource::prepare($s,strlen($bytes),$text);}finally{fclose($s);}
}
function fixture_media(PDO $db,string $path,string $bytes): array {
    return cms_transaction($db,static function(PDO $db)use($path,$bytes){
        $parts=explode('/',$path);$name=array_pop($parts);$parent='';
        foreach($parts as $part){$next=($parent===''?'':$parent.'/').$part;if(!cms_media_record_by_path($db,$next))cms_media_record_folder_inside($db,$parent,$part);$parent=$next;}
        $mime=cms_media_record_extensions()[strtolower(pathinfo($name,PATHINFO_EXTENSION))];
        return cms_media_record_create_inside($db,$parent,$name,1,fixture_media_source($bytes,$mime==='text/plain'),$mime,strlen($bytes));
    });
}
function fixture_media_read(PDO $db,string $address): string {
    return cms_transaction($db,static function(PDO $db)use($address){$f=cms_media_record_open($db,$address);try{return stream_get_contents($f['stream']);}finally{fclose($f['stream']);}});
}
