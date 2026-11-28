<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

$service=$MODULE ?? 'telegram';
if (!in_array($service,['telegram','max'],true)) {http_response_code(404);exit;}
$max=$service==='max';
require_once __DIR__.'/client.php';
if ($max) require_once dirname(__DIR__).'/max/client.php';
require_once dirname(__DIR__).'/contact-inbox/public.php';
$label=$max?'MAX':'Telegram';
function tg_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
$assistantView=!$max && in_array($act,['assistant','saveassistant'],true);
$settingsView=in_array($act,['cfg','addcfg'],true);
if ($assistantView) {
    require_once __DIR__.'/assistant-panel.php';$result=null;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        try {
            $action=$_POST['assistant_action'] ?? '';
            if (!is_string($action)) throw new InvalidArgumentException('Неизвестное действие.');
            $result=sps_assistant_connection($action,$_POST);
        } catch (Throwable $e) {echo '<p role="alert">'.tg_h($e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():'Не удалось выполнить операцию.').'</p>';}
    }
    try {sps_assistant_panel(sps_admin_csrf_input(),$result);} catch(Throwable $e) {echo '<p role="alert">Настройки помощника недоступны.</p>';}
    return;
}
echo '<div class="content">';
$networkReport=null;
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        if ($act==='addcfg' && isset($_POST['diagnose_network'])) {
            $networkReport=sps_bot_network_diagnose($service);
        } elseif ($act==='addcfg' && isset($_POST['save_token'])) {
            sps_bot_save_token($service,$_POST['bot_token'] ?? null,static function(string $token) use($service,$max) {
                $channel=sps_tg_settings($service)['channel'];
                if ($max) {
                    $api=static fn($method,$path,$body=null)=>sps_max_api($method,$path,$body,$token);
                    if (empty($api('GET','/me')['ok'])) throw new RuntimeException('MAX не подтвердил токен.');
                    if ($channel!=='') sps_max_connected($channel,$api);
                } else {
                    $api=static fn($method,$params)=>sps_tg_api($method,$params,$token);
                    $me=$api('getMe',[]);
                    if (empty($me['ok']) || ($me['result']['is_bot'] ?? false)!==true) {
                        $code=$me['error_code'] ?? null;
                        throw new RuntimeException(in_array($code,[401,404],true)?'Telegram отклонил токен (HTTP '.$code.'). Проверьте полный токен BotFather.'
                            :'Telegram не подтвердил токен'.(is_int($code)?' (код '.$code.')':'').'.');
                    }
                    if ($channel!=='') sps_tg_connected($channel,$api);
                }
            });
            echo '<p role="status">Токен проверен и сохранен.</p>';
        } elseif ($act==='addcfg' && isset($_POST['remove_token'])) {
            sps_bot_remove_token($service,static function() use($service) {
                if (sps_tg_settings($service)['channel']!=='') throw new RuntimeException('Сначала отключите канал публикаций.');
                if (!empty(sps_contact_public_settings()[$service]['enabled']))
                    throw new RuntimeException('Сначала отключите доставку обращений через этого бота в настройках обращений.');
            });
            echo '<p role="status">Токен удален.</p>';
        } elseif ($act==='addcfg' && isset($_POST['connect'])) {
            if (!is_string($_POST['channel'] ?? null) || !is_string($_POST['public_url'] ?? '')) throw new InvalidArgumentException('Проверьте поля канала.');
            $channel=trim($_POST['channel']);$public=trim($_POST['public_url'] ?? '');
            $source=cms_delivery_source_id($_POST['source']??null);$locale=cms_language($_POST['delivery_locale']??null);
            if ($public!=='' && !sps_contact_public_url($service,$public)) throw new InvalidArgumentException('Укажите публичную HTTPS-ссылку канала.');
            sps_bot_lock(static function(array $state) use($service,$max,$channel,$public,$source,$locale) {
                $token=sps_bot_token($service,$state);
                if ($token==='') throw new RuntimeException('Сначала сохраните токен бота.');
                $id=$max?sps_max_connected($channel,static fn($method,$path,$body=null)=>sps_max_api($method,$path,$body,$token))
                    :sps_tg_connected($channel,static fn($method,$params)=>sps_tg_api($method,$params,$token));
                sps_tg_configure($service,$id,$public,isset($_POST['auto']),$source,$locale);
            });
            echo '<p>Канал подключен. Право публикации подтверждено.</p>';
        } elseif ($act==='addcfg' && isset($_POST['disconnect'])) {
            sps_bot_lock(static function() use($service) {sps_tg_configure($service,'','',false,'pages',cms_language_settings()['default']);});
            echo '<p>Канал отключен.</p>';
        } elseif ($act==='index' && isset($_POST['resolve'],$_POST['entry_id'],$_POST['attempt'],$_POST['receipt_channel']) && in_array($_POST['resolve'],['posted','missing'],true)) {
            sps_tg_resolve(cms_content_id($_POST['entry_id']),$_POST['resolve']==='posted',$service,cms_plain_text($_POST['attempt'],32),cms_plain_text($_POST['receipt_channel'],256));
            echo '<p>Результат сверки сохранен.</p>';
        } elseif ($act==='index' && isset($_POST['publish'])) {
            $result=sps_tg_publish(cms_content_id($_POST['publish']),$max?'sps_max_content_send':'sps_tg_api',$service,
                cms_delivery_source_id($_POST['source']??null),cms_language($_POST['delivery_locale']??null),cms_plain_text($_POST['proof']??null,64),false,cms_plain_text($_POST['expected_channel']??null,256));
            echo '<p role="status">'.tg_h($result==='sent'?'Материал отправлен.':'Материал уже отправлен.').'</p>';
        }
    }
} catch (Throwable $e) {
    echo '<p role="alert">'.tg_h($e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():'Не удалось выполнить операцию.').'</p>';
}
$cfg=sps_tg_settings($service);
$db=cms_db();$sources=cms_delivery_sources($db);
$csrf='<input type="hidden" name="csrf" value="'.tg_h($_SESSION['csrf']).'">';
if ($settingsView) {
echo '<h2>Подключение '.$label.'</h2>';
$configured=false;
try {$configured=sps_bot_token($service)!=='';} catch (Throwable $e) {echo '<p role="alert">Не удалось прочитать настройки токена.</p>';}
echo '<p role="status">'.($configured?'Токен бота настроен.':'Токен бота не настроен.').'</p>';
echo '<form class="settings-fields" method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><div class="settings-grid"><label>Токен бота'.
    '<input type="password" name="bot_token" autocomplete="new-password" maxlength="512" placeholder="'.($configured?'Введите только для замены':'Вставьте токен бота').'"></label></div>'.
    '<div class="page-editor-toolbar"><button name="save_token" value="1">Проверить и сохранить токен</button></div></form>';
if ($configured) echo '<form method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'" onsubmit="return confirm(\'Удалить токен? Доставка обращений через этого бота прекратится.\')">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><button name="remove_token" value="1">Удалить токен</button></form>';
echo '<h3>Диагностика соединения</h3><p>Проверка выполняется с хостинга сайта без передачи токена. IPv4 и IPv6 проверяются отдельно.</p>';
echo '<form method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><button name="diagnose_network" value="1">Проверить доступ к API</button></form>';
if ($networkReport!==null) {
    echo '<p>API: '.tg_h(sps_bot_network_host($service)).'</p><table><thead><tr><th>Режим</th><th>Результат</th></tr></thead><tbody>';
    foreach ($networkReport as $row) echo '<tr><td>'.tg_h($row['family']).'</td><td>'.tg_h($row['message']).'</td></tr>';
    echo '</tbody></table><p>HTTP-ответ означает доступность HTTPS; действительность токена проверяется отдельно.</p>';
}
echo '<h3>Канал публикаций</h3><p>Для доставки обращений достаточно токена и настроенного получателя. Для публикации материалов добавьте бота в администраторы своего канала.</p>';
echo '<form class="settings-fields" method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><div class="settings-grid"><label>Канал <input name="channel" value="'.tg_h($cfg['channel']).'" placeholder="'.($max?'ID канала':'@channel').'"></label>
    <label>Публичный адрес канала для подвала <input type="url" name="public_url" value="'.tg_h($cfg['public_url'] ?? '').'" placeholder="https://'.($max?'max.ru':'t.me').'/…"></label></div>
    <label>Источник автоматической рассылки <select name="source">'; 
foreach($sources as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$cfg['source']?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label><label>Язык <select name="delivery_locale">';
foreach(cms_languages() as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$cfg['locale']?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label>
    <label class="settings-checkbox"><span><input type="checkbox" name="auto" '.($cfg['auto']?'checked':'').'> Отправлять новые опубликованные материалы автоматически</span></label>
    <p>Для автоматической отправки настройте периодический CLI-запуск system/cli/distribute-content.php. Ранее опубликованные материалы при включении не рассылаются.</p>
    <div class="page-editor-toolbar"><button name="connect">Проверить и сохранить канал</button> <button name="disconnect" formnovalidate>Отключить канал</button></div></form>';
echo '<p><a href="'.tg_h(sps_admin_module_url($service)).'">К публикации материалов</a></p></div>';
return;
}
echo '<h2>Материалы в '.$label.'</h2>';
echo '<p><a href="'.tg_h(sps_admin_module_url($service,'cfg')).'">Настройки подключения</a></p>';
if ($cfg['channel']==='') echo '<p>Канал не подключен.</p>';
else {
$sourceId=$_GET['source']??$_POST['source']??$cfg['source'];$locale=$_GET['delivery_locale']??$_POST['delivery_locale']??$cfg['locale'];
if (!is_string($sourceId)||!isset($sources[$sourceId])) $sourceId='pages';
if (!is_string($locale)||!isset(cms_languages()[$locale])) $locale=$cfg['locale'];
echo '<form method="get" class="core-inline"><input type="hidden" name="module" value="'.tg_h($service).'"><label>Источник <select name="source">';
foreach($sources as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$sourceId?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label><label>Язык <select name="delivery_locale">';
foreach(cms_languages() as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$locale?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label><button>Показать</button></form>';
try {
    $source=cms_delivery_source($db,$sourceId);
    $number=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $page=$source?cms_transaction($db,static fn(PDO $db)=>cms_delivery_page($db,$source,$locale,$number)):['items'=>[],'number'=>1,'pages'=>1];
    if (!$page['items']) echo '<p>Нет доступных опубликованных материалов.</p>';
    foreach($page['items'] as $item) {
        $receipt=cms_delivery_receipt($db,$service,$cfg['channel'],$item['entry_id']);$state=$receipt['status']??'';
        echo '<article><h3><a href="'.tg_h($item['url']).'" target="_blank" rel="noopener noreferrer">'.tg_h($item['title']).'</a></h3>';
        if ($state==='sent') echo '<p>Отправлено</p>';
        elseif ($state==='pending') echo '<p>Требуется сверка</p>';
        else echo '<form method="post">'.$csrf.'<input type="hidden" name="expected_channel" value="'.tg_h($cfg['channel']).'"><input type="hidden" name="source" value="'.tg_h($sourceId).'"><input type="hidden" name="delivery_locale" value="'.tg_h($locale).'"><input type="hidden" name="proof" value="'.tg_h($item['proof']).'"><button name="publish" value="'.tg_h($item['entry_id']).'">Отправить</button></form>';
        echo '</article>';
    }
    foreach([-1=>'Назад',1=>'Дальше'] as $delta=>$name) if (($n=$page['number']+$delta)>=1&&$n<=$page['pages'])
        echo '<a href="?'.tg_h(http_build_query(['module'=>$service,'source'=>$sourceId,'delivery_locale'=>$locale,'p'=>$n],'','&',PHP_QUERY_RFC3986)).'">'.tg_h($name).'</a> ';
} catch(Throwable $e) {echo '<p role="alert">Не удалось получить открытые материалы. Проверьте адрес сайта и источник.</p>';}
}
foreach(cms_delivery_pending($db,$service) as $row) {
    echo '<form method="post">'.$csrf.'<input type="hidden" name="entry_id" value="'.tg_h($row['entry_id']).'"><input type="hidden" name="attempt" value="'.tg_h($row['attempt']).'"><input type="hidden" name="receipt_channel" value="'.tg_h($row['channel']).'">
        <p>Сверьте отправку '.tg_h($row['entry_id']).' в канале '.tg_h($row['channel']).' перед повтором.</p>
        <button name="resolve" value="posted">Публикация найдена</button>
        <button name="resolve" value="missing">В канале отсутствует, разрешить ручной повтор</button></form>';
}
echo '</div>';
