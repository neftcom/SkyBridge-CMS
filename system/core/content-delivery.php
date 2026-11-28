<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/content-layout.php';

function cms_delivery_source_id($value): string {
    if (!is_string($value)||($value!=='pages'&&!preg_match('/^block-[1-9][0-9]*$/D',$value)))
        throw new InvalidArgumentException('Invalid distribution source.');
    if ($value!=='pages'&&filter_var(substr($value,6),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)
        throw new InvalidArgumentException('Invalid distribution source.');
    return $value;
}
function cms_delivery_origin(): string {
    $value=sps_site_origin_configured();
    if ($value===''||!str_starts_with($origin=cms_origin_normalize($value),'https://'))
        throw new DomainException('Configure the public HTTPS address before distribution.');
    return $origin;
}
function cms_delivery_source(PDO $db,string $source): ?array {
    cms_delivery_source_id($source);
    if ($source==='pages') return ['source'=>$source,'config'=>[],'scope'=>hash('sha256','canonical-pages'),'block'=>null,'slug'=>null,'host_origin'=>null,'uid'=>null,'summary'=>true];
    $row=cms_query($db,"SELECT b.id,b.scope_key,b.config_json,p.uid,p.slug,s.host_origin
        FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        WHERE b.id=? AND b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1
        AND p.module='no/module' AND ".cms_site_section_active_sql('p'),[(int)substr($source,6)])->fetch();
    if (!$row) return null;
    try {
        $config=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($config)||($config['view']??'')==='component'||cms_content_selection_scope($config)!==$row['scope_key']) return null;
        if ($config['type']!==''&&!cms_content_access_can_read($db,$config['type'],null)) return null;
        if ($row['host_origin']!==null&&
            cms_query($db,'SELECT 1 FROM core_site_hosts WHERE origin=? AND home_uid=?',[$row['host_origin'],$row['uid']])->fetchColumn()===false) return null;
        return ['source'=>$source,'config'=>$config,'block'=>(int)$row['id'],'slug'=>$row['slug'],'uid'=>$row['uid'],
            'host_origin'=>$row['host_origin'],'scope'=>hash('sha256',json_encode([$row['scope_key'],$row['uid'],$row['host_origin']],JSON_THROW_ON_ERROR)),
            'summary'=>cms_content_layout_flag(cms_content_layout_config($config),'show_summary',true)];
    } catch (InvalidArgumentException|JsonException $e) {return null;}
}
function cms_delivery_sources(PDO $db): array {
    $out=['pages'=>cms_t('pages')];
    foreach($db->query("SELECT b.id,p.slug FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1 ORDER BY p.position,b.position,b.id") as $row) {
        $id='block-'.$row['id'];
        if ($s=cms_delivery_source($db,$id)) $out[$id]=($s['host_origin']??'/'.$row['slug']).' · #'.$row['id'].' '.($s['config']['title']??'');
    }
    return $out;
}
function cms_delivery_from(PDO $db,array $source,string $locale,?string $id=null): array {
    [$from,$args]=cms_content_from($db,$source['config'],true,$id,cms_language($locale),null);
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
    $path=$source['host_origin']!==null||$slug===$home?'/':'/'.rawurlencode($slug);
    $params=['lang'=>cms_language($locale)];
    if ($block!==null) $params['pi_'.$block]=$row['entry_id'];
    return $origin.$path.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986).($block===null?'':'#block-'.$block);
}
function cms_delivery_text(string $title,string $summary,string $url): string {
    // Limit only the external message projection; the content record is unchanged.
    if (!preg_match('//u',$title)||!preg_match('//u',$summary)||$url===''||!str_starts_with($url,'https://')||preg_match('/[\x00-\x20\x7f]/',$url))
        throw new InvalidArgumentException('Invalid distribution message.');
    $plain=static fn($s)=>trim(preg_replace('/[\s\x00-\x1f\x7f]+/u',' ',$s)??'');
    preg_match('/^.{0,240}/us',$plain($title),$t);
    preg_match('/^.{0,600}/us',$plain($summary),$s);
    return $t[0].($s[0]!==''?"\n\n".$s[0]:'')."\n\n".$url;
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
    $total=(int)cms_query($db,'SELECT count(*)'.$from,$args)->fetchColumn();
    $size=30;$pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $items=[];
    foreach(cms_query($db,'SELECT e.entry_id'.$from.' ORDER BY e.publish_at DESC,e.created_at DESC,e.entry_id LIMIT ? OFFSET ?',
        [...$args,$size,($number-1)*$size])->fetchAll(PDO::FETCH_COLUMN) as $id)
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
    return $item+['attempt'=>$attempt];
}
function cms_delivery_finish(PDO $db,string $service,string $channel,string $id,string $attempt,string $status,?string $message=null): void {
    if (!in_array($status,['sent','rejected'],true)) throw new InvalidArgumentException('Invalid receipt state.');
    if (cms_query($db,"UPDATE core_content_delivery_receipts SET status=?,message_id=?,updated_at=?
        WHERE service=? AND channel=? AND entry_id=? AND attempt=? AND status='pending'",
        [$status,$message,time(),$service,$channel,cms_content_id($id),$attempt])->rowCount()!==1) throw new DomainException('Delivery changed.');
}
function cms_delivery_pending(PDO $db,string $service): array {
    return cms_query($db,"SELECT entry_id,channel,attempt,source,updated_at FROM core_content_delivery_receipts WHERE service=? AND status='pending'
        ORDER BY updated_at,entry_id",[$service])->fetchAll();
}
