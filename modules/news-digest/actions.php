<?php
require_once __DIR__.'/feeds.php';
require_once __DIR__.'/ai.php';
require_once __DIR__.'/drafts.php';
require_once __DIR__.'/manual.php';
require_once __DIR__.'/source-scan.php';
// One grant per original channel and chat. Empty input revokes the respective grants.
function sps_digest_permissions($raw): array {
    if (!is_string($raw) || strlen($raw)>32000 || !preg_match('//u',$raw) || str_contains($raw,"\0")) throw new InvalidArgumentException('Проверьте разрешения источников.');
    $out=[];
    foreach (preg_split('/\R/u',$raw) as $line) {
        if (trim($line)==='') continue;
        $parts=array_map('trim',explode('|',$line,4));
        if (count($parts)!==4) throw new InvalidArgumentException('Формат: ID канала | ID группы или channel | ГГГГ-ММ-ДД | основание.');
        [$channel,$context,$until,$basis]=$parts;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$until,new DateTimeZone('UTC'));
        if (!preg_match('/^-100[0-9]{4,16}$/D',$channel) ||
            ($context!=='channel' && !preg_match('/^-[1-9][0-9]{0,18}$/D',$context)) ||
            !$date || $date->format('Y-m-d')!==$until ||
            $basis==='' || strlen($basis)>1500 || preg_match('/[\x00-\x1f\x7f]/',$basis) || count($out)>=100)
            throw new InvalidArgumentException('Некорректное разрешение Telegram.');
        $key=$channel.'|'.$context;
        if (isset($out[$key])) throw new InvalidArgumentException('Повтор разрешения для канала и чата.');
        $out[$key]=['channel'=>$channel,'context'=>$context,'until'=>$until,'basis'=>$basis,
            'revision'=>hash('sha256',json_encode([$channel,$context,$until,$basis],JSON_THROW_ON_ERROR))];
    }
    return $out;
}
function sps_digest_settings($post) {
    $sort=array_key_exists('sort_order',$post)?sps_digest_sort_input($post['sort_order']):null;
    $saveSources=array_key_exists('sources',$post);$saveTopics=array_key_exists('topics',$post);$append=($post['append_sources'] ?? false)===true;
    $raw=$post['sources'] ?? '';
    if (!is_string($raw) || strlen($raw)>32000 || !preg_match('//u',$raw) || str_contains($raw,"\0")) throw new InvalidArgumentException('Проверьте список источников.');
    $sources=[];$types=[];$channels=[];$groups=[];$editors=[];
    foreach(preg_split('/\R/u',$raw) as $line) {
        $line=trim($line);if ($line==='') continue;
        if (preg_match('/^telegram\s+(@[a-z][a-z0-9_]{3,}|-100[0-9]{4,16})$/iD',$line,$m)) {
            $channels[]=strtolower($m[1]);continue;
        }
        if (preg_match('/^telegram-group\s+(-[1-9][0-9]{0,18})$/D',$line,$m)) {$groups[]=$m[1];continue;}
        if (preg_match('/^telegram-editor\s+([1-9][0-9]{0,18})$/D',$line,$m)) {$editors[]=$m[1];continue;}
        $type='auto';$url=$line;
        if (preg_match('/^(rss|json|auto|page|event)\s+(.+)$/iD',$line,$m)) {$type=strtolower($m[1]);$url=trim($m[2]);}
        $url=sps_digest_source_url($url);
        $type=$type==='auto'?(sps_digest_added_sources()[$url] ?? 'auto'):$type;
        if (isset($types[$url]) && $types[$url]!==$type)
            throw new InvalidArgumentException('Один источник указан с разными типами.');
        $sources[]=$url;$types[$url]=$type;
    }
    if (count($sources)+count($channels)+count($groups)+count($editors)>100) throw new RuntimeException('Слишком много источников.');
    $topics=[];
    $inputTopics=$post['topics'] ?? [];
    if (!is_array($inputTopics)) throw new InvalidArgumentException('Проверьте список тем.');
    foreach ($inputTopics as $topic) {
        if (!is_array($topic)) throw new InvalidArgumentException('Проверьте поля темы.');
        if (isset($topic['remove'])) continue;
        foreach (['id','name','criteria'] as $field) {
            $value=$topic[$field] ?? '';
            if (!is_string($value) || !preg_match('//u',$value) || str_contains($value,"\0"))
                throw new InvalidArgumentException('Проверьте поля темы.');
        }
        $id=trim($topic['id'] ?? '');$name=trim($topic['name'] ?? '');$criteria=trim($topic['criteria'] ?? '');
        if (strlen($id)>80 || strlen($name)>500 || strlen($criteria)>8000 || count($topics)>=100) throw new InvalidArgumentException('Превышен предел настроек тем.');
        if($id.$name.$criteria==='')continue;
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$id) || !$name || !$criteria || isset($topics[$id])) throw new RuntimeException('Для каждой темы укажите уникальный адрес, название и критерии.');
        $topics[$id]=['name'=>$name,'criteria'=>$criteria];
    }
    $permissions=array_key_exists('telegram_ai_permissions',$post)?sps_digest_permissions($post['telegram_ai_permissions']):null;
    $confirmed=($post['telegram_ai_confirmed'] ?? '')==='1';
    sps_digest_change(static function(&$state) use($sources,$topics,$types,$channels,$groups,$editors,$permissions,$confirmed,$sort,$saveSources,$saveTopics,$append) {
        if ($saveSources) {
            if ($append) {
                foreach ($types as $url=>$type) if (isset($state['source_types'][$url]) && $state['source_types'][$url]!==$type)
                    throw new InvalidArgumentException('Источник уже существует с другим типом.');
                $sources=array_merge($state['sources'],$sources);$types=array_replace($state['source_types'],$types);
                $channels=array_merge($state['telegram_channels'],$channels);$groups=array_merge($state['telegram_groups'],$groups);$editors=array_merge($state['telegram_editors'],$editors);
            }
            if (count(array_unique($sources))+count(array_unique($channels))+count(array_unique($groups))+count(array_unique($editors))>100)
                throw new RuntimeException('Слишком много источников.');
            $state['sources']=array_values(array_unique($sources));$state['source_types']=$types;
        $state['telegram_channels']=array_values(array_unique($channels));
        $state['telegram_groups']=array_values(array_unique($groups));$state['telegram_editors']=array_values(array_unique($editors));} if ($saveTopics) $state['topics']=$topics;
        if ($sort!==null) $state['sort_order']=$sort;
        if ($permissions!==null) {
            $previous=$state['telegram_ai_permissions'] ?? [];
            foreach ($permissions as $key=>&$permission) {
                $old=$previous[$key] ?? [];
                $fields=['channel','context','until','basis'];
                $same=true;
                foreach ($fields as $field) if (($old[$field] ?? null)!==$permission[$field]) {$same=false;break;}
                if ($same && is_string($old['revision'] ?? null)) $permission['revision']=$old['revision'];
                else {
                    if (!$confirmed) throw new InvalidArgumentException('Подтвердите наличие необходимых разрешений.');
                    $permission['revision']=bin2hex(random_bytes(32));
                }
            }
            unset($permission);
            $state['telegram_ai_permissions']=$permissions;
        }
        if ($saveTopics) foreach($state['items'] as &$item)$item['published']=array_values(array_intersect($item['published'],array_keys($topics)));
        unset($item);
        sps_digest_telegram_purge($state);
    });
}
function sps_digest_refresh($source,$fetch='sps_digest_fetch_document') {
    return sps_digest_scan_source($source,null,$fetch)['added'];
}
function sps_digest_score_next($transport=null,?string $target=null) {
    $lock=sps_storage_lock(sps_digest_prepare().'/score.lock',true,false,true);
    try {
        $s=sps_digest_read();$already=sps_digest_published_news();$prompt=sps_ai_prompt('digest');$profile=sps_digest_profile($s['topics'],$prompt,$s);
        $blocked=sps_digest_blocked($s,$already);
        if (!$s['topics']) return null;
        foreach ($s['items'] as $id=>$item) {
            if ($target!==null && $target!==$id) continue;
            if(isset($blocked[$id]) || sps_digest_filter_reason($item,$s)!=='' || sps_digest_manual($item) || !sps_digest_ai_allowed($item,$s) || isset($already[$id]) || $item['dismissed'] || $item['published'] || ($item['review']['profile'] ?? '')===$profile)continue;
            $evidence=sps_digest_evidence($item);$sourceRevision=sps_digest_source_revision($item);
            $review=sps_digest_ai($s['topics'],$item,$transport,$prompt,$s);
            sps_digest_change(static function(&$now) use($id,$review,$profile,$evidence,$sourceRevision) {
                if(sps_digest_profile($now['topics'],sps_ai_prompt('digest'),$now)!==$profile)throw new RuntimeException('Темы или промт изменились. Повторите оценку.');
                if (!isset($now['items'][$id]) || $now['items'][$id]['dismissed'] || $now['items'][$id]['published'] || isset(sps_digest_published_news()[$id]))
                    throw new RuntimeException('Состояние материала изменилось во время оценки. Результат не сохранен.');
                if (sps_digest_filter_reason($now['items'][$id],$now)!=='' || isset(sps_digest_blocked($now,sps_digest_published_news())[$id]) || !sps_digest_ai_allowed($now['items'][$id],$now) || sps_digest_evidence($now['items'][$id])!==$evidence
                    || sps_digest_source_revision($now['items'][$id])!==$sourceRevision) throw new RuntimeException('Источник изменился. Повторите оценку.');
                if(isset($now['items'][$id])) {$now['items'][$id]['review']=$review;unset($now['items'][$id]['draft']);}
            });
            return $item['title'];
        }
        return null;
    } finally {flock($lock,LOCK_UN);fclose($lock);}
}
function sps_digest_moderate($id,$action,$topics=[],$note='') {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id) || !in_array($action,['publish','dismiss','return'],true) || !is_array($topics) || !is_string($note)) throw new InvalidArgumentException('Недопустимое действие.');
    sps_digest_change(static function(&$s) use($id,$action,$topics,$note) {
        if(!isset($s['items'][$id]))throw new RuntimeException('Материал не найден.');
        $item=&$s['items'][$id];
        if($action==='publish') {
            if (!isset(sps_digest_published_news()[$id])) throw new RuntimeException('Сначала согласуйте и опубликуйте новость.');
            $chosen=array_values(array_intersect(array_keys($s['topics']),$topics));
            if(!$chosen) throw new RuntimeException('Выберите каталог для размещения.');
            $item['published']=$chosen;$item['note']=sps_digest_text($note,1800);$item['dismissed']=false;
        } else {
            $item['published']=[];$item['dismissed']=$action==='dismiss';
        }
        $item['edited']=time();
    });
}

function sps_digest_toggle_source($source,$enabled): void {
    if (!is_string($source) || !in_array($enabled,['0','1'],true)) throw new InvalidArgumentException('Некорректный источник.');
    sps_digest_change(static function(&$s) use($source,$enabled) {
        if (!in_array($source,array_merge($s['sources'],$s['telegram_channels'],$s['telegram_groups'],$s['telegram_editors']),true))
            throw new InvalidArgumentException('Источник отсутствует в настройках.');
        $s['disabled_sources']=array_values(array_diff($s['disabled_sources'],[$source]));
        if ($enabled==='0') $s['disabled_sources'][]=$source;
    });
}
function sps_digest_save_policy(array $post): void {
    $policy=sps_digest_policy_input($post);
    sps_digest_change(static function(&$s) use($policy) {$s['search_policy']=$policy;});
}
