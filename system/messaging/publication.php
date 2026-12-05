<?php
require_once __DIR__.'/service.php';
require_once dirname(__DIR__).'/core/content-delivery.php';
function cms_messaging_publication_enabled(string $service): bool {
    cms_messaging_provider($service);
    return class_exists('Module')&&Module::enabled($service);
}
function cms_messaging_directory(string $service) {
    if(!in_array($service,['telegram','max'],true)) throw new InvalidArgumentException('Неизвестный сервис.');
    $dir=sps_data_root().'/modules/'.$service;
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Нет доступа к хранилищу публикаций.');
    return $dir;
}
function cms_messaging_settings(string $service) {
    cms_messaging_provider($service);
    $file=sps_data_path('modules/'.$service.'/settings.dat');
    if (cms_record_exists($file)&&!cms_record_is_file($file)) throw new RuntimeException('Invalid publication settings.');
    if (!cms_record_is_file($file)) return ['channel'=>'','auto'=>false,'public_url'=>'','source'=>'pages','locale'=>cms_language_settings()['default'],'scope'=>'','after_seq'=>0,'after_time'=>0];
    $cfg=json_decode(cms_record_contents($file),true,32,JSON_THROW_ON_ERROR);
    if (!is_array($cfg)||!is_string($cfg['channel']??null)||!is_bool($cfg['auto']??null)||!is_string($cfg['scope']??null)||!is_string($cfg['public_url']??null)
        ||!is_int($cfg['after_seq']??null)||$cfg['after_seq']<0||!is_int($cfg['after_time']??null)||$cfg['after_time']<0)
        throw new RuntimeException('Invalid current distribution configuration.');
    cms_delivery_source_id($cfg['source']??null);cms_language($cfg['locale']??null);
    return $cfg;
}
// Manual and scheduled delivery share the current content identity and receipt.
function cms_messaging_publish(string $service,string $id,?string $sourceId=null,?string $locale=null,?string $proof=null,bool $automatic=false,?string $expectedChannel=null,?callable $send=null): string {
    cms_messaging_provider($service);
    if (!cms_messaging_publication_enabled($service)) return 'disabled';
    return sps_bot_lock(static function(array $state) use($id,$send,$service,$sourceId,$locale,$proof,$automatic,$expectedChannel) {
        if (!cms_messaging_publication_enabled($service)) return 'disabled';
        $cfg=cms_messaging_settings($service);$db=cms_db();
        if ($cfg['channel']===''||sps_bot_token($service,$state)==='') throw new DomainException('Подключите бота и канал.');
        if ($automatic&&!$cfg['auto']) return 'disabled';
        if (!$automatic&&$expectedChannel!==$cfg['channel']) throw new DomainException('Канал изменился. Обновите список.');
        $source=cms_delivery_source($db,$automatic?$cfg['source']:cms_delivery_source_id($sourceId));
        $locale=$automatic?$cfg['locale']:cms_language($locale);
        if (!$source||($automatic&&!hash_equals($cfg['scope'],$source['scope']))) throw new DomainException('Выбранный источник изменился или недоступен.');
        if (!$automatic&&(!is_string($proof)||!preg_match('/^[a-f0-9]{64}$/D',$proof))) throw new InvalidArgumentException('Refresh the publication list.');
        if ($automatic&&cms_delivery_next($db,$source,$locale,$service,$cfg['channel'],$cfg)!==$id) return 'changed';
        $item=cms_transaction($db,static fn(PDO $db)=>cms_delivery_claim($db,$service,$cfg['channel'],$source,$id,$locale,$proof,$automatic));
        if (!$item) return 'already';
        $outcome=cms_external_run_reserved($db,'content.delivery',$id,$item['attempt'],null,
            static fn()=>null,static fn()=>null,
            static fn()=>($send??'cms_messaging_send')($service,$cfg['channel'],$item['message'],true,sps_bot_token($service,$state)),
            static function($result) use($db,$service,$cfg,$id,$item): string {
                if (($result['ok']??null)===false) {
                    cms_delivery_finish($db,$service,$cfg['channel'],$id,$item['attempt'],'rejected');return 'rejected';
                }
                $mid=$result['message_id']??null;
                if (($result['ok']??null)!==true||(!is_int($mid)&&!is_string($mid))||(string)$mid==='') throw new RuntimeException('Отправка не подтверждена. Требуется сверка.');
                cms_delivery_finish($db,$service,$cfg['channel'],$id,$item['attempt'],'sent',(string)$mid);return 'sent';
            });
        if ($outcome==='rejected') throw new RuntimeException('Канал отклонил публикацию. Проверьте права бота.');
        return $outcome;
    });
}
function cms_messaging_auto_next(string $service): ?string {
    if (!cms_messaging_publication_enabled($service)) return null;
    $cfg=cms_messaging_settings($service);
    if (!$cfg['auto']||$cfg['channel']==='') return null;
    $db=cms_db();$source=cms_delivery_source($db,$cfg['source']);
    if (!$source||!hash_equals($cfg['scope'],$source['scope'])) throw new DomainException('Источник рассылки изменился; подтвердите настройки.');
    $id=cms_delivery_next($db,$source,$cfg['locale'],$service,$cfg['channel'],$cfg);
    return $id===null?null:cms_messaging_publish($service,$id,null,null,null,true);
}

function cms_messaging_resolve(string $id,bool $alreadyPosted,string $service,string $attempt,string $channel): void {
    if (!cms_messaging_publication_enabled($service)) throw new DomainException('Publication module unavailable.');
    if (!preg_match('/^[a-f0-9]{32}$/D',$attempt)) throw new InvalidArgumentException('Unknown delivery.');
    if (!in_array($service,['telegram','max'],true)||$channel==='') throw new InvalidArgumentException('Unknown channel.');
    sps_bot_lock(static function() use($id,$alreadyPosted,$service,$attempt,$channel) {
        if (!cms_messaging_publication_enabled($service)) throw new DomainException('Publication module unavailable.');
        cms_delivery_finish(cms_db(),$service,$channel,$id,$attempt,$alreadyPosted?'sent':'rejected');
    });
}
function cms_messaging_configure(string $service,string $channel,string $public,bool $auto,string $sourceId,string $locale): void {
    if (!cms_messaging_publication_enabled($service)) throw new DomainException('Publication module unavailable.');
    $db=cms_db();$old=cms_messaging_settings($service);$source=cms_delivery_source($db,cms_delivery_source_id($sourceId));
    if ($channel!==''&&!$source) throw new DomainException('Выберите открытое размещение или типизированные страницы.');
    cms_language($locale);
    $scope=$source['scope']??'';
    $baseline=$auto&&$old['auto']&&$old['channel']===$channel&&$old['source']===$sourceId&&$old['scope']===$scope&&$old['locale']===$locale
        ?['after_seq'=>$old['after_seq'],'after_time'=>$old['after_time']]:cms_delivery_baseline($db);
    sps_storage_json_write(cms_messaging_directory($service).'/settings.dat',['channel'=>$channel,'public_url'=>$public,'auto'=>$auto&&$channel!=='','source'=>$sourceId,'scope'=>$scope,'locale'=>$locale]+$baseline);
}
