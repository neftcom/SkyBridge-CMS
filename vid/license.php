<?php
require '../system/global.dat';
require DR.'/templates/admin/start.php';
?>
<div class="header"><h1>Сведения о системе</h1></div>
<div class="content"><p>Файловая система управления сайтом СПС-Экспертиза.</p>
<details><summary>Соглашение исходного дистрибутива</summary><div style="white-space:pre-line"><?=sps_panel_h(preg_replace('~https?://[^\s]+~u','[архивный адрес]',file_get_contents(DR.'/docs/legacy-license.txt')))?></div></details></div>
<?php require DR.'/templates/admin/end.php';
