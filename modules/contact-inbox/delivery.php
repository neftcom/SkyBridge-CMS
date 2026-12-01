<?php
require_once dirname(__DIR__,2).'/system/core/locale.php';
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__).'/max/client.php';
require_once __DIR__.'/public.php';
require_once dirname(__DIR__,2).'/system/private-storage.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

function sps_contact_dir() {
    return sps_private_mkdir(sps_module_data('contact-inbox'));
}

function sps_contact_settings() {
    $file = sps_contact_dir().'/settings.dat';
    if (cms_record_exists($file) && !cms_record_is_file($file)) throw new RuntimeException(cms_mt('contact-inbox','settings_unavailable'));
    return sps_storage_json_read($file,['mail'=>['enabled'=>true,'to'=>''],'telegram'=>['enabled'=>false,'to'=>''],'max'=>['enabled'=>false,'to'=>'']]);
}

function sps_contact_configure($post,$defaultEmail,$tg='sps_tg_api',$max='sps_max_api') {
    $settings=[];
    foreach (['mail','telegram','max'] as $key) {
        $enabled=isset($post['enabled'][$key]);
        $to=trim($post['to'][$key] ?? '');
        if ($enabled && $key==='mail' && !filter_var($to ?: $defaultEmail,FILTER_VALIDATE_EMAIL))
            throw new InvalidArgumentException(cms_mt('contact-inbox','recipient_email'));
        if ($enabled && $key==='telegram') {
            if (!preg_match('/^-?[1-9]\d{0,18}$/D',$to)) throw new InvalidArgumentException(cms_mt('contact-inbox','telegram_id'));
            $chat=$tg('getChat',['chat_id'=>$to])['result'] ?? [];
            $type=$chat['type'] ?? '';
            $publicGroup=$type!=='private' && (!empty($chat['username']) || !empty($chat['active_usernames']));
            if (!in_array($type,['private','group','supergroup'],true) || $publicGroup)
                throw new RuntimeException(cms_mt('contact-inbox','telegram_access'));
        }
        if ($enabled && $key==='max') {
            if (preg_match('/^user:[1-9]\d{0,18}$/D',$to)) {
                if (empty($max('GET','/me')['ok'])) throw new RuntimeException(cms_mt('contact-inbox','max_token'));
            } else {
                if (!preg_match('/^-?[1-9]\d{0,18}$/D',$to)) throw new InvalidArgumentException(cms_mt('contact-inbox','max_id'));
                $chat=$max('GET','/chats/'.$to)['result'] ?? [];
                if (!in_array($chat['type'] ?? '',['chat','dialog'],true) || ($chat['status'] ?? '')!=='active' || !empty($chat['is_public']))
                    throw new RuntimeException(cms_mt('contact-inbox','max_access'));
            }
        }
        $settings[$key]=['enabled'=>$enabled,'to'=>$to];

    }
    if (!array_filter(array_column($settings,'enabled'))) throw new RuntimeException(cms_mt('contact-inbox','choose_delivery'));
    // Compatibility with a delivery form opened before the tabs were separated.
    if (array_key_exists('public_url',$post)) {
        foreach(sps_contact_validate_links($post['public_url']) as $key=>$url) $settings[$key]['public_url']=$url;
    }
    sps_contact_merge_settings($settings);
}

function sps_contact_validate_links($input): array {
    $links=[];
    foreach(['telegram','max'] as $key) {
        if (!is_array($input)||!is_string($input[$key]??null)) throw new InvalidArgumentException(cms_mt('contact-inbox','check_link'));
        $url=trim($input[$key]);
        if ($url!==''&&sps_contact_public_url($key,$url)==='') throw new InvalidArgumentException(cms_mt('contact-inbox','check_link'));
        $links[$key]=$url;
    }
    return $links;
}

function sps_contact_save_public_links($input): void {
    $settings=[];
    foreach(sps_contact_validate_links($input) as $key=>$url) $settings[$key]=['public_url'=>$url];
    sps_contact_merge_settings($settings);
}

function sps_contact_merge_settings(array $changes): void {
    cms_transaction(cms_db(),static function() use($changes) {
        $settings=array_replace_recursive(sps_contact_settings(),$changes);
        sps_storage_json_write(sps_contact_dir().'/settings.dat',$settings);
    });
}

// Persist queue and canonical form entry in one SQLite transaction. The
// record key is derived from the entry ID; no network call holds this lock.
function cms_contact_enqueue_inside(PDO $db,string $id,array $record): void {
    if (!$db->inTransaction()||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new LogicException('Invalid delivery transaction.');
    $path=sps_contact_dir().'/'.$id.'.dat';
    $a=cms_store_address($path)??throw new LogicException('Missing delivery namespace.');
    [$table]=cms_store_tables($db,$a,true);
    $stats=cms_query($db,"SELECT count(*) AS total,coalesce(sum(length(CAST(payload AS BLOB))),0) AS bytes
        FROM ".$table." WHERE space=? AND length(record_key)=36 AND substr(record_key,33)='.dat'
        AND substr(record_key,1,32) NOT GLOB '*[^0-9a-f]*'",[$a['space']])->fetch();
    $bytes=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if ((int)$stats['total']>=1000||(int)$stats['bytes']+strlen($bytes)>64*1024*1024)
        throw new RuntimeException('Delivery queue full.');
    if (cms_query($db,'SELECT 1 FROM '.$table.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchColumn()!==false)
        throw new DomainException('Delivery already exists.');
    cms_store_write_inside($db,$a,$bytes);
}
function sps_contact_enqueue($dir,$id,$record) {
    if ($dir!==sps_contact_dir()) throw new InvalidArgumentException('Invalid delivery namespace.');
    $db=cms_db();
    $write=static fn(PDO $db)=>cms_contact_enqueue_inside($db,$id,$record);
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function sps_contact_record($body,$reply,$settings,$defaultEmail) {
    $targets=[];
    foreach ($settings as $key=>$cfg) if ($cfg['enabled']) {
        $to=$key==='mail' && $cfg['to']==='' ? $defaultEmail : $cfg['to'];
        $targets[$key]=['to'=>$to,'state'=>'ready','next'=>0];
    }
    return ['version'=>1,'body'=>$body,'reply'=>$reply,'targets'=>$targets];
}

function sps_contact_read($file,$defaultEmail,?string &$revision=null) {
    if (is_link($file) || !cms_record_is_file($file) || ($raw=@cms_record_contents($file))===false)
        throw new RuntimeException(cms_mt('contact-inbox','inquiry_unavailable'));
    $record=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($record) || ($record['version'] ?? null)!==1
        || !is_string($record['body'] ?? null) || trim($record['body'])===''
        || !preg_match('//u',$record['body']) || !is_string($record['reply'] ?? null)
        || !is_array($record['targets'] ?? null) || !$record['targets'])
        throw new RuntimeException(cms_mt('contact-inbox','inquiry_damaged'));
    $parts=preg_match_all('/.{1,1800}/us',$record['body']);
    if (!$parts) throw new RuntimeException(cms_mt('contact-inbox','body_damaged'));
    foreach ($record['targets'] as $key=>$target) {
        $total=$key==='mail'?1:$parts;
        if (!in_array($key,['mail','max','telegram'],true) || !is_array($target)
            || !is_string($target['to'] ?? null) || !is_int($target['next'] ?? null)
            || $target['next']<0 || $target['next']>$total
            || !in_array($target['state'] ?? null,['ready','sending','failed','sent'],true)
            || (array_key_exists('attempt',$target) && (!is_string($target['attempt']) || !preg_match('/^[a-f0-9]{32}$/D',$target['attempt'])))
            || ($target['state']==='sent')!==($target['next']===$total))
            throw new RuntimeException(cms_mt('contact-inbox','state_damaged'));
    }
    $revision=hash('sha256',$raw);
    return $record;
}

function sps_contact_send($key,$to,$text,$reply) {
    if ($key==='mail') {
        if (!filter_var($to,FILTER_VALIDATE_EMAIL)) return false;
        $headers=['Content-Type'=>'text/plain; charset=UTF-8','From'=>$to];
        if (filter_var($reply,FILTER_VALIDATE_EMAIL)) $headers['Reply-To']=$reply;
        return mail($to,cms_mt('contact-inbox','mail_subject','',cms_language_settings()['default']),$text,$headers);
    }
    $r=$key==='max' ? sps_max_send($to,$text) : sps_tg_api('sendMessage',[
        'chat_id'=>$to,'text'=>$text,'link_preview_options'=>['is_disabled'=>true]]);
    if (empty($r['ok'])) return false;
    if (empty($r['result']['message_id'])) throw new RuntimeException(cms_mt('contact-inbox','no_confirmation'));
    return true;
}

// Keep the destination and confirmed part number with the original request.
function sps_contact_process($id,$defaultEmail,$action='retry',$channel='',$send='sps_contact_send',$expectedRevision=null) {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException(cms_mt('contact-inbox','inquiry_invalid'));
    $dir=sps_contact_dir(); $file="$dir/$id.dat";
    $lock=sps_storage_lock($dir.'/dispatch-'.substr($id,0,1).'.lock',true);
    try {
        if (!cms_record_exists($file) && !is_link($file)) return true;
        $record=sps_contact_read($file,$defaultEmail,$revision);
        // A confirmation belongs to the exact state shown to the operator.
        // It must never confirm the next uncertain part in another window.
        if (($action!=='retry' || $expectedRevision!==null)
            && (!is_string($expectedRevision) || !hash_equals($revision,$expectedRevision)))
            throw new DomainException(cms_mt('contact-inbox','state_conflict'));
        if ($action==='handled') { if (!cms_record_unlink($file)) throw new RuntimeException(cms_mt('contact-inbox','delete_failed')); return true; }
        preg_match_all('/.{1,1800}/us',$record['body'],$chunks);
        if (!$chunks[0]) throw new RuntimeException(cms_mt('contact-inbox','body_read_failed'));
        if (in_array($action,['found','missing'],true)) {
            if (!is_string($channel) || !isset($record['targets'][$channel]))
                throw new InvalidArgumentException(cms_mt('contact-inbox','unknown_channel'));
            $r=&$record['targets'][$channel];
            if (($r['state'] ?? '')!=='sending') throw new RuntimeException(cms_mt('contact-inbox','already_processed'));
            if ($action==='found') ++$r['next'];
            $total=$channel==='mail' ? 1 : count($chunks[0]);
            $r['state']=$r['next']>=$total ? 'sent' : 'ready';
            unset($r);
            sps_storage_json_write($file,$record);
        } elseif ($action!=='retry') throw new RuntimeException(cms_t('request_rejected'));
        foreach ($record['targets'] as $key=>&$target) {
            if (in_array($target['state'],['sending','sent'],true)) continue;
            if ($action!=='retry' && $key!==$channel) continue;
            $parts=$key==='mail' ? [$record['body']] : $chunks[0];
            while ($target['next']<count($parts)) {
                $target['state']='sending';
                // A second attempt can have the same part number and state as
                // the first one. Give every attempt a fresh revision identity.
                $target['attempt']=bin2hex(random_bytes(16));
                sps_storage_json_write($file,$record);
                try { $ok=$send($key,$target['to'],$parts[$target['next']],$record['reply']); }
                catch (InvalidArgumentException $e) { $ok=false; }
                catch (Throwable $e) { break; } // Unknown delivery requires operator confirmation.
                if ($ok) ++$target['next'];
                $target['state']=$ok ? ($target['next']===count($parts) ? 'sent' : 'ready') : 'failed';
                sps_storage_json_write($file,$record);
                if (!$ok) break;
            }
        }
        unset($target);
        foreach ($record['targets'] as $target) if ($target['state']!=='sent') return false;
        if (!$record['targets']) return false;
        if (!cms_record_unlink($file)) throw new RuntimeException(cms_mt('contact-inbox','delete_delivered_failed'));
        return true;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
