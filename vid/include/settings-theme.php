<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$h='cms_h';
$theme=sps_site_template_current($Config->template);$themes=sps_site_template_catalog();
$revision=sps_admin_settings_revision($Config);
require_once DR.'/templates/base-minimal/components/field-control.php';
$select=static fn($name,$options,$value)=>cms_field_select($name,$options,(string)$value);
?>
<section class="content" aria-labelledby="settings-theme-heading">
<h2 id="settings-theme-heading">Оформление сайта</h2>
<form method="post" action="setting.php" class="settings-theme-form">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="apply-template"><input type="hidden" name="settings_revision" value="<?=$h($revision)?>">
<label>Шаблон сайта <?=$select('template',array_map(static fn($entry)=>$entry['label'],$themes),$theme)?></label>
<button type="submit"<?=!$themes?' disabled':''?>>Применить</button>
</form>
<?php if (isset($themes[$theme])): ?><p class="comment">Каталог: <code><?=$h($themes[$theme]['directory'])?></code>. Переключение меняет оформление, но не материалы, адреса или доступ.</p><p><a href="core.php?view=branding">Логотип и значок сайта</a> · <a href="core.php?view=theme_editor"><?=cms_h(cms_t('theme_editor'))?></a> · <a href="core.php?view=theme_manifest"><?=cms_h(cms_t('theme_manifest'))?></a> · <a href="core.php?view=components">Баннеры и другие элементы конструктора</a></p><?php else: ?><p role="alert">Нет установленных шаблонов. Проверьте комплект файлов сайта.</p><?php endif; ?>
</section>
