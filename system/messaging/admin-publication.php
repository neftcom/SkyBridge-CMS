<?php
// Both optional publication packages use the same protected controller.
if (!defined('DR')||($status??'')!=='admin'||!isset($service)||($MODULE??null)!==$service||!Module::enabled($service)) {http_response_code(403);return;}
require_once __DIR__.'/publication.php';
$label=cms_messaging_provider($service)['label'];$max=$service==='max';
$settingsView=in_array($act,['cfg','addcfg'],true);
$h=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
echo '<div class="content">';
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        if ($act==='addcfg' && isset($_POST['connect'])) {
            if (!is_string($_POST['channel'] ?? null) || !is_string($_POST['public_url'] ?? '')) throw new InvalidArgumentException(cms_t('messaging_channel_fields'));
            $channel=trim($_POST['channel']);$public=trim($_POST['public_url'] ?? '');
            $source=cms_delivery_source_id($_POST['source']??null);$locale=cms_language($_POST['delivery_locale']??null);
            if ($public!=='' && !cms_messaging_public_url($service,$public)) throw new InvalidArgumentException(cms_t('messaging_channel_https'));
            sps_bot_lock(static function(array $state) use($service,$channel,$public,$source,$locale) {
                $token=sps_bot_token($service,$state);
                if ($token==='') throw new RuntimeException(cms_t('messaging_save_token_first'));
                $id=cms_messaging_channel($service,$channel,$token);
                cms_messaging_configure($service,$id,$public,isset($_POST['auto']),$source,$locale);
            });
            echo '<p>'.$h(cms_t('messaging_channel_connected')).'</p>';
        } elseif ($act==='addcfg' && isset($_POST['disconnect'])) {
            sps_bot_lock(static function() use($service) {cms_messaging_configure($service,'','',false,'pages',cms_language_settings()['default']);});
            echo '<p>'.$h(cms_t('messaging_channel_disconnected')).'</p>';
        } elseif ($act==='index' && isset($_POST['resolve'],$_POST['entry_id'],$_POST['attempt'],$_POST['receipt_channel']) && in_array($_POST['resolve'],['posted','missing'],true)) {
            cms_messaging_resolve(cms_content_id($_POST['entry_id']),$_POST['resolve']==='posted',$service,cms_plain_text($_POST['attempt'],32),cms_plain_text($_POST['receipt_channel'],256));
            echo '<p>'.$h(cms_t('messaging_resolve_saved')).'</p>';
        } elseif ($act==='index' && isset($_POST['publish'])) {
            $result=cms_messaging_publish($service,cms_content_id($_POST['publish']),
                cms_delivery_source_id($_POST['source']??null),cms_language($_POST['delivery_locale']??null),cms_plain_text($_POST['proof']??null,64),false,cms_plain_text($_POST['expected_channel']??null,256));
            if ($result==='disabled') throw new DomainException(cms_t('unavailable'));
            echo '<p role="status">'.$h($result==='sent'?cms_t('messaging_item_sent'):cms_t('messaging_item_already_sent')).'</p>';
        }
    }
} catch (Throwable $e) {
    echo '<p role="alert">'.$h($e instanceof RuntimeException||$e instanceof InvalidArgumentException||$e instanceof DomainException?$e->getMessage():cms_t('block_error')).'</p>';
}
$cfg=cms_messaging_settings($service);
$db=cms_db();$sources=cms_delivery_sources($db);
$csrf='<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
if ($settingsView) {
echo '<h2>'.$h(sprintf(cms_t('messaging_connection_heading'),$label)).'</h2>';
$configured=false;
try {$configured=sps_bot_token($service)!=='';} catch (Throwable $e) {echo '<p role="alert">'.$h(cms_t('messaging_token_read_failed')).'</p>';}
echo '<p role="status">'.$h($configured?cms_t('messaging_bot_token_set'):cms_t('messaging_bot_token_unset')).'</p>';
echo '<p><a href="core.php?view=messaging_connections">'.$h(cms_t('messaging_connections')).'</a></p>';
echo '<h3>'.$h(cms_t('messaging_publish_channel')).'</h3><p>'.$h(cms_t('messaging_publish_help')).'</p>';
echo '<form class="settings-fields" method="post" action="'.$h(sps_admin_module_url($service,'cfg')).'">'.$csrf.
    '<input type="hidden" name="act" value="addcfg"><div class="settings-grid"><label>'.$h(cms_t('messaging_channel_label')).' <input name="channel" value="'.$h($cfg['channel']).'" placeholder="'.$h($max?cms_t('messaging_channel_id'):'@channel').'"></label>
    <label>'.$h(cms_t('messaging_footer_url')).' <input type="url" name="public_url" value="'.$h($cfg['public_url'] ?? '').'" placeholder="https://'.($max?'max.ru':'t.me').'/…"></label></div>
    <label>'.$h(cms_t('messaging_auto_source')).' <select name="source">'; 
foreach($sources as $key=>$name) echo '<option value="'.$h($key).'" '.($key===$cfg['source']?'selected':'').'>'.$h($name).'</option>';
echo '</select></label><label>'.$h(cms_t('language')).' <select name="delivery_locale">';
foreach(cms_languages() as $key=>$name) echo '<option value="'.$h($key).'" '.($key===$cfg['locale']?'selected':'').'>'.$h($name).'</option>';
echo '</select></label>
    <label class="settings-checkbox"><span><input type="checkbox" name="auto" '.($cfg['auto']?'checked':'').'> '.$h(cms_t('messaging_auto_send')).'</span></label>
    <p>'.$h(cms_t('messaging_auto_help')).'</p>
    <div class="page-editor-toolbar"><button name="connect">'.$h(cms_t('messaging_verify_channel')).'</button> <button name="disconnect" formnovalidate>'.$h(cms_t('messaging_disconnect_channel')).'</button></div></form>';
echo '<p><a href="'.$h(sps_admin_module_url($service)).'">'.$h(cms_t('messaging_back_publish')).'</a></p></div>';
return;
}
$cardTitle=sprintf(cms_t('messaging_items_heading'),$label);
$settingsLabel=cms_t('messaging_connection_settings').' — '.$label;
$settingsUrl=sps_admin_module_url($service,'cfg');
require DR.'/templates/admin/components/card-settings.php';
if ($cfg['channel']==='') echo '<p>'.$h(cms_t('messaging_channel_not_connected')).'</p>';
else {
$sourceId=$_GET['source']??$_POST['source']??$cfg['source'];$locale=$_GET['delivery_locale']??$_POST['delivery_locale']??$cfg['locale'];
if (!is_string($sourceId)||!isset($sources[$sourceId])) $sourceId='pages';
if (!is_string($locale)||!isset(cms_languages()[$locale])) $locale=$cfg['locale'];
echo '<form method="get" class="core-inline"><input type="hidden" name="module" value="'.$h($service).'"><label>'.$h(cms_t('messaging_content_source')).' <select name="source">';
foreach($sources as $key=>$name) echo '<option value="'.$h($key).'" '.($key===$sourceId?'selected':'').'>'.$h($name).'</option>';
echo '</select></label><label>'.$h(cms_t('language')).' <select name="delivery_locale">';
foreach(cms_languages() as $key=>$name) echo '<option value="'.$h($key).'" '.($key===$locale?'selected':'').'>'.$h($name).'</option>';
echo '</select></label><button>'.$h(cms_t('material_filter_apply')).'</button></form>';
try {
    $source=cms_delivery_source($db,$sourceId);
    $number=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $page=$source?cms_transaction($db,static fn(PDO $db)=>cms_delivery_page($db,$source,$locale,$number)):['items'=>[],'number'=>1,'pages'=>1];
    if (!$page['items']) echo '<p>'.$h(cms_t('messaging_no_public_items')).'</p>';
    foreach($page['items'] as $item) {
        $receipt=cms_delivery_receipt($db,$service,$cfg['channel'],$item['entry_id']);$state=$receipt['status']??'';
        echo '<article><h3><a href="'.$h($item['url']).'" target="_blank" rel="noopener noreferrer">'.$h($item['title']).'</a></h3>';
        if ($state==='sent') echo '<p>'.$h(cms_t('messaging_published_sent')).'</p>';
        elseif ($state==='pending') echo '<p>'.$h(cms_t('messaging_publish_reconcile')).'</p>';
        else echo '<form method="post">'.$csrf.'<input type="hidden" name="expected_channel" value="'.$h($cfg['channel']).'"><input type="hidden" name="source" value="'.$h($sourceId).'"><input type="hidden" name="delivery_locale" value="'.$h($locale).'"><input type="hidden" name="proof" value="'.$h($item['proof']).'"><button name="publish" value="'.$h($item['entry_id']).'">'.$h(cms_t('send')).'</button></form>';
        echo '</article>';
    }
    foreach([-1=>cms_t('previous'),1=>cms_t('next')] as $delta=>$name) if (($n=$page['number']+$delta)>=1&&$n<=$page['pages'])
        echo '<a href="?'.$h(http_build_query(['module'=>$service,'source'=>$sourceId,'delivery_locale'=>$locale,'p'=>$n],'','&',PHP_QUERY_RFC3986)).'">'.$h($name).'</a> ';
} catch(Throwable $e) {echo '<p role="alert">'.$h(cms_t('messaging_public_items_failed')).'</p>';}
}
foreach(cms_delivery_pending($db,$service) as $row) {
    echo '<form method="post">'.$csrf.'<input type="hidden" name="entry_id" value="'.$h($row['entry_id']).'"><input type="hidden" name="attempt" value="'.$h($row['attempt']).'"><input type="hidden" name="receipt_channel" value="'.$h($row['channel']).'">
        <p>'.$h(sprintf(cms_t('messaging_verify_before_retry'),$row['entry_id'],$row['channel'])).'</p>
        <button name="resolve" value="posted">'.$h(cms_t('messaging_publication_found')).'</button>
        <button name="resolve" value="missing">'.$h(cms_t('messaging_publication_missing')).'</button></form>';
}
echo '</div>';
