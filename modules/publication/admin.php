<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$kind=$MODULE ?? 'publication';
if (in_array($kind,['newstape','jobs','scientific','events'],true)) {
    require_once __DIR__.'/admin-editor.php';
    sps_admin_publication_screen($kind,$act,$selectedRow ?? null);
    return;
}
if ($kind!=='publication') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/sps-expert/sections.php';
if ($act==='showcase') {
    try {
        $values=[];
        foreach (['jobs','scientific'] as $key) $values[$key]=$_POST[$key] ?? '';
        sps_site_write_picks($values,$_POST['revision'] ?? '');
        header('Location: module.php?module=publication',true,303);exit;
    } catch (Throwable $e) {http_response_code(409);echo '<p role="alert">'.sps_site_h($e->getMessage()).'</p>';}
}
$state=sps_site_picks(); ?>
<div class="content">
<form method="post" action="module.php?module=publication"><input type="hidden" name="act" value="showcase">
<?=sps_admin_csrf_input()?><input type="hidden" name="revision" value="<?=hash('sha256',json_encode($state))?>">
<h2>Показывать на сайте</h2>
<?php foreach (['jobs'=>'Наши работы','scientific'=>'Научная деятельность'] as $key=>$label): ?>
<p><label><?=$label?> <select name="<?=$key?>"><option value="">Автоматически</option>
<?php foreach (array_reverse(sps_site_rows($key)) as $row): ?>
<option value="<?=sps_site_h($row[0])?>" <?=($state[$key] ?? '')===$row[0]?'selected':''?>><?=sps_site_h(sps_text($row[1]))?></option>
<?php endforeach;?></select></label></p><?php endforeach;?>
<button type="submit">Сохранить</button></form>
</div>
