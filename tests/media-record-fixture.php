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

// Isolated current-schema source. No data/media original files or legacy
// fixture conversion. The native gate still requires the target PDO build.
function fixture_media_database(string $site): PDO {
    $dir=$site.'/data/private/core';
    if (!is_dir($dir)&&!mkdir($dir,0700,true)) throw new RuntimeException('Fixture database directory unavailable.');
    $path=$dir.'/site.sqlite3';
    if (file_exists($path)||is_link($path)) throw new LogicException('Fixture database must be new.');
    $db=cms_db_connect($path);chmod($path,0600);
    cms_transaction($db,static function(PDO $db): void {
        // Use the real current install path, including the immutable
        // baseline migration receipt (not a simulated historical upgrade).
        cms_core_install_inside($db);
        cms_db_integrity($db);
    });
    return $db;
}
function fixture_media_replace(PDO $db,string $address,string $bytes): void {
    cms_transaction($db,static function(PDO $db) use($address,$bytes): void {
        $row=cms_media_record_by_address($db,$address);
        if (!$row) throw new DomainException('Fixture media unavailable.');
        $version=(int)$row['head_version']+1;
        cms_file_record_write_inside($db,CMS_MEDIA_WORKSPACE,$row['node_id'],$version,1,
            fixture_media_source($bytes,$row['mime']==='text/plain'),$row['mime'],strlen($bytes));
        cms_file_record_advance_inside($db,CMS_MEDIA_WORKSPACE,$row['node_id'],(int)$row['revision'],$version);
    });
}
