<?php
require_once dirname(__DIR__,2).'/system/core/blocks.php';
require_once dirname(__DIR__,2).'/system/core/file-references.php';
require_once dirname(__DIR__,2).'/system/core/localized-text.php';
require_once dirname(__DIR__,2).'/system/storage/image-variants.php';
function cms_gallery_db(): PDO {return cms_module_db('gallery');}
function cms_gallery_albums(): array {
    if (!cms_db_exists()) return [];
    return cms_gallery_db()->query('SELECT * FROM mod_gallery__albums ORDER BY id')->fetchAll();
}
function cms_gallery_album(PDO $db,int $id): array {
    return cms_query($db,'SELECT * FROM mod_gallery__albums WHERE id=?',[$id])->fetch() ?: throw new InvalidArgumentException('Album not found.');
}
function cms_gallery_album_title(array $album,string $locale): string {
    return cms_text_version($album['title'],$album['title_i18n'],$locale,4096);
}
function cms_gallery_caption(array $item,string $locale): string {
    return $locale===$item['locale']?$item['caption']:cms_text_version($item['caption'],$item['caption_i18n'],$locale,16384);
}
function cms_gallery_save_album(array $post): int {
    $id=cms_block_int($post['album']??0);$rev=cms_block_int($post['revision']??0);
    $title=cms_plain_text($post['title']??null,4096);$db=cms_gallery_db();
    $versions=array_key_exists('translations',$post)?cms_text_versions_encode($post['translations'],4096):null;
    if (!$id) {
        if ($rev!==0) throw new InvalidArgumentException('Invalid revision.');
        cms_query($db,'INSERT INTO mod_gallery__albums(title,title_i18n) VALUES(?,?)',[$title,$versions??'{}']);return (int)$db->lastInsertId();
    }
    if (cms_query($db,'UPDATE mod_gallery__albums SET title=?,title_i18n=coalesce(?,title_i18n),revision=revision+1 WHERE id=? AND revision=?',[$title,$versions,$id,$rev])->rowCount()!==1)
        throw new DomainException('Album changed.');
    return $id;
}
function cms_gallery_save_item(array $post): void {
    $album=cms_block_int($post['album']??null,1);$id=cms_block_int($post['item']??0);$revision=cms_block_int($post['revision']??0);
    $url=cms_file_reference($post['image_url']??null,'image');
    $caption=cms_plain_text($post['caption']??'',16384,true);$locale=cms_language($post['locale']??null);
    $versions=array_key_exists('translations',$post)?cms_text_versions($post['translations'],16384):null;
    $position=cms_block_int($post['position']??0);$public=isset($post['public'])?1:0;
    cms_transaction(cms_gallery_db(),static function(PDO $db) use($album,$id,$revision,$url,$caption,$locale,$position,$public,$versions) {
        cms_gallery_album($db,$album);
        if ($versions===null&&$id) {
            $old=cms_query($db,'SELECT caption_i18n FROM mod_gallery__items WHERE album_id=? AND id=? AND revision=?',[$album,$id,$revision])->fetchColumn();
            if ($old===false) throw new DomainException('Image changed.');
            $versions=cms_text_versions_read($old,16384);
        }
        $versions??=[];
        if (isset($versions[$locale])&&$versions[$locale]!==$caption) throw new InvalidArgumentException('Use the original caption for its source language.');
        unset($versions[$locale]);$versions=cms_text_versions_encode($versions,16384);
        if (!$id) {
            if ($revision!==0) throw new InvalidArgumentException('Invalid revision.');
            cms_query($db,'INSERT INTO mod_gallery__items(album_id,image_url,caption,locale,position,public,caption_i18n) VALUES(?,?,?,?,?,?,?)',[$album,$url,$caption,$locale,$position,$public,$versions]);
            $id=(int)$db->lastInsertId();
        } elseif (cms_query($db,'UPDATE mod_gallery__items SET image_url=?,caption=?,locale=?,position=?,public=?,caption_i18n=?,revision=revision+1 WHERE album_id=? AND id=? AND revision=?',[$url,$caption,$locale,$position,$public,$versions,$album,$id,$revision])->rowCount()!==1)
            throw new DomainException('Image changed.');
        cms_media_ref_replace($db,'gallery',(string)$album,(string)$id,['image'=>['path'=>$url,'public'=>$public===1]]);
    });
}
function cms_gallery_delete_item(array $post): void {
    $album=cms_block_int($post['album']??null,1);$id=cms_block_int($post['item']??null,1);$rev=cms_block_int($post['revision']??null,1);
    cms_transaction(cms_gallery_db(),static function(PDO $db) use($album,$id,$rev) {
        if (cms_query($db,'DELETE FROM mod_gallery__items WHERE album_id=? AND id=? AND revision=?',[$album,$id,$rev])->rowCount()!==1)
            throw new DomainException('Image changed.');
        cms_media_ref_replace($db,'gallery',(string)$album,(string)$id,[]);
    });
}
function cms_gallery_items(PDO $db,int $album,int $number,int $size,bool $public=false,?int $selected=null): array {
    $where='album_id=?'.($public?' AND public=1':'').($selected!==null?' AND id=?':'');
    $args=$selected===null?[$album]:[$album,$selected];
    $total=(int)cms_query($db,'SELECT count(*) FROM mod_gallery__items WHERE '.$where,$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $rows=cms_query($db,'SELECT * FROM mod_gallery__items WHERE '.$where.' ORDER BY position,id LIMIT ? OFFSET ?',[...$args,$size,($number-1)*$size])->fetchAll();
    $locale=$public?cms_content_locale():null;
    foreach($rows as &$row) {
        if ($public) $row['caption']=cms_gallery_caption($row,$locale);
        else $row['translations']=cms_text_versions_read($row['caption_i18n'],16384);
        try {$row['url']=cms_file_reference($row['image_url'],'image',false);$row['thumbnail']=sps_image_variant_url($row['url'],'card');}
        catch (InvalidArgumentException $e) {$row['url']='';}
    }
    unset($row);return ['items'=>$rows,'number'=>$number,'pages'=>$pages];
}

function cms_gallery_search(PDO $db,array $block,string $kind): iterable {
    if (!in_array($kind,['all','gallery'],true)) return;
    $album=(int)$block['config']['album'];
    $locale=cms_content_locale();$label=cms_gallery_album_title(cms_gallery_album($db,$album),$locale);
    $sql="SELECT id,caption,caption_i18n,locale,image_url FROM mod_gallery__items WHERE album_id=? AND public=1 ORDER BY position,id";
    foreach(cms_query($db,$sql,[$album]) as $r) {
        $caption=cms_gallery_caption($r,$locale);
        try {$url=cms_file_reference($r['image_url'],'image',false);}catch(InvalidArgumentException $e){continue;}
        yield ['kind'=>'gallery','params'=>['pi'=>(string)$r['id']],'title'=>$caption!==''?$caption:$label,'summary'=>$label];
    }
}
