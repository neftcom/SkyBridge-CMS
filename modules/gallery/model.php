<?php
require_once dirname(__DIR__,2).'/system/core/blocks.php';
require_once dirname(__DIR__,2).'/system/core/file-references.php';
function cms_gallery_db(): PDO {return cms_module_db('gallery');}
function cms_gallery_albums(): array {
    if (!cms_db_exists()) return [];
    return cms_gallery_db()->query('SELECT * FROM mod_gallery__albums ORDER BY id')->fetchAll();
}
function cms_gallery_album(PDO $db,int $id): array {
    return cms_query($db,'SELECT * FROM mod_gallery__albums WHERE id=?',[$id])->fetch() ?: throw new InvalidArgumentException('Album not found.');
}
function cms_gallery_save_album(array $post): int {
    $id=cms_block_int($post['album']??0);$rev=cms_block_int($post['revision']??0);
    $title=cms_plain_text($post['title']??null,4096);$db=cms_gallery_db();
    if (!$id) {
        if ($rev!==0) throw new InvalidArgumentException('Invalid revision.');
        cms_query($db,'INSERT INTO mod_gallery__albums(title) VALUES(?)',[$title]);return (int)$db->lastInsertId();
    }
    if (cms_query($db,'UPDATE mod_gallery__albums SET title=?,revision=revision+1 WHERE id=? AND revision=?',[$title,$id,$rev])->rowCount()!==1)
        throw new DomainException('Album changed.');
    return $id;
}
function cms_gallery_save_item(array $post): void {
    $album=cms_block_int($post['album']??null,1);$id=cms_block_int($post['item']??0);$revision=cms_block_int($post['revision']??0);
    $url=cms_file_reference($post['image_url']??null,'image');
    $caption=cms_plain_text($post['caption']??'',16384,true);$locale=cms_language($post['locale']??null);
    $position=cms_block_int($post['position']??0);$public=isset($post['public'])?1:0;
    cms_transaction(cms_gallery_db(),static function(PDO $db) use($album,$id,$revision,$url,$caption,$locale,$position,$public) {
        cms_gallery_album($db,$album);
        if (!$id) {
            if ($revision!==0) throw new InvalidArgumentException('Invalid revision.');
            cms_query($db,'INSERT INTO mod_gallery__items(album_id,image_url,caption,locale,position,public) VALUES(?,?,?,?,?,?)',[$album,$url,$caption,$locale,$position,$public]);
            $id=(int)$db->lastInsertId();
        } elseif (cms_query($db,'UPDATE mod_gallery__items SET image_url=?,caption=?,locale=?,position=?,public=?,revision=revision+1 WHERE album_id=? AND id=? AND revision=?',[$url,$caption,$locale,$position,$public,$album,$id,$revision])->rowCount()!==1)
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
    foreach($rows as &$row) {
        try {$row['url']=cms_file_reference($row['image_url'],'image',false);$row['thumbnail']=sps_image_variant_url($row['url'],'card');}
        catch (InvalidArgumentException $e) {$row['url']='';}
    }
    unset($row);return ['items'=>$rows,'number'=>$number,'pages'=>$pages];
}

function cms_gallery_search(PDO $db,array $block,string $kind): iterable {
    if (!in_array($kind,['all','gallery'],true)) return;
    $album=(int)$block['config']['album'];
    $label=cms_gallery_album($db,$album)['title'];
    $sql="SELECT id,caption,image_url FROM mod_gallery__items WHERE album_id=? AND public=1 ORDER BY position,id";
    foreach(cms_query($db,$sql,[$album]) as $r) {
        if (trim($r['caption'])==='') continue;
        try {$url=cms_file_reference($r['image_url'],'image',false);}catch(InvalidArgumentException $e){continue;}
        yield ['kind'=>'gallery','params'=>['pi'=>(string)$r['id']],'title'=>$r['caption'],'summary'=>$label];
    }
}
