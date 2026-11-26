<?php
require_once dirname(__DIR__).'/max/client.php';
require_once __DIR__.'/public.php';
require_once dirname(__DIR__,2).'/system/private-storage.php';
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

function sps_contact_dir() {
    return sps_private_mkdir(sps_module_data('contact-inbox'));
}

function sps_contact_settings() {
    $file = sps_contact_dir().'/settings.dat';
    if (file_exists($file) && !is_file($file)) throw new RuntimeException('Настройки доставки недоступны.');
    return sps_storage_json_read($file,['mail'=>['enabled'=>true,'to'=>''],'telegram'=>['enabled'=>false,'to'=>''],'max'=>['enabled'=>false,'to'=>'']]);
}

function sps_contact_configure($post,$defaultEmail,$tg='sps_tg_api',$max='sps_max_api') {
    $settings=[];
    foreach (['mail','telegram','max'] as $key) {
        $enabled=isset($post['enabled'][$key]);
        $to=trim($post['to'][$key] ?? '');
        if ($enabled && $key==='mail' && !filter_var($to ?: $defaultEmail,FILTER_VALIDATE_EMAIL))
            throw new InvalidArgumentException('Укажите адрес электронной почты получателя.');
        if ($enabled && $key==='telegram') {
            if (!preg_match('/^-?[1-9]\d{0,18}$/D',$to)) throw new InvalidArgumentException('Укажите числовой ID чата Telegram.');
            $chat=$tg('getChat',['chat_id'=>$to])['result'] ?? [];
            $type=$chat['type'] ?? '';
            $publicGroup=$type!=='private' && (!empty($chat['username']) || !empty($chat['active_usernames']));
            if (!in_array($type,['private','group','supergroup'],true) || $publicGroup)
                throw new RuntimeException('Выберите личный диалог или закрытую группу Telegram, доступную боту.');
        }
        if ($enabled && $key==='max') {
            if (preg_match('/^user:[1-9]\d{0,18}$/D',$to)) {
                if (empty($max('GET','/me')['ok'])) throw new RuntimeException('Проверьте токен бота MAX.');
            } else {
                if (!preg_match('/^-?[1-9]\d{0,18}$/D',$to)) throw new InvalidArgumentException('Укажите числовой ID чата MAX или user:ID для личного диалога.');
                $chat=$max('GET','/chats/'.$to)['result'] ?? [];
                if (!in_array($chat['type'] ?? '',['chat','dialog'],true) || ($chat['status'] ?? '')!=='active' || !empty($chat['is_public']))
                    throw new RuntimeException('Выберите доступный боту личный или закрытый чат MAX.');
            }
        }
        $settings[$key]=['enabled'=>$enabled,'to'=>$to];
        if ($key!=='mail') {
            $url=trim($post['public_url'][$key] ?? '');
            if ($url!=='' && !sps_contact_public_url($key,$url)) throw new InvalidArgumentException('Проверьте публичную ссылку для связи.');
            $settings[$key]['public_url']=$url;
        }
    }
    if (!array_filter(array_column($settings,'enabled'))) throw new RuntimeException('Выберите хотя бы один способ доставки.');
    sps_storage_json_write(sps_contact_dir().'/settings.dat',$settings);
}

// Bound the durable queue under a dedicated lock. Existing delivery receipts remain intact.
function sps_contact_enqueue($dir,$id,$record) {
    if ($dir!==sps_contact_dir() || !is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id))
        throw new InvalidArgumentException('Некорректное обращение.');
    $lock=sps_storage_lock($dir.'/queue.lock',true);
    try {
        $files=glob($dir.'/[a-f0-9]*.dat') ?: [];$count=0;$bytes=0;
        foreach ($files as $file) if (preg_match('/^[a-f0-9]{32}\.dat$/D',basename($file))) {
            if (is_link($file) || !is_file($file) || ($length=filesize($file))===false)
                throw new RuntimeException('Недопустимый файл очереди.');
            ++$count;$bytes+=$length;
        }
        $size=strlen(json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        if ($count>=1000 || $bytes+$size>64*1024*1024) throw new RuntimeException('Очередь обращений заполнена.');
        $path=$dir.'/'.$id.'.dat';
        if (file_exists($path) || is_link($path)) throw new RuntimeException('Обращение уже существует.');
        sps_storage_json_write($path,$record);
    } finally {fclose($lock);}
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
    if (is_link($file) || !is_file($file) || ($raw=@file_get_contents($file))===false)
        throw new RuntimeException('Обращение недоступно.');
    if (str_starts_with(ltrim($raw),'{')) $record=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    else {
        // Preserve the original plain-text request format, but never treat a
        // truncated JSON receipt or arbitrary damaged bytes as a fresh email.
        if (!preg_match('/^Обратный email: (.+)$/m',$raw,$m))
            throw new RuntimeException('Повреждено обращение.');
        $record=sps_contact_record($raw,trim($m[1] ?? ''),['mail'=>['enabled'=>true,'to'=>'']],$defaultEmail);
    }
    if (!is_array($record) || ($record['version'] ?? null)!==1
        || !is_string($record['body'] ?? null) || trim($record['body'])===''
        || !preg_match('//u',$record['body']) || !is_string($record['reply'] ?? null)
        || !is_array($record['targets'] ?? null) || !$record['targets'])
        throw new RuntimeException('Повреждено обращение.');
    $parts=preg_match_all('/.{1,1800}/us',$record['body']);
    if (!$parts) throw new RuntimeException('Поврежден текст обращения.');
    foreach ($record['targets'] as $key=>$target) {
        $total=$key==='mail'?1:$parts;
        if (!in_array($key,['mail','max','telegram'],true) || !is_array($target)
            || !is_string($target['to'] ?? null) || !is_int($target['next'] ?? null)
            || $target['next']<0 || $target['next']>$total
            || !in_array($target['state'] ?? null,['ready','sending','failed','sent'],true)
            || (array_key_exists('attempt',$target) && (!is_string($target['attempt']) || !preg_match('/^[a-f0-9]{32}$/D',$target['attempt'])))
            || ($target['state']==='sent')!==($target['next']===$total))
            throw new RuntimeException('Повреждено состояние доставки обращения.');
    }
    $revision=hash('sha256',$raw);
    return $record;
}

function sps_contact_send($key,$to,$text,$reply) {
    if ($key==='mail') {
        if (!filter_var($to,FILTER_VALIDATE_EMAIL)) return false;
        $headers=['Content-Type'=>'text/plain; charset=UTF-8','From'=>$to];
        if (filter_var($reply,FILTER_VALIDATE_EMAIL)) $headers['Reply-To']=$reply;
        return mail($to,'Сообщение с сайта',$text,$headers);
    }
    $r=$key==='max' ? sps_max_send($to,$text) : sps_tg_api('sendMessage',[
        'chat_id'=>$to,'text'=>$text,'link_preview_options'=>['is_disabled'=>true]]);
    if (empty($r['ok'])) return false;
    if (empty($r['result']['message_id'])) throw new RuntimeException('Нет подтверждения.');
    return true;
}

// Keep the destination and confirmed part number with the original request.
function sps_contact_process($id,$defaultEmail,$action='retry',$channel='',$send='sps_contact_send',$expectedRevision=null) {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Некорректное обращение.');
    $dir=sps_contact_dir(); $file="$dir/$id.dat";
    $lock=sps_storage_lock($dir.'/dispatch-'.substr($id,0,1).'.lock',true);
    try {
        if (!file_exists($file) && !is_link($file)) return true;
        $record=sps_contact_read($file,$defaultEmail,$revision);
        // A confirmation belongs to the exact state shown to the operator.
        // It must never confirm the next uncertain part in another window.
        if (($action!=='retry' || $expectedRevision!==null)
            && (!is_string($expectedRevision) || !hash_equals($revision,$expectedRevision)))
            throw new DomainException('Состояние обращения изменилось. Обновите список.');
        if ($action==='handled') { if (!unlink($file)) throw new RuntimeException('Не удалось удалить обращение.'); return true; }
        preg_match_all('/.{1,1800}/us',$record['body'],$chunks);
        if (!$chunks[0]) throw new RuntimeException('Не удалось прочитать текст обращения.');
        if (in_array($action,['found','missing'],true)) {
            if (!is_string($channel) || !isset($record['targets'][$channel]))
                throw new InvalidArgumentException('Неизвестный канал доставки.');
            $r=&$record['targets'][$channel];
            if (($r['state'] ?? '')!=='sending') throw new RuntimeException('Эта отправка уже обработана.');
            if ($action==='found') ++$r['next'];
            $total=$channel==='mail' ? 1 : count($chunks[0]);
            $r['state']=$r['next']>=$total ? 'sent' : 'ready';
            unset($r);
            sps_storage_json_write($file,$record);
        } elseif ($action!=='retry') throw new RuntimeException('Неизвестное действие.');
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
        if (!unlink($file)) throw new RuntimeException('Не удалось удалить доставленное обращение.');
        return true;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
