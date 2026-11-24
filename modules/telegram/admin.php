<?php
if (($status ?? '') !== 'admin') { http_response_code(403); exit; }
require_once __DIR__.'/client.php';
function tg_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
echo '<div class="header"><h1>Новости в Telegram</h1></div><div class="content">';
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        if (isset($_POST['connect'])) {
            $id=sps_tg_connected(trim($_POST['channel'] ?? ''));
            sps_tg_write(sps_tg_dir().'/settings.dat',['channel'=>$id,'auto'=>isset($_POST['auto'])]);
            echo '<p>Канал подключен. Право публикации подтверждено.</p>';
        } elseif (isset($_POST['disconnect'])) {
            sps_tg_write(sps_tg_dir().'/settings.dat',['channel'=>'','auto'=>false]);
            echo '<p>Канал отключен.</p>';
        } elseif (isset($_POST['resolve'],$_POST['news_id']) && in_array($_POST['resolve'],['posted','missing'],true)) {
            sps_tg_resolve((string)$_POST['news_id'],$_POST['resolve']==='posted');
            echo '<p>Результат сверки сохранен.</p>';
        } elseif (isset($_POST['publish'])) echo '<p>'.tg_h(sps_tg_publish((string)$_POST['publish'])).'</p>';
    }
} catch (Throwable $e) { echo '<p role="alert">'.tg_h($e->getMessage()).'</p>'; }
$cfg=sps_tg_settings();
$csrf='<input type="hidden" name="csrf" value="'.tg_h($_SESSION['csrf']).'">';
if (!getenv('SPS_TELEGRAM_BOT_TOKEN')) echo '<p>Задайте SPS_TELEGRAM_BOT_TOKEN в окружении PHP на сервере.</p>';
echo '<form method="post">'.$csrf.'<label>Канал <input name="channel" value="'.tg_h($cfg['channel']).'" placeholder="@channel"></label>
    <label><input type="checkbox" name="auto" '.($cfg['auto']?'checked':'').'> Публиковать новые новости автоматически</label>
    <button name="connect">Проверить и сохранить</button> <button name="disconnect">Отключить</button></form>';
if ($cfg['channel'] && ($page=sps_feed_section('newstape'))) {
    echo '<form method="post">'.$csrf.'<label>Новость <select name="publish">';
    foreach (array_reverse(iterator_to_array(sps_records($page),false)) as $r)
        echo '<option value="'.tg_h($r['id']).'">'.tg_h($r['title']).'</option>';
    echo '</select></label> <button>Опубликовать</button></form>';
}
foreach (glob(sps_tg_dir().'/post-*.dat') ?: [] as $file) {
    $r=json_decode(file_get_contents($file),true);
    if (($r['status'] ?? '')!=='pending' || $r['channel']!==$cfg['channel']) continue;
    echo '<form method="post">'.$csrf.'<input type="hidden" name="news_id" value="'.tg_h($r['news']).'">
        <p>Проверьте в канале новость '.tg_h($r['news']).' перед повтором.</p>
        <button name="resolve" value="posted">Публикация найдена</button>
        <button name="resolve" value="missing">В канале отсутствует, разрешить повтор</button></form>';
}
echo '</div>';
