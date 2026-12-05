<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/query-page.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/content-layout.php';

require_once __DIR__.'/content-delivery-format.php';
require_once __DIR__.'/external-receipts.php';

function cms_delivery_origin(): string {
    $value=sps_site_origin_configured();
    if ($value===''||!str_starts_with($origin=cms_origin_normalize($value),'https://'))
        throw new DomainException('Configure the public HTTPS address before distribution.');
    return $origin;
}
function cms_delivery_source(PDO $db,string $source): ?array {
    cms_delivery_source_id($source);
    if ($source==='pages') return ['source'=>$source,'config'=>[],'scope'=>hash('sha256','canonical-pages'),'block'=>null,'slug'=>null,'host_origin'=>null,'uid'=>null,'summary'=>true];
    $row=cms_content_public_placement($db,(int)substr($source,6),false);
    if (!$row) return null;
    try {
        return ['source'=>$source,'config'=>$row['config'],'block'=>(int)$row['id'],'slug'=>$row['slug'],'uid'=>$row['uid'],
            'host_origin'=>$row['host_origin'],'route_path'=>$row['route_path'],
            'revision'=>$row['revision'],'scope_key'=>$row['scope_key'],
            'scope'=>hash('sha256',json_encode([$row['scope_key'],$row['uid'],$row['host_origin'],$row['route_path']],JSON_THROW_ON_ERROR)),
            'summary'=>cms_content_layout_flag(cms_content_layout_config($row['config']),'show_summary',true)];
    } catch (InvalidArgumentException $e) {return null;}
}
function cms_delivery_sources(PDO $db): array {
    $out=['pages'=>cms_t('j0404')];
    foreach($db->query("SELECT b.id,p.slug FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1 ORDER BY p.position,b.position,b.id") as $row) {
        $id='block-'.$row['id'];
        if ($s=cms_delivery_source($db,$id)) $out[$id]=($s['host_origin']??'').cms_content_placement_path($s).' · #'.$row['id'].' '.($s['config']['title']??'');
    }
    return $out;
}
function cms_delivery_from(PDO $db,array $source,string $locale,?string $id=null): array {
    $selection=$source['source']==='pages'?$source['config']:cms_content_placed_selection(['id'=>$source['block']]+$source);
    [$from,$args]=cms_content_from($db,$selection,true,$id,cms_language($locale),null);
    if ($source['source']==='pages') $from.=" AND EXISTS(SELECT 1 FROM core_content_pages cp JOIN core_pages p ON p.uid=cp.page_uid
        WHERE cp.entry_id=e.entry_id AND p.access=1 AND p.published=1 AND p.module='no/module')";
    return [$from,$args];
}
function cms_delivery_url(PDO $db,array $source,array $row,string $locale): string {
    $origin=cms_delivery_origin();
    if ($source['source']==='pages') {
        $slug=cms_query($db,'SELECT p.slug FROM core_content_pages cp JOIN core_pages p ON p.uid=cp.page_uid WHERE cp.entry_id=?',[$row['entry_id']])->fetchColumn();
        if (!is_string($slug)||$slug==='') throw new DomainException('Published address unavailable.');
        $block=null;
    } else {
        $slug=$source['slug'];$block=$source['block'];
        if ($source['host_origin']!==null) {
            $origin=cms_origin_normalize($source['host_origin']);
            if (!str_starts_with($origin,'https://')) throw new DomainException('Invalid distribution host.');
        }
    }
    $home=sps_storage_json_read(sps_data_path('config/config.dat'))['indexPage']??'index';
    $path=cms_content_placement_path(['slug'=>$slug,'route_path'=>$source['route_path']??null],$home);
    $params=['lang'=>cms_language($locale)];
    if ($block!==null) $params['pi_'.$block]=$row['entry_id'];
    return $origin.$path.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986).($block===null?'':'#block-'.$block);
}
function cms_delivery_item(PDO $db,array $source,string $id,string $locale): ?array {
    [$from,$args]=cms_delivery_from($db,$source,$locale,cms_content_id($id));
    $row=cms_query($db,'SELECT e.entry_id,e.revision,e.title,e.summary,e.locale'.cms_content_translation_columns(false).$from,$args)->fetch();
    if (!$row) return null;
    $row=cms_content_localize_row($row);
    $row['url']=cms_delivery_url($db,$source,$row,$locale);
    $row['message']=cms_delivery_text($row['title'],$source['summary']?$row['summary']:'',$row['url']);
    $row['proof']=hash('sha256',json_encode([$source['scope'],$row['entry_id'],$row['revision'],$locale,$row['message']],JSON_THROW_ON_ERROR));
    return $row;
}
function cms_delivery_page(PDO $db,array $source,string $locale,int $number): array {
    [$from,$args]=cms_delivery_from($db,$source,$locale);
    ['items'=>$ids,'total'=>$total,'pages'=>$pages,'number'=>$number]=cms_query_page($db,'SELECT count(*)'.$from,
        'SELECT e.entry_id'.$from.' ORDER BY e.publish_at DESC,e.created_at DESC,e.entry_id LIMIT ? OFFSET ?',$args,$number,30,fetchMode:PDO::FETCH_COLUMN);
    $items=[];
    foreach($ids as $id)
        if ($row=cms_delivery_item($db,$source,$id,$locale)) $items[]=$row;
    return compact('items','total','pages','number');
}
function cms_delivery_baseline(PDO $db): array {
    return ['after_seq'=>(int)$db->query("SELECT coalesce((SELECT seq FROM sqlite_sequence WHERE name='core_content_publications'),0)")->fetchColumn(),'after_time'=>time()];
}
function cms_delivery_next(PDO $db,array $source,string $locale,string $service,string $channel,array $baseline): ?string {
    [$from,$args]=cms_delivery_from($db,$source,$locale);
    $seq=cms_content_revision($baseline['after_seq']??null);$at=cms_content_revision($baseline['after_time']??null);
    $sql='SELECT e.entry_id'.$from." AND EXISTS(SELECT 1 FROM core_content_publications a WHERE a.entry_id=e.entry_id AND
        (a.seq>? OR e.publish_at>?)) AND NOT EXISTS(SELECT 1 FROM core_content_delivery_receipts d WHERE d.service=? AND d.channel=? AND d.entry_id=e.entry_id)
        ORDER BY e.publish_at,e.created_at,e.entry_id LIMIT 1";
    $id=cms_query($db,$sql,[...$args,$seq,$at,$service,$channel])->fetchColumn();
    return is_string($id)?$id:null;
}
function cms_delivery_receipt(PDO $db,string $service,string $channel,string $id): ?array {
    return cms_query($db,'SELECT * FROM core_content_delivery_receipts WHERE service=? AND channel=? AND entry_id=?',[$service,$channel,cms_content_id($id)])->fetch()?:null;
}
// Caller holds the bot configuration lock from validation through API response.
// Reserve BEFORE transport. Uncertain transport never becomes automatic retry.
function cms_delivery_claim(PDO $db,string $service,string $channel,array $source,string $id,string $locale,?string $proof,bool $automatic): ?array {
    if (!$db->inTransaction()) throw new LogicException('Delivery transaction required.');
    if (!cms_module_id_valid($service)) throw new InvalidArgumentException('Invalid delivery provider ID.');
    $provider=cms_module_discovery()['packages'][$service]??null;
    if (($provider['delivery_provider']??null)!==1||!class_exists('Module')||!Module::enabled($service))
        throw new DomainException('Delivery provider unavailable.');
    $attempt=bin2hex(random_bytes(16));
    // The initial write acquires the SQLite writer lock before taking a snapshot.
    // The guarded placeholder is never committed without an authorized payload.
    $insert=cms_query($db,"INSERT INTO core_content_delivery_receipts(service,channel,entry_id,source,locale,entry_revision,proof,status,attempt,updated_at)
        VALUES(?,?,?,?,?,1,?,'pending',?,?) ON CONFLICT(service,channel,entry_id) DO NOTHING",
        [$service,$channel,cms_content_id($id),$source['source'],cms_language($locale),str_repeat('0',64),$attempt,time()])->rowCount()===1;
    if (!$insert) {
        $old=cms_delivery_receipt($db,$service,$channel,$id);
        if ($old['status']==='sent'||$automatic) return null;
        if ($old['status']==='pending') throw new DomainException('Delivery not confirmed. Reconcile it before retry.');
    }
    $current=cms_delivery_source($db,$source['source']);
    $item=$current&&$current['scope']===$source['scope']?cms_delivery_item($db,$current,$id,$locale):null;
    if (!$item||($proof!==null&&!hash_equals($item['proof'],$proof))) throw new DomainException('Publication or destination changed. Refresh the list.');
    $changed=cms_query($db,"UPDATE core_content_delivery_receipts SET source=?,locale=?,entry_revision=?,proof=?,status='pending',attempt=?,message_id=NULL,updated_at=?
        WHERE service=? AND channel=? AND entry_id=? AND (attempt=? OR status='rejected')",
        [$current['source'],$locale,(int)$item['revision'],$item['proof'],$attempt,time(),$service,$channel,$id,$attempt])->rowCount();
    if ($changed!==1) throw new DomainException('Delivery changed.');
    cms_external_receipt_inside($db,'content.delivery',$id,$attempt,null,'started',time());
    return $item+['attempt'=>$attempt];
}
function cms_delivery_finish(PDO $db,string $service,string $channel,string $id,string $attempt,string $status,?string $message=null): void {
    if (!in_array($status,['sent','rejected'],true)) throw new InvalidArgumentException('Invalid receipt state.');
    $write=static function(PDO $db) use($service,$channel,$id,$attempt,$status,$message): void {
        $now=time();
        if (cms_query($db,"UPDATE core_content_delivery_receipts SET status=?,message_id=?,updated_at=?
            WHERE service=? AND channel=? AND entry_id=? AND attempt=? AND status='pending'",
            [$status,$message,$now,$service,$channel,cms_content_id($id),$attempt])->rowCount()!==1) throw new DomainException('Delivery changed.');
        cms_external_receipt_inside($db,'content.delivery',$id,$attempt,null,$status==='sent'?'completed':'failed',$now);
    };
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function cms_delivery_pending(PDO $db,string $service): array {
    return cms_query($db,"SELECT entry_id,channel,attempt,source,updated_at FROM core_content_delivery_receipts WHERE service=? AND status='pending'
        ORDER BY updated_at,entry_id",[$service])->fetchAll();
}

// Never-claimed publication reservations are safe to release as rejected.
// Claimed/uncertain deliveries remain pending for explicit reconciliation.
function cms_delivery_recover_unclaimed_inside(PDO $db,int $now,int $cutoff): int {
    if (!$db->inTransaction()) throw new LogicException('Delivery recovery transaction required.');
    $rows=cms_query($db,"SELECT service,channel,entry_id,attempt FROM core_content_delivery_receipts WHERE status='pending' AND updated_at<=?",[$cutoff])->fetchAll();
    $count=0;
    foreach($rows as $row) {
        if (!cms_external_expire_unclaimed_inside($db,'content.delivery',$row['entry_id'],$row['attempt'],null,$now,$cutoff)) continue;
        if (cms_query($db,"UPDATE core_content_delivery_receipts SET status='rejected',updated_at=? WHERE service=? AND channel=? AND entry_id=? AND attempt=? AND status='pending'",
            [$now,$row['service'],$row['channel'],$row['entry_id'],$row['attempt']])->rowCount()!==1)
            throw new DomainException('Delivery changed during recovery.');
        ++$count;
    }
    return $count;
}
