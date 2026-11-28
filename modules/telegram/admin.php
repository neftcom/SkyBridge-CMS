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
            if ($public!=='' && !sps_contact_public_url($service,$public)) throw new InvalidArgumentException('Укажите публичную HTTPS-ссылку канала.');
            sps_bot_lock(static function(array $state) use($service,$max,$channel,$public) {
                $token=sps_bot_token($service,$state);
                if ($token==='') throw new RuntimeException('Сначала сохраните токен бота.');
                $id=$max?sps_max_connected($channel,static fn($method,$path,$body=null)=>sps_max_api($method,$path,$body,$token))
                    :sps_tg_connected($channel,static fn($method,$params)=>sps_tg_api($method,$params,$token));
                sps_tg_write(sps_tg_dir($service).'/settings.dat',['channel'=>$id,'auto'=>isset($_POST['auto']),'public_url'=>$public]);
            });
            echo '<p>Канал подключен. Право публикации подтверждено.</p>';
        } elseif ($act==='addcfg' && isset($_POST['disconnect'])) {
            sps_bot_lock(static function() use($service) {sps_tg_write(sps_tg_dir($service).'/settings.dat',['channel'=>'','auto'=>false]);});
            echo '<p>Канал отключен.</p>';
        } elseif ($act==='index' && isset($_POST['resolve'],$_POST['news_id']) && in_array($_POST['resolve'],['posted','missing'],true)) {
            sps_tg_resolve((string)$_POST['news_id'],$_POST['resolve']==='posted',$service,$_POST['receipt'] ?? null);
            echo '<p>Результат сверки сохранен.</p>';
        } elseif ($act==='index' && isset($_POST['publish'])) echo '<p>'.tg_h(sps_tg_publish((string)$_POST['publish'],$max?'sps_max_news_send':'sps_tg_api',$service)).'</p>';
    }
} catch (Throwable $e) {
    echo '<p role="alert">'.tg_h($e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():'Не удалось выполнить операцию.').'</p>';
}
$cfg=sps_tg_settings($service);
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
echo '<h3>Канал публикаций</h3><p>Для доставки обращений достаточно токена и настроенного получателя. Для публикации новостей добавьте бота в администраторы своего канала.</p>';
echo '<form class="settings-fields" method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><div class="settings-grid"><label>Канал <input name="channel" value="'.tg_h($cfg['channel']).'" placeholder="'.($max?'ID канала':'@channel').'"></label>
    <label>Публичный адрес канала для подвала <input type="url" name="public_url" value="'.tg_h($cfg['public_url'] ?? '').'" placeholder="https://'.($max?'max.ru':'t.me').'/…"></label></div>
    <label class="settings-checkbox"><span><input type="checkbox" name="auto" '.($cfg['auto']?'checked':'').'> Публиковать новые новости автоматически</span></label>
    <div class="page-editor-toolbar"><button name="connect">Проверить и сохранить канал</button> <button name="disconnect" formnovalidate>Отключить канал</button></div></form>';
echo '<p><a href="'.tg_h(sps_admin_module_url($service)).'">К публикации новостей</a></p></div>';
return;
}
echo '<h2>Новости в '.$label.'</h2>';
echo '<p><a href="'.tg_h(sps_admin_module_url($service,'cfg')).'">Настройки подключения</a></p>';
if (!$cfg['channel']) echo '<p>Канал не подключен.</p>';
if ($cfg['channel'] && ($page=sps_feed_section('newstape'))) {
    echo '<form method="post">'.$csrf.'<label>Новость <select name="publish">';
    foreach (array_reverse(iterator_to_array(sps_records($page),false)) as $r)
        echo '<option value="'.tg_h($r['id']).'">'.tg_h($r['title']).'</option>';
    echo '</select></label> <button>Опубликовать</button></form>';
}
foreach (cms_store_glob(sps_tg_dir($service).'/post-*.dat') ?: [] as $file) {
    $r=json_decode(cms_record_contents($file),true);
    if (($r['status'] ?? '')!=='pending' || $r['channel']!==$cfg['channel']) continue;
    echo '<form method="post">'.$csrf.'<input type="hidden" name="news_id" value="'.tg_h($r['news']).'"><input type="hidden" name="receipt" value="'.tg_h(basename($file,'.dat')).'">
        <p>Проверьте в канале новость '.tg_h($r['news']).' перед повтором.</p>
        <button name="resolve" value="posted">Публикация найдена</button>
        <button name="resolve" value="missing">В канале отсутствует, разрешить повтор</button></form>';
}
echo '</div>';
