<?php
// Read-only overview: do not contact providers, write configuration, or
// return credentials, private addresses, raw exceptions, or webhook secrets.
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/storage-atomic.php';
function sps_module_connection_ready(?array $row): bool {
    return $row&&$row['installed']&&$row['requested']===true&&!$row['missing']&&($row['state']??'ready')==='ready';
}
function sps_module_connection_state(array $report,string $id,callable $read): string {
    $row=$report['modules'][$id] ?? null;
    if (!$row || !$row['installed']) return 'Модуль недоступен';
    if ($row['requested']===false) return 'Модуль выключен';
    if (!sps_module_connection_ready($row)) return 'Требуется проверка модуля';
    try {return $read();}
    catch (Throwable $e) {
        error_log('SPS: module connection overview unavailable: '.$id.' '.get_class($e));
        return 'Не удалось прочитать настройки';
    }
}
function sps_module_connection_ai(array $state,array $active): string {
    if (($state['active'] ?? null)==='none') return 'Основная модель не выбрана';
    if (empty($active['configured'])) return 'Не настроено';
    if (empty($active['enabled'])) return 'Выключено';
    return !empty($active['verified'])?'Настроено, ранее проверено':'Настроено, требуется проверка';
}
function sps_module_connection_messenger(bool $token,array $settings): string {
    if (!$token) return 'Токен не настроен';
    if (!is_string($settings['channel'] ?? null) || $settings['channel']==='') return 'Токен настроен, канал не выбран';
    return 'Канал настроен · '.(!empty($settings['auto'])?'автопубликация включена':'ручная публикация');
}
function sps_module_connection_webhook(array $config): string {
    if (empty($config['token'])) return 'Токен не настроен';
    return empty($config['accept'])?'Прием выключен':'Прием разрешен локально';
}
function sps_module_connections(array $report): array {
    $rows=[];
    $add=static function(string $title,string $id,string $view,callable $read) use(&$rows,$report) {
        $row=$report['modules'][$id] ?? null;
        $canOpen=sps_module_connection_ready($row);
        $rows[]=['module'=>$id,'title'=>$title,'state'=>sps_module_connection_state($report,$id,$read),
            'url'=>!empty(Module::registry()[$id]['core'])?sps_admin_module_tab_url($id,$view):($canOpen?sps_admin_module_tab_url($id,$view):'modules.php?act=info&module='.rawurlencode($id))];
    };
    $add('ИИ — основная модель','site-editor','ai',static function() {
        require_once DR.'/system/ai/profiles.php';
        $saved=sps_ai_saved();$state=sps_ai_profile_state($saved);$active=sps_ai_active_connection($saved);
        return sps_module_connection_ai($state,$active);
    });
    foreach (['telegram'=>'Telegram — публикации','max'=>'MAX — публикации'] as $id=>$title) {
        $add($title,$id,'cfg',static function() use($id) {
            require_once DR.'/system/bot-credentials.php';
            require_once DR.'/system/messaging/publication.php';
            return sps_module_connection_messenger(sps_bot_token($id)!=='',cms_messaging_settings($id));
        });
    }
    $add('Telegram — ИИ-помощник','telegram','assistant',static function() {
        require_once DR.'/system/bot-credentials.php';
        $cfg=sps_bot_assistant_config();
        return sps_module_connection_webhook($cfg).(!empty($cfg['accept'])&&!empty($cfg['token'])?' · ИИ '.(!empty($cfg['ai'])?'включен':'выключен'):'');
    });
    $add('Telegram — сбор новостей','news-digest','bot',static function() {
        require_once DR.'/system/bot-credentials.php';
        return sps_module_connection_webhook(sps_bot_digest_config());
    });
    $add('Источники новостей','news-digest','sources',static function() {
        require_once DR.'/modules/news-digest/model.php';
        $state=sps_digest_header();
        return 'Включено источников: '.count(sps_digest_active_source_lines($state));
    });
    $add('Доставка обращений','contact-inbox','cfg',static function() {
        require_once DR.'/modules/contact-inbox/public.php';
        $channels=sps_contact_channels(sps_contact_public_settings());
        return $channels?'Включены: '.implode(', ',$channels):'Нет включенных каналов';
    });
    $add('IndexNow','sitemap','settings',static function() {
        require_once DR.'/modules/sitemap/indexnow.php';
        $db=cms_db();
        $key=cms_transaction($db,static fn(PDO $db)=>mod_sitemap__indexnow_key($db,cms_current_origin()));
        return $key!==null?'Ключ настроен':'Ключ не создан';
    });
    return $rows;
}
