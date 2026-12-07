<?php
require_once dirname(__DIR__,2).'/system/core/locale.php';
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';
require_once dirname(__DIR__,2).'/system/messaging/service.php';
require_once __DIR__.'/public.php';
require_once dirname(__DIR__,2).'/system/private-storage.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

function sps_contact_dir() {
    return sps_private_mkdir(sps_module_data('contact-inbox'));
}

function sps_contact_settings() {
    $file = sps_contact_dir().'/settings.dat';
    if (cms_record_exists($file) && !cms_record_is_file($file)) throw new RuntimeException(cms_mt('contact-inbox','settings_unavailable'));
    return sps_contact_public_settings();
}

function sps_contact_configure($post,$defaultEmail,$tg='sps_tg_api',$max='sps_max_api') {
    // The same lock protects verifying and binding recipients against token rotation.
    $expected=sps_contact_settings_revision_input($post['settings_revision']??null);
    if (!is_array($post['enabled']??[])||!is_array($post['to']??null)) throw new InvalidArgumentException(cms_mt('contact-inbox','settings_unavailable'));
    sps_bot_lock(static function() use($post,$tg,$max,$expected) {
    $settings=[];
    foreach (['mail','telegram','max'] as $key) {
        $enabled=isset($post['enabled'][$key]);
        $raw=$post['to'][$key]??'';
        if (!is_string($raw)) throw new InvalidArgumentException(cms_mt('contact-inbox','settings_unavailable'));
        $to=trim($raw);
        if ($enabled && $key==='mail' && !sps_contact_recipient_valid($key,$to))
            throw new InvalidArgumentException(cms_mt('contact-inbox','recipient_email'));
        if ($enabled&&$key!=='mail') {
            if (!sps_contact_recipient_valid($key,$to)) throw new InvalidArgumentException(cms_mt('contact-inbox',$key.'_id'));
            if (!cms_messaging_private_recipient($key,$to,$key==='telegram'?$tg:$max))
                throw new RuntimeException(cms_mt('contact-inbox',$key==='max'&&str_starts_with($to,'user:')?'max_token':$key.'_access'));
        }
        $settings[$key]=['enabled'=>$enabled,'to'=>$to];

    }
    // All channels may be disabled deliberately; no default or fallback is selected.
    sps_contact_merge_settings($settings,$expected);
    });
}

function sps_contact_validate_links($input): array {
    $links=[];
    foreach(['telegram','max'] as $key) {
        if (!is_array($input)||!is_string($input[$key]??null)) throw new InvalidArgumentException(cms_mt('contact-inbox','check_link'));
        $url=trim($input[$key]);
        if ($url!==''&&cms_messaging_public_url($key,$url)==='') throw new InvalidArgumentException(cms_mt('contact-inbox','check_link'));
        $links[$key]=$url;
    }
    return $links;
}

function sps_contact_save_public_links($input,int $expectedRevision): void {
    $settings=[];
    foreach(sps_contact_validate_links($input) as $key=>$url) $settings[$key]=['public_url'=>$url];
    sps_contact_merge_settings($settings,$expectedRevision);
}

function sps_contact_settings_address(): array {
    return cms_store_address(sps_contact_dir().'/settings.dat')??throw new LogicException('Missing contact settings namespace.');
}
function sps_contact_settings_snapshot(): array {
    $db=cms_db();
    return cms_transaction($db,static fn(PDO $db)=>[sps_contact_settings(),cms_store_record_revision($db,sps_contact_settings_address())]);
}
function sps_contact_merge_settings(array $changes,int $expectedRevision): void {
    $a=sps_contact_settings_address();
    cms_store_mutate_module(cms_db(),$a,static function(?string $raw,PDO $db) use($a,$changes,$expectedRevision): array {
        if (cms_store_record_revision($db,$a)!==$expectedRevision)
            throw new DomainException(cms_mt('contact-inbox','state_conflict'));
        $settings=array_replace_recursive(sps_contact_settings(),$changes);
        return [json_encode($settings,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),null];
    });
}

// All queue readers use the same owned namespace and exact record identity.
// Settings and other records are never counted as inquiries.
function sps_contact_queue_scope(PDO $db,bool $write=false): ?array {
    $a=sps_contact_settings_address();$tables=cms_store_tables($db,$a,$write);
    if($tables===null) return null;
    $key=cms_database_hex_key_sql($db,'record_key',32,'.dat');
    return ['from'=>" FROM ".$tables[0]." WHERE space=? AND $key",'args'=>[$a['space']],'directory'=>dirname(sps_data_path($a['relative'],$a['site']))];
}
function sps_contact_queue_page(PDO $db,int $number,int $size=25): array {
    require_once dirname(__DIR__,2).'/system/core/query-page.php';
    $read=static function(PDO $db) use($number,$size): array {
        $scope=sps_contact_queue_scope($db);
        if($scope===null) return ['items'=>[],'total'=>0,'pages'=>1,'number'=>1];
        $page=cms_query_page($db,'SELECT count(*)'.$scope['from'],
            'SELECT record_key,format,payload'.$scope['from'].' ORDER BY updated_at DESC,record_key LIMIT ? OFFSET ?',
            $scope['args'],$number,$size);
        $phases=cms_intake_phases($db,array_map(static fn($row)=>substr($row['record_key'],0,32),$page['items']));
        foreach($page['items'] as &$row) {
            $id=substr($row['record_key'],0,32);
            try {
                cms_store_assert_clean(cms_store_address($scope['directory'].'/'.$row['record_key']));
                if($row['format']!=='json') throw new RuntimeException('Invalid queue record format.');
                $record=sps_contact_decode($row['payload'],$revision);
                $row=['id'=>$id,'record'=>$record,'revision'=>$revision,'intake_phase'=>$phases[$id]??null];
            } catch(Throwable $e) {$row=['id'=>$id,'record'=>null,'revision'=>null];}
        }
        unset($row);return $page;
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
// Select only never-dispatched parts, with the current exact private target.
// No body or private recipient is returned to the scheduler. A damaged
// record cannot poison selection; the locked reader validates it again.
function sps_contact_ready_ids(PDO $db): array {
    $read=static function(PDO $db): array {
        $scope=sps_contact_queue_scope($db);if($scope===null) return [];
        $settings=sps_contact_settings();$conditions=[];$args=$scope['args'];
        foreach(['mail','telegram','max'] as $channel) {
            $to=sps_contact_recipient($settings,$channel);if($to===null) continue;
            $state=cms_database_json_text_sql($db,'payload',['targets',$channel,'state'],true);
            $target=cms_database_json_text_sql($db,'payload',['targets',$channel,'to'],true);
            $conditions[]="($state='ready' AND $target=?)";
            $args[]=$to;
        }
        if(!$conditions) return [];
        $ids=cms_query($db,'SELECT substr(record_key,1,32)'.$scope['from']." AND format='json' AND (".implode(' OR ',$conditions).') ORDER BY updated_at,record_key',$args)->fetchAll(PDO::FETCH_COLUMN);
        $phases=cms_intake_phases($db,$ids);
        return array_values(array_filter($ids,static fn($id)=>($phases[$id]??null)==='accepted'));
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}

// Persist queue and canonical form entry in one database transaction. The
// record key is derived from the entry ID; no network call holds this lock.
function cms_contact_enqueue_inside(PDO $db,string $id,array $record): void {
    if (!$db->inTransaction()||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new LogicException('Invalid delivery transaction.');
    $path=sps_contact_dir().'/'.$id.'.dat';
    $a=cms_store_address($path)??throw new LogicException('Missing delivery namespace.');
    cms_store_reserve_inside($db);
    if(cms_intake_phase($db,$id)!=='accepted') throw new DomainException('Core intake acceptance required.');
    $scope=sps_contact_queue_scope($db,true);
    $stats=cms_query($db,'SELECT count(*) AS total,coalesce(sum(octet_length(payload)),0) AS bytes'.$scope['from'],$scope['args'])->fetch();
    $bytes=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    sps_contact_decode($bytes);
    if ((int)$stats['total']>=1000||(int)$stats['bytes']+strlen($bytes)>64*1024*1024)
        throw new RuntimeException('Delivery queue full.');
    if (cms_store_record_revision($db,$a)!==0)
        throw new DomainException('Delivery already exists.');
    cms_store_write_inside($db,$a,$bytes);
}
function sps_contact_record($body,$reply,$settings,$defaultEmail) {
    $targets=[];
    foreach (['mail','telegram','max'] as $key) {
        if (($settings[$key]['enabled']??false)!==true) continue;
        $to=sps_contact_recipient($settings,$key);
        if ($to===null) throw new DomainException(cms_mt('contact-inbox','settings_unavailable'));
        $targets[$key]=['to'=>$to,'state'=>'ready','next'=>0];
    }
    if (!$targets) throw new DomainException(cms_mt('contact-inbox','choose_delivery'));
    return ['version'=>1,'body'=>$body,'reply'=>$reply,'targets'=>$targets];
}

function sps_contact_read($file,$defaultEmail,?string &$revision=null) {
    if (is_link($file) || ($raw=@cms_record_contents($file))===false)
        throw new RuntimeException(cms_mt('contact-inbox','inquiry_unavailable'));
    return sps_contact_decode($raw,$revision);
}
function sps_contact_decode(string $raw,?string &$revision=null): array {
    $record=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($record) || ($record['version'] ?? null)!==1
        || !is_string($record['body'] ?? null) || trim($record['body'])===''
        || !preg_match('//u',$record['body']) || !is_string($record['reply'] ?? null) || !preg_match('//u',$record['reply'])
        || !is_array($record['targets'] ?? null) || !$record['targets'])
        throw new RuntimeException(cms_mt('contact-inbox','inquiry_damaged'));
    $parts=preg_match_all('/.{1,1800}/us',$record['body']);
    if (!$parts) throw new RuntimeException(cms_mt('contact-inbox','body_damaged'));
    foreach ($record['targets'] as $key=>$target) {
        $total=$key==='mail'?1:$parts;
        if (!in_array($key,['mail','max','telegram'],true) || !is_array($target)
            || !sps_contact_recipient_valid($key,$target['to']??null) || !is_int($target['next'] ?? null)
            || $target['next']<0 || $target['next']>$total
            || !in_array($target['state'] ?? null,['ready','sending','failed','sent'],true)
            || ($target['state']==='sending'&&!isset($target['attempt']))
            || (array_key_exists('attempt',$target) && (!is_string($target['attempt']) || !preg_match('/^[a-f0-9]{32}$/D',$target['attempt'])))
            || ($target['state']==='sent')!==($target['next']===$total))
            throw new RuntimeException(cms_mt('contact-inbox','state_damaged'));
    }
    $revision=hash('sha256',$raw);
    return $record;
}

require_once __DIR__.'/queue-dispatch.php';
