<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/document-vision.php';
require_once dirname(__DIR__).'/module-store.php';

// A portable, explicitly retained candidate, not an authenticated provider
// attestation or an import authorization. Use the existing private logical
// record store. Site ownership is deliberately distinct from user workspaces.
const CMS_DOCUMENT_VISION_ARCHIVE_LIMIT=CMS_DOCUMENT_JSON_LIMIT+16384;
function cms_document_vision_archive_name(string $digest): string {
    if (!preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new InvalidArgumentException('Invalid recognition digest.');
    return 'document-vision/'.$digest.'.json';
}
function cms_document_vision_archive_source($s): array {
    if (!is_array($s)) throw new InvalidArgumentException('Invalid archived source.');
    $keys=['address','name','mime','bytes','version','revision','sha256','page'];
    $pdf=($s['mime']??null)==='application/pdf';
    if ($pdf) $keys[]='raster';
    if (!cms_document_structure_keys($s,$keys)||!is_string($s['address'])||
        cms_document_vision_address(cms_media_url($s['address']))!==$s['address']||
        !is_string($s['name'])||strlen($s['name'])>4096||!cms_file_name_valid($s['name'])||
        !in_array($s['mime'],['image/png','image/jpeg','application/pdf'],true)||
        (cms_media_record_extensions()[pathinfo($s['address'],PATHINFO_EXTENSION)]??null)!==$s['mime']||
        !is_string($s['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$s['sha256'])) throw new InvalidArgumentException('Invalid archived source.');
    foreach(['bytes','version','revision','page'] as $k) if (!is_int($s[$k])||$s[$k]<1) throw new InvalidArgumentException('Invalid source revision.');
    cms_pdf_raster_page($s['page']);
    if (!$pdf&&($s['page']!==1||$s['bytes']>CMS_DOCUMENT_VISION_BYTES)) throw new InvalidArgumentException('Invalid image receipt.');
    $out=[];foreach($keys as $k) $out[$k]=$s[$k];
    if ($pdf) {
        $r=$s['raster'];
        if (!is_array($r)||!cms_document_structure_keys($r,['width','height','bytes','sha256'])||
            !is_string($r['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$r['sha256'])) throw new InvalidArgumentException('Invalid raster receipt.');
        foreach(['width','height','bytes'] as $k) if (!is_int($r[$k])||$r[$k]<1||$r[$k]>($k==='bytes'?CMS_PDF_RASTER_BYTES:CMS_PDF_RASTER_PIXELS))
            throw new InvalidArgumentException('Invalid raster receipt.');
        $out['raster']=['width'=>$r['width'],'height'=>$r['height'],'bytes'=>$r['bytes'],'sha256'=>$r['sha256']];
    }
    return $out;
}
function cms_document_vision_archive_result($result): array {
    if (!is_array($result)||!cms_document_structure_keys($result,['source','provider','model','document'])||
        !is_string($result['provider'])||!preg_match('/^[a-z][a-z0-9-]{0,63}$/D',$result['provider'])||
        !is_string($result['model'])||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,191}$~D',$result['model']))
        throw new InvalidArgumentException('Invalid recognition result.');
    $s=cms_document_vision_archive_source($result['source']);$d=cms_document_structure($result['document']);
    if ($d['method']!=='vision-page'||count($d['pages'])!==1||$d['pages'][0]['number']!==$s['page'])
        throw new InvalidArgumentException('Recognition page mismatch.');
    return ['source'=>$s,'provider'=>$result['provider'],'model'=>$result['model'],'document'=>$d];
}
function cms_document_vision_archive_encode(array $result,int $now): string {
    if ($now<1) throw new InvalidArgumentException('Invalid recognition time.');
    $raw=json_encode(['schema'=>'cms.document-vision-candidate.v1','retained_at'=>$now,'result'=>cms_document_vision_archive_result($result)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if (strlen($raw)>CMS_DOCUMENT_VISION_ARCHIVE_LIMIT) throw new InvalidArgumentException('Recognition archive budget exceeded.');
    return $raw;
}
function cms_document_vision_archive_decode(string $raw): array {
    if (strlen($raw)>CMS_DOCUMENT_VISION_ARCHIVE_LIMIT) throw new InvalidArgumentException('Recognition archive budget exceeded.');
    $v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($v)||!cms_document_structure_keys($v,['schema','retained_at','result'])||
        $v['schema']!=='cms.document-vision-candidate.v1'||!is_int($v['retained_at'])||$v['retained_at']<1||!is_array($v['result']))
        throw new InvalidArgumentException('Invalid recognition archive.');
    $result=cms_document_vision_archive_result($v['result']);
    if ($raw!==cms_document_vision_archive_encode($result,$v['retained_at'])) throw new InvalidArgumentException('Noncanonical recognition archive.');
    return ['retained_at'=>$v['retained_at'],'result'=>$result];
}
function cms_document_vision_archive_owner(PDO $db,int $actor): void {
    if (!$db->inTransaction()||$actor<1||!cms_access_owner($db,$actor)||!cms_access_current($db,$actor))
        throw new DomainException('Private recognition archive denied.');
}
function cms_document_vision_archive_address($digest): array {
    if (!is_string($digest)) throw new InvalidArgumentException('Invalid recognition digest.');
    $key=cms_document_vision_archive_name($digest);
    $site=defined('DR')?DR:dirname(__DIR__,3);
    $a=cms_store_address($site.'/data/private/'.$key);
    if (!$a||$a['space']!=='private'||$a['key']!==$key||$a['site']!==$site) throw new LogicException('Recognition namespace unavailable.');
    cms_store_assert_clean($a);
    return $a;
}
// Caller supplies only a freshly completed in-process recognition, never
// browser/model-supplied receipt metadata. Historical copies outlive source
// revisions and provider grants. This is the site owner's private archive.
function cms_document_vision_archive_save(PDO $db,int $actor,array $result,int $now): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_document_vision_archive_save_inside($db,$actor,$result,$now));
}
// Internal writer: archive insertion can share the external completion
// transaction. Never accept a client-supplied result or archive identity.
function cms_document_vision_archive_save_inside(PDO $db,int $actor,array $result,int $now): array {
    cms_document_vision_archive_owner($db,$actor);cms_store_reserve_inside($db);
    cms_document_vision_archive_owner($db,$actor);
    $raw=cms_document_vision_archive_encode($result,$now);$id=hash('sha256',$raw);
    $a=cms_document_vision_archive_address($id);
    $created=cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('private',?,'json',?,?)
        ON CONFLICT(space,record_key) DO NOTHING",[$a['key'],$raw,$now])->rowCount()===1;
    if (!$created) {
        $row=cms_document_vision_archive_row($db,$id);
        if ($row['payload']!==$raw||(int)$row['updated_at']!==$now) throw new DomainException('Recognition archive changed.');
    }
    return ['id'=>$id,'created'=>$created];
}
// Explicit retention choice: return a durable reference only after both
// the private record and terminal receipt commit. A failed commit leaves
// the attempt uncertain and must not trigger a new provider request.
function cms_document_vision_run_retained(PDO $db,int $actor,string $origin,$ticket,$token,$consent,
    callable $resolve,callable $ownerGuard,?callable $recognize=null,?callable $clock=null): array {
    $clock??=static fn()=>time();
    return cms_document_vision_run($db,$actor,$origin,$ticket,$token,$consent,$resolve,$ownerGuard,$recognize,$clock,
        static function(array $result)use($db,$actor,$clock): array {
            $saved=cms_document_vision_archive_save_inside($db,$actor,$result,$clock());
            return ['result'=>$result,'archive_id'=>$saved['id']];
        });
}
// No raw payloads are loaded for the paginated catalogue.
function cms_document_vision_archive_list(PDO $db,int $actor,int $offset=0): array {
    if ($offset<0||$offset>PHP_INT_MAX-25) throw new InvalidArgumentException('Invalid recognition archive offset.');
    return cms_transaction($db,static function(PDO $db)use($actor,$offset): array {
        cms_document_vision_archive_owner($db,$actor);
        $name=cms_database_json_text_sql($db,'payload',['result','source','name'],true);
        $model=cms_database_json_text_sql($db,'payload',['result','model'],true);
        $rows=cms_query($db,"SELECT record_key,updated_at,$name AS source_name,$model AS model FROM core_records WHERE space='private'
            AND record_key LIKE 'document-vision/%' AND format='json' AND revision=1
            ORDER BY updated_at DESC,record_key DESC LIMIT 26 OFFSET ?",[$offset])->fetchAll();
        $more=count($rows)>25;if ($more) array_pop($rows);
        $items=[];foreach($rows as $row) {
            if (!preg_match('~^document-vision/([a-f0-9]{64})\\.json$~D',$row['record_key'],$m)) throw new DomainException('Invalid recognition archive identity.');
            $name=$row['source_name'];$model=$row['model'];
            // These are display hints, not verified evidence until opening.
            if (!is_string($name)||strlen($name)>4096||!cms_file_name_valid($name)) $name='';
            if (!is_string($model)||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._:/-]{0,191}$~D',$model)) $model='';
            $items[]=['id'=>$m[1],'retained_at'=>(int)$row['updated_at'],'name'=>$name,'model'=>$model];
        }
        return compact('items','more');
    });
}
// Internal bounded, integrity-checked lookup. Caller owns the authorization.
function cms_document_vision_archive_row(PDO $db,$id): array {
    if (!$db->inTransaction()) throw new LogicException('Recognition archive snapshot required.');
    $a=cms_document_vision_archive_address($id);
    $row=cms_query($db,"SELECT format,revision,updated_at,payload FROM core_records WHERE space='private' AND record_key=? AND length(payload)<=?",[$a['key'],CMS_DOCUMENT_VISION_ARCHIVE_LIMIT])->fetch();
    if (!$row||$row['format']!=='json'||(int)$row['revision']!==1||!is_string($row['payload'])||
        strlen($row['payload'])>CMS_DOCUMENT_VISION_ARCHIVE_LIMIT||!hash_equals($id,hash('sha256',$row['payload'])))
        throw new DomainException('Recognition archive unavailable or changed.');
    return $row;
}
function cms_document_vision_archive_open_inside(PDO $db,int $actor,$id): array {
    cms_document_vision_archive_owner($db,$actor);$row=cms_document_vision_archive_row($db,$id);
    $v=cms_document_vision_archive_decode($row['payload']);
    if ($v['retained_at']!==(int)$row['updated_at']) throw new DomainException('Recognition archive time changed.');
    return $v;
}
function cms_document_vision_archive_open(PDO $db,int $actor,$id): array {
    return cms_transaction($db,static fn(PDO $db)=>cms_document_vision_archive_open_inside($db,$actor,$id));
}
// Explicit, confirmed owner action only. Full backups can still contain the
// historical record; no provider call or source-file deletion is involved.
function cms_document_vision_archive_delete(PDO $db,int $actor,$id): void {
    cms_transaction($db,static function(PDO $db)use($actor,$id): void {
        cms_store_reserve_inside($db);cms_document_vision_archive_owner($db,$actor);
        $row=cms_document_vision_archive_row($db,$id);$a=cms_document_vision_archive_address($id);
        if (cms_document_vision_archive_decode($row['payload'])['retained_at']!==(int)$row['updated_at']) throw new DomainException('Recognition archive time changed.');
        if (cms_query($db,"DELETE FROM core_records WHERE space='private' AND record_key=? AND format='json' AND revision=1 AND payload=?",[$a['key'],$row['payload']])->rowCount()!==1)
            throw new DomainException('Recognition archive changed.');
    });
}
