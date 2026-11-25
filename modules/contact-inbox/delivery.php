<?php
require_once dirname(__DIR__).'/max/client.php';
require_once __DIR__.'/public.php';

function sps_contact_dir() {
    $dir = sps_data_root().'/modules/contact-inbox';
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Хранилище обращений недоступно.');
    return $dir;
}

function sps_contact_settings() {
    $file = sps_contact_dir().'/settings.dat';
    return is_file($file) ? json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR)
        : ['mail'=>['enabled'=>true,'to'=>''],'telegram'=>['enabled'=>false,'to'=>''],'max'=>['enabled'=>false,'to'=>'']];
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
    sps_tg_write(sps_contact_dir().'/settings.dat',$settings);
}

// Bound the durable queue under a dedicated lock. Existing delivery receipts remain intact.
function sps_contact_enqueue($dir,$id,$record) {
    $lock=fopen($dir.'/queue.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Очередь недоступна.');
    try {
        $files=glob($dir.'/[a-f0-9]*.dat') ?: [];$count=0;$bytes=0;
        foreach ($files as $file) if (preg_match('/^[a-f0-9]{32}\.dat$/D',basename($file))) {
            if (is_link($file)) throw new RuntimeException('Недопустимый файл очереди.');
            ++$count;$bytes+=filesize($file);
        }
        $size=strlen(json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        if ($count>=1000 || $bytes+$size>64*1024*1024) throw new RuntimeException('Очередь обращений заполнена.');
        sps_tg_write($dir.'/'.$id.'.dat',$record);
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

function sps_contact_read($file,$defaultEmail) {
    $raw=file_get_contents($file);
    if ($raw===false) throw new RuntimeException('Обращение недоступно.');
    if (str_starts_with($raw,'{')) return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    preg_match('/^Обратный email: (.+)$/m',$raw,$m);
    return sps_contact_record($raw,trim($m[1] ?? ''),['mail'=>['enabled'=>true,'to'=>'']],$defaultEmail);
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
function sps_contact_process($id,$defaultEmail,$action='retry',$channel='',$send='sps_contact_send') {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Некорректное обращение.');
    $dir=sps_contact_dir(); $file="$dir/$id.dat";
    $lock=fopen($dir.'/dispatch-'.substr($id,0,1).'.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Не удалось открыть обращение.');
    try {
        if (!is_file($file)) return true;
        if ($action==='handled') { if (!unlink($file)) throw new RuntimeException('Не удалось удалить обращение.'); return true; }
        $record=sps_contact_read($file,$defaultEmail);
        preg_match_all('/.{1,1800}/us',$record['body'],$chunks);
        if (!$chunks[0]) throw new RuntimeException('Не удалось прочитать текст обращения.');
        if (in_array($action,['found','missing'],true)) {
            $r=&$record['targets'][$channel];
            if (($r['state'] ?? '')!=='sending') throw new RuntimeException('Эта отправка уже обработана.');
            if ($action==='found') ++$r['next'];
            $total=$channel==='mail' ? 1 : count($chunks[0]);
            $r['state']=$r['next']>=$total ? 'sent' : 'ready';
            unset($r);
            sps_tg_write($file,$record);
        } elseif ($action!=='retry') throw new RuntimeException('Неизвестное действие.');
        foreach ($record['targets'] as $key=>&$target) {
            if (in_array($target['state'],['sending','sent'],true)) continue;
            if ($action!=='retry' && $key!==$channel) continue;
            $parts=$key==='mail' ? [$record['body']] : $chunks[0];
            while ($target['next']<count($parts)) {
                $target['state']='sending';
                sps_tg_write($file,$record);
                try { $ok=$send($key,$target['to'],$parts[$target['next']],$record['reply']); }
                catch (InvalidArgumentException $e) { $ok=false; }
                catch (Throwable $e) { break; } // Unknown delivery requires operator confirmation.
                if ($ok) ++$target['next'];
                $target['state']=$ok ? ($target['next']===count($parts) ? 'sent' : 'ready') : 'failed';
                sps_tg_write($file,$record);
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
