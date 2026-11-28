<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

require_once dirname(__DIR__).'/sps-expert/sections.php';
require_once __DIR__.'/delivery.php';
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$labels=['mail'=>'Почта','max'=>'MAX','telegram'=>'Telegram'];
$states=['ready'=>'Ожидает','sent'=>'Передано','failed'=>'Отклонено','sending'=>'Нужна сверка'];
$message='';$view=sps_admin_view_for_action($act);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    sps_admin_post();
    try {
        if ($act==='save_requisites' && isset($_POST['requisites'])) {
            $values=[];
            foreach (['inn','kpp','ogrn'] as $key) $values[$key]=$_POST[$key] ?? '';
            if (isset($_POST['requisites_file'])) $values['requisites_file']=$_POST['requisites_file'];
            sps_site_write_picks($values,$_POST['revision'] ?? '');
            $message='Реквизиты сохранены.';
        } elseif ($act==='addcfg' && isset($_POST['settings'])) {
            sps_contact_configure($_POST,sps_contact_default_email($Config));
            $message='Настройки доставки сохранены.';
        } elseif ($act==='index') {
            $action=isset($_POST['handled'])?'handled':($_POST['action'] ?? '');
            $done=sps_contact_process($_POST['handled'] ?? $_POST['id'] ?? '',sps_contact_default_email($Config),$action,$_POST['channel'] ?? '',
                'sps_contact_send',$_POST['delivery_revision'] ?? '');
            $message=$action==='handled'?'Обращение обработано.':($done?'Обращение передано по всем выбранным каналам.':'Состояние доставки обновлено.');
        }
    } catch (Throwable $e) {
        if ($e instanceof DomainException) http_response_code(409);
        $message=$e instanceof RuntimeException || $e instanceof InvalidArgumentException || $e instanceof DomainException?$e->getMessage():'Не удалось обработать обращение.';
    }
}
$state=sps_site_picks();
$values=sps_site_requisite_values($state);
$cfg=sps_contact_settings();
$csrf='<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
$hints=['mail'=>sps_contact_default_email($Config),'telegram'=>'Числовой ID личного или закрытого чата','max'=>'ID закрытого чата или user:ID'];
?>
<div class="content">
<?php if ($message): ?><p role="status"><?=$h($message)?></p><?php endif; ?>
<?php if ($view==='requisites'): ?>
<h2>Реквизиты на странице контактов</h2>
<form method="post" action="module.php?module=contact-inbox&amp;act=requisites"><?=$csrf?><input type="hidden" name="act" value="save_requisites"><input type="hidden" name="revision" value="<?=hash('sha256',json_encode($state))?>">
<?php foreach (['inn'=>'ИНН','kpp'=>'КПП','ogrn'=>'ОГРН'] as $key=>$name): ?>
<p><label><?=$name?> <input name="<?=$key?>" inputmode="numeric" value="<?=$h($values[$key])?>"></label></p>
<?php endforeach; ?>
<p><label>Файл справки <input id="requisites-file" name="requisites_file" value="<?=$h($state['requisites_file'] ?? '')?>"></label>
<button type="button" data-file-field="requisites-file">Выбрать или загрузить</button></p>
<p>Если файл не выбран, посетителю доступна справка для печати из реквизитов выше.</p>
<script type="module" src="/templates/admin/assets/core/file_manager/pick-field.js"></script><button name="requisites">Сохранить реквизиты</button></form></div>
<?php return; elseif ($view==='cfg'): ?>
<h2>Каналы доставки обращений</h2>
<form class="settings-fields" method="post" action="module.php?module=contact-inbox&amp;act=cfg"><?=$csrf?><input type="hidden" name="act" value="addcfg">
<?php foreach ($labels as $key=>$name): ?><fieldset><legend><?=$h($name)?></legend>
<label class="settings-checkbox"><span><input type="checkbox" name="enabled[<?=$key?>]" <?=$cfg[$key]['enabled']?'checked':''?>> Использовать канал</span></label><div class="settings-grid">
<label>Получатель <input name="to[<?=$key?>]" value="<?=$h($cfg[$key]['to'])?>" placeholder="<?=$h($hints[$key])?>"></label>
<?php if ($key!=='mail'): ?><label>Ссылка для посетителей <input type="url" name="public_url[<?=$key?>]" value="<?=$h($cfg[$key]['public_url'] ?? '')?>" placeholder="https://<?=$key==='max'?'max.ru':'t.me'?>/…"></label><?php endif; ?></div></fieldset>
<?php endforeach; ?>
<p>Для личного диалога получатель должен сначала написать боту. В поле почты по умолчанию используется адрес из настроек сайта.</p>
<button name="settings">Проверить и сохранить</button></form><p><a href="module.php?module=contact-inbox">К входящим обращениям</a></p></div>
<?php return; endif; ?>
<p><a href="module.php?module=contact-inbox&amp;act=cfg">Настройки доставки</a></p>
<?php
$files=array_filter(cms_store_glob(sps_contact_dir().'/*.dat') ?: [],static fn($f)=>preg_match('/^[a-f0-9]{32}\.dat$/D',basename($f)));
if (!$files) echo '<p>Обращений в очереди нет.</p>';
foreach ($files as $file) {
    if (!cms_record_is_file($file)) continue;
    try {$r=sps_contact_read($file,sps_contact_default_email($Config),$revision);}
    catch (Throwable $error) {
        if (cms_record_exists($file) || is_link($file)) echo '<p role="alert">Не удалось прочитать обращение '.$h(basename($file,'.dat')).'. Оно сохранено в очереди.</p>';
        continue;
    }
    $id=$h(basename($file,'.dat'));$hidden=$csrf.'<input type="hidden" name="id" value="'.$id.'">'
        .'<input type="hidden" name="delivery_revision" value="'.$h($revision).'">';
    echo '<section><pre>'.$h($r['body']).'</pre>';
    foreach ($r['targets'] as $key=>$target) {
        echo '<p>'.$h($labels[$key]).' · '.$h($target['to']).' · '.$h($states[$target['state']]).'</p>';
        if ($target['state']==='sending') echo '<form method="post">'.$hidden.'<input type="hidden" name="channel" value="'.$h($key).'">
            <p>Сверьте с получателем отправку части '.(1+$target['next']).'.</p>
            <button name="action" value="found">Получена</button> <button name="action" value="missing">Отсутствует, отправить повторно</button></form>';
    }
    echo '<form method="post">'.$hidden.'<button name="action" value="retry">Повторить недоставленное</button> <button name="handled" value="'.$id.'">Обработано, удалить</button></form></section>';
}
echo '</div>';
