<?php
require_once __DIR__.'/feeds.php';
require_once __DIR__.'/ai.php';
function sps_digest_settings($post) {
    $sources=[];
    foreach(preg_split('/\R/u',$post['sources'] ?? '') as $line) if(trim($line)!=='') $sources[]=sps_digest_source_url(trim($line));
    $topics=[];
    foreach ($post['topics'] ?? [] as $topic) {
        if(!is_array($topic) || isset($topic['remove']))continue;
        $id=trim($topic['id'] ?? '');$name=trim($topic['name'] ?? '');$criteria=trim($topic['criteria'] ?? '');
        if($id.$name.$criteria==='')continue;
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$id) || !$name || !$criteria || isset($topics[$id])) throw new RuntimeException('Для каждой темы укажите уникальный адрес, название и критерии.');
        $topics[$id]=['name'=>$name,'criteria'=>$criteria];
    }
    sps_digest_change(static function(&$state) use($sources,$topics) {
        $state['sources']=array_values(array_unique($sources));$state['topics']=$topics;
        foreach($state['items'] as &$item)$item['published']=array_values(array_intersect($item['published'],array_keys($topics)));
    });
}
function sps_digest_refresh($source,$fetch='sps_digest_fetch') {
    $state=sps_digest_read();
    if(!is_string($source)||!in_array($source,$state['sources'],true))throw new RuntimeException('Источник отсутствует в настройках.');
    return sps_digest_import(sps_digest_parse($fetch($source),$source));
}
function sps_digest_score_next($transport=null) {
    $lock=fopen(sps_digest_prepare().'/score.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Оценка уже выполняется.');
    try {
        $s=sps_digest_read();$prompt=sps_ai_prompt('digest');$profile=sps_digest_profile($s['topics'],$prompt);
        foreach ($s['items'] as $id=>$item) {
            if($item['dismissed'] || $item['published'] || ($item['review']['profile'] ?? '')===$profile)continue;
            $review=sps_digest_ai($s['topics'],$item,$transport,$prompt);
            sps_digest_change(static function(&$now) use($id,$review,$profile) {
                if(sps_digest_profile($now['topics'],sps_ai_prompt('digest'))!==$profile)throw new RuntimeException('Темы или промт изменились. Повторите оценку.');
                if (!isset($now['items'][$id]) || $now['items'][$id]['dismissed'] || $now['items'][$id]['published']) return;
                if(isset($now['items'][$id]))$now['items'][$id]['review']=$review;
            });
            return $item['title'];
        }
        return null;
    } finally {flock($lock,LOCK_UN);fclose($lock);}
}
function sps_digest_moderate($id,$action,$topics=[],$note='') {
    sps_digest_change(static function(&$s) use($id,$action,$topics,$note) {
        if(!isset($s['items'][$id]))throw new RuntimeException('Материал не найден.');
        $item=&$s['items'][$id];
        if($action==='publish') {
            $chosen=array_values(array_intersect(array_keys($s['topics']),$topics));
            if(!$chosen) throw new RuntimeException('Выберите каталог для размещения.');
            $item['published']=$chosen;$item['note']=sps_digest_text($note,1800);$item['dismissed']=false;
        } else {
            $item['published']=[];$item['dismissed']=$action==='dismiss';
        }
        $item['edited']=time();
    });
}
