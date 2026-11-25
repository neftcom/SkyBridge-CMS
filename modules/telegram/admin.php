<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

$service=$MODULE ?? 'telegram';
if (!in_array($service,['telegram','max'],true)) {http_response_code(404);exit;}
$max=$service==='max';
require_once __DIR__.'/client.php';
if ($max) require_once dirname(__DIR__).'/max/client.php';
require_once dirname(__DIR__).'/contact-inbox/public.php';
$label=$max?'MAX':'Telegram';$env=$max?'SPS_MAX_BOT_TOKEN':'SPS_TELEGRAM_BOT_TOKEN';
function tg_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
$settingsView=in_array($act,['cfg','addcfg'],true);
echo '<div class="content">';
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        if ($act==='addcfg' && isset($_POST['connect'])) {
            $channel=trim($_POST['channel'] ?? '');$public=trim($_POST['public_url'] ?? '');
            if ($public!=='' && !sps_contact_public_url($service,$public)) throw new InvalidArgumentException('Укажите публичную HTTPS-ссылку канала.');
            $id=$max?sps_max_connected($channel):sps_tg_connected($channel);
            sps_tg_write(sps_tg_dir($service).'/settings.dat',['channel'=>$id,'auto'=>isset($_POST['auto']),'public_url'=>$public]);
            echo '<p>Канал подключен. Право публикации подтверждено.</p>';
        } elseif ($act==='addcfg' && isset($_POST['disconnect'])) {
            sps_tg_write(sps_tg_dir($service).'/settings.dat',['channel'=>'','auto'=>false]);
            echo '<p>Канал отключен.</p>';
        } elseif ($act==='index' && isset($_POST['resolve'],$_POST['news_id']) && in_array($_POST['resolve'],['posted','missing'],true)) {
            sps_tg_resolve((string)$_POST['news_id'],$_POST['resolve']==='posted',$service,$_POST['receipt'] ?? null);
            echo '<p>Результат сверки сохранен.</p>';
        } elseif ($act==='index' && isset($_POST['publish'])) echo '<p>'.tg_h(sps_tg_publish((string)$_POST['publish'],$max?'sps_max_news_send':'sps_tg_api',$service)).'</p>';
    }
} catch (Throwable $e) { echo '<p role="alert">'.tg_h($e->getMessage()).'</p>'; }
$cfg=sps_tg_settings($service);
$csrf='<input type="hidden" name="csrf" value="'.tg_h($_SESSION['csrf']).'">';
if ($settingsView) {
echo '<h2>Подключение '.$label.'</h2>';
if (!getenv($env)) echo '<p>Задайте '.$env.' в окружении PHP на сервере.</p>';
echo '<form method="post" action="'.tg_h(sps_admin_module_url($service,'cfg')).'">'.$csrf.'<input type="hidden" name="act" value="addcfg"><label>Канал <input name="channel" value="'.tg_h($cfg['channel']).'" placeholder="'.($max?'ID канала':'@channel').'"></label>
    <label>Публичный адрес канала для подвала <input type="url" name="public_url" value="'.tg_h($cfg['public_url'] ?? '').'" placeholder="https://'.($max?'max.ru':'t.me').'/…"></label>
    <label><input type="checkbox" name="auto" '.($cfg['auto']?'checked':'').'> Публиковать новые новости автоматически</label>
    <button name="connect">Проверить и сохранить</button> <button name="disconnect">Отключить</button></form>';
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
foreach (glob(sps_tg_dir($service).'/post-*.dat') ?: [] as $file) {
    $r=json_decode(file_get_contents($file),true);
    if (($r['status'] ?? '')!=='pending' || $r['channel']!==$cfg['channel']) continue;
    echo '<form method="post">'.$csrf.'<input type="hidden" name="news_id" value="'.tg_h($r['news']).'"><input type="hidden" name="receipt" value="'.tg_h(basename($file,'.dat')).'">
        <p>Проверьте в канале новость '.tg_h($r['news']).' перед повтором.</p>
        <button name="resolve" value="posted">Публикация найдена</button>
        <button name="resolve" value="missing">В канале отсутствует, разрешить повтор</button></form>';
}
echo '</div>';
