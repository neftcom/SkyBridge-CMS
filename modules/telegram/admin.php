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
            if (!is_string($action)) throw new InvalidArgumentException(cms_t('request_rejected'));
            $result=sps_assistant_connection($action,$_POST);
        } catch (Throwable $e) {echo '<p role="alert">'.tg_h($e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():cms_t('block_error')).'</p>';}
    }
    try {sps_assistant_panel(sps_admin_csrf_input(),$result);} catch(Throwable $e) {echo '<p role="alert">'.tg_h(cms_mt('telegram','assistant_unavailable')).'</p>';}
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
                    if (empty($api('GET','/me')['ok'])) throw new RuntimeException(cms_mt('telegram','max_token_failed'));
                    if ($channel!=='') sps_max_connected($channel,$api);
                } else {
                    $api=static fn($method,$params)=>sps_tg_api($method,$params,$token);
                    $me=$api('getMe',[]);
                    if (empty($me['ok']) || ($me['result']['is_bot'] ?? false)!==true) {
                        $code=$me['error_code'] ?? null;
                        throw new RuntimeException(in_array($code,[401,404],true)?sprintf(cms_mt('telegram','tg_token_rejected'),(int)$code)
                            :(is_int($code)?sprintf(cms_mt('telegram','tg_token_code'),$code):cms_mt('telegram','tg_token_failed')));
                    }
                    if ($channel!=='') sps_tg_connected($channel,$api);
                }
            });
            echo '<p role="status">'.tg_h(cms_mt('telegram','token_saved')).'</p>';
        } elseif ($act==='addcfg' && isset($_POST['remove_token'])) {
            sps_bot_remove_token($service,static function() use($service) {
                if (sps_tg_settings($service)['channel']!=='') throw new RuntimeException(cms_mt('telegram','disconnect_first'));
                if (!empty(sps_contact_public_settings()[$service]['enabled']))
                    throw new RuntimeException(cms_mt('telegram','delivery_first'));
            });
            echo '<p role="status">'.tg_h(cms_mt('telegram','token_removed')).'</p>';
        } elseif ($act==='addcfg' && isset($_POST['connect'])) {
            if (!is_string($_POST['channel'] ?? null) || !is_string($_POST['public_url'] ?? '')) throw new InvalidArgumentException(cms_mt('telegram','channel_fields'));
            $channel=trim($_POST['channel']);$public=trim($_POST['public_url'] ?? '');
            $source=cms_delivery_source_id($_POST['source']??null);$locale=cms_language($_POST['delivery_locale']??null);
            if ($public!=='' && !sps_contact_public_url($service,$public)) throw new InvalidArgumentException(cms_mt('telegram','channel_https'));
            sps_bot_lock(static function(array $state) use($service,$max,$channel,$public,$source,$locale) {
                $token=sps_bot_token($service,$state);
                if ($token==='') throw new RuntimeException(cms_mt('telegram','save_token_first'));
                $id=$max?sps_max_connected($channel,static fn($method,$path,$body=null)=>sps_max_api($method,$path,$body,$token))
                    :sps_tg_connected($channel,static fn($method,$params)=>sps_tg_api($method,$params,$token));
                sps_tg_configure($service,$id,$public,isset($_POST['auto']),$source,$locale);
            });
            echo '<p>'.tg_h(cms_mt('telegram','channel_connected')).'</p>';
        } elseif ($act==='addcfg' && isset($_POST['disconnect'])) {
            sps_bot_lock(static function() use($service) {sps_tg_configure($service,'','',false,'pages',cms_language_settings()['default']);});
            echo '<p>'.tg_h(cms_mt('telegram','channel_disconnected')).'</p>';
        } elseif ($act==='index' && isset($_POST['resolve'],$_POST['entry_id'],$_POST['attempt'],$_POST['receipt_channel']) && in_array($_POST['resolve'],['posted','missing'],true)) {
            sps_tg_resolve(cms_content_id($_POST['entry_id']),$_POST['resolve']==='posted',$service,cms_plain_text($_POST['attempt'],32),cms_plain_text($_POST['receipt_channel'],256));
            echo '<p>'.tg_h(cms_mt('telegram','resolve_saved')).'</p>';
        } elseif ($act==='index' && isset($_POST['publish'])) {
            $result=sps_tg_publish(cms_content_id($_POST['publish']),$max?'sps_max_content_send':'sps_tg_api',$service,
                cms_delivery_source_id($_POST['source']??null),cms_language($_POST['delivery_locale']??null),cms_plain_text($_POST['proof']??null,64),false,cms_plain_text($_POST['expected_channel']??null,256));
            echo '<p role="status">'.tg_h($result==='sent'?cms_mt('telegram','item_sent'):cms_mt('telegram','item_already_sent')).'</p>';
        }
    }
} catch (Throwable $e) {
    echo '<p role="alert">'.tg_h($e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():cms_t('block_error')).'</p>';
}
$cfg=sps_tg_settings($service);
$db=cms_db();$sources=cms_delivery_sources($db);
$csrf='<input type="hidden" name="csrf" value="'.tg_h($_SESSION['csrf']).'">';
if ($settingsView) {
echo '<h2>'.tg_h(sprintf(cms_mt('telegram','connection_heading'),$label)).'</h2>';
$configured=false;
try {$configured=sps_bot_token($service)!=='';} catch (Throwable $e) {echo '<p role="alert">'.tg_h(cms_mt('telegram','token_read_failed')).'</p>';}
echo '<p role="status">'.tg_h($configured?cms_mt('telegram','bot_token_set'):cms_mt('telegram','bot_token_unset')).'</p>';
echo '<form class="settings-fields" method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><div class="settings-grid"><label>'.tg_h(cms_mt('telegram','publish_token')).''.
    '<input type="password" name="bot_token" autocomplete="new-password" maxlength="512" placeholder="'.tg_h($configured?cms_mt('telegram','replacement_only'):cms_mt('telegram','paste_token')).'"></label></div>'.
    '<div class="page-editor-toolbar"><button name="save_token" value="1">'.tg_h(cms_mt('telegram','verify_token')).'</button></div></form>';
if ($configured) echo '<form method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'" onsubmit="return confirm('.tg_h(json_encode(cms_mt('telegram','remove_token_confirm'),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)).')">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><button name="remove_token" value="1">'.tg_h(cms_mt('telegram','remove_publish_token')).'</button></form>';
echo '<h3>'.tg_h(cms_mt('telegram','network_heading')).'</h3><p>'.tg_h(cms_mt('telegram','network_help')).'</p>';
echo '<form method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><button name="diagnose_network" value="1">'.tg_h(cms_mt('telegram','check_api')).'</button></form>';
if ($networkReport!==null) {
    echo '<p>API: '.tg_h(sps_bot_network_host($service)).'</p><table><thead><tr><th>'.tg_h(cms_mt('telegram','network_mode')).'</th><th>'.tg_h(cms_mt('telegram','network_result')).'</th></tr></thead><tbody>';
    foreach ($networkReport as $row) echo '<tr><td>'.tg_h($row['family']).'</td><td>'.tg_h($row['message']).'</td></tr>';
    echo '</tbody></table><p>'.tg_h(cms_mt('telegram','http_help')).'</p>';
}
echo '<h3>'.tg_h(cms_mt('telegram','publish_channel')).'</h3><p>'.tg_h(cms_mt('telegram','publish_help')).'</p>';
echo '<form class="settings-fields" method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><div class="settings-grid"><label>'.tg_h(cms_mt('telegram','channel_label')).' <input name="channel" value="'.tg_h($cfg['channel']).'" placeholder="'.tg_h($max?cms_mt('telegram','channel_id'):'@channel').'"></label>
    <label>'.tg_h(cms_mt('telegram','footer_url')).' <input type="url" name="public_url" value="'.tg_h($cfg['public_url'] ?? '').'" placeholder="https://'.($max?'max.ru':'t.me').'/…"></label></div>
    <label>'.tg_h(cms_mt('telegram','auto_source')).' <select name="source">'; 
foreach($sources as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$cfg['source']?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label><label>'.tg_h(cms_t('language')).' <select name="delivery_locale">';
foreach(cms_languages() as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$cfg['locale']?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label>
    <label class="settings-checkbox"><span><input type="checkbox" name="auto" '.($cfg['auto']?'checked':'').'> '.tg_h(cms_mt('telegram','auto_send')).'</span></label>
    <p>'.tg_h(cms_mt('telegram','auto_help')).'</p>
    <div class="page-editor-toolbar"><button name="connect">'.tg_h(cms_mt('telegram','verify_channel')).'</button> <button name="disconnect" formnovalidate>'.tg_h(cms_mt('telegram','disconnect_channel')).'</button></div></form>';
echo '<p><a href="'.tg_h(sps_admin_module_url($service)).'">'.tg_h(cms_mt('telegram','back_publish')).'</a></p></div>';
return;
}
$cardTitle=sprintf(cms_mt('telegram','items_heading'),$label);
$settingsLabel=cms_mt('telegram','connection_settings').' — '.$label;
$settingsUrl=sps_admin_module_url($service,'cfg');
require DR.'/templates/admin/components/card-settings.php';
if ($cfg['channel']==='') echo '<p>'.tg_h(cms_mt('telegram','channel_not_connected')).'</p>';
else {
$sourceId=$_GET['source']??$_POST['source']??$cfg['source'];$locale=$_GET['delivery_locale']??$_POST['delivery_locale']??$cfg['locale'];
if (!is_string($sourceId)||!isset($sources[$sourceId])) $sourceId='pages';
if (!is_string($locale)||!isset(cms_languages()[$locale])) $locale=$cfg['locale'];
echo '<form method="get" class="core-inline"><input type="hidden" name="module" value="'.tg_h($service).'"><label>'.tg_h(cms_mt('telegram','content_source')).' <select name="source">';
foreach($sources as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$sourceId?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label><label>'.tg_h(cms_t('language')).' <select name="delivery_locale">';
foreach(cms_languages() as $key=>$name) echo '<option value="'.tg_h($key).'" '.($key===$locale?'selected':'').'>'.tg_h($name).'</option>';
echo '</select></label><button>'.tg_h(cms_t('material_filter_apply')).'</button></form>';
try {
    $source=cms_delivery_source($db,$sourceId);
    $number=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $page=$source?cms_transaction($db,static fn(PDO $db)=>cms_delivery_page($db,$source,$locale,$number)):['items'=>[],'number'=>1,'pages'=>1];
    if (!$page['items']) echo '<p>'.tg_h(cms_mt('telegram','no_public_items')).'</p>';
    foreach($page['items'] as $item) {
        $receipt=cms_delivery_receipt($db,$service,$cfg['channel'],$item['entry_id']);$state=$receipt['status']??'';
        echo '<article><h3><a href="'.tg_h($item['url']).'" target="_blank" rel="noopener noreferrer">'.tg_h($item['title']).'</a></h3>';
        if ($state==='sent') echo '<p>'.tg_h(cms_mt('telegram','published_sent')).'</p>';
        elseif ($state==='pending') echo '<p>'.tg_h(cms_mt('telegram','publish_reconcile')).'</p>';
        else echo '<form method="post">'.$csrf.'<input type="hidden" name="expected_channel" value="'.tg_h($cfg['channel']).'"><input type="hidden" name="source" value="'.tg_h($sourceId).'"><input type="hidden" name="delivery_locale" value="'.tg_h($locale).'"><input type="hidden" name="proof" value="'.tg_h($item['proof']).'"><button name="publish" value="'.tg_h($item['entry_id']).'">'.tg_h(cms_t('send')).'</button></form>';
        echo '</article>';
    }
    foreach([-1=>cms_t('previous'),1=>cms_t('next')] as $delta=>$name) if (($n=$page['number']+$delta)>=1&&$n<=$page['pages'])
        echo '<a href="?'.tg_h(http_build_query(['module'=>$service,'source'=>$sourceId,'delivery_locale'=>$locale,'p'=>$n],'','&',PHP_QUERY_RFC3986)).'">'.tg_h($name).'</a> ';
} catch(Throwable $e) {echo '<p role="alert">'.tg_h(cms_mt('telegram','public_items_failed')).'</p>';}
}
foreach(cms_delivery_pending($db,$service) as $row) {
    echo '<form method="post">'.$csrf.'<input type="hidden" name="entry_id" value="'.tg_h($row['entry_id']).'"><input type="hidden" name="attempt" value="'.tg_h($row['attempt']).'"><input type="hidden" name="receipt_channel" value="'.tg_h($row['channel']).'">
        <p>'.tg_h(sprintf(cms_mt('telegram','verify_before_retry'),$row['entry_id'],$row['channel'])).'</p>
        <button name="resolve" value="posted">'.tg_h(cms_mt('telegram','publication_found')).'</button>
        <button name="resolve" value="missing">'.tg_h(cms_mt('telegram','publication_missing')).'</button></form>';
}
echo '</div>';
