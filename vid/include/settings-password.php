<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
?>
<section class="content"><h2>Сменить пароль</h2>
<form method="post" action="setting.php" class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="addpass">
<div class="settings-grid">
<label>Текущий пароль <input type="password" name="current_password" autocomplete="current-password" required></label>
<label>Новый пароль <input type="password" name="new_cfg_password" autocomplete="new-password" required></label>
<label>Повторите новый пароль <input type="password" name="confirm_password" autocomplete="new-password" required></label>
</div><div class="page-editor-toolbar"><button type="submit">Сохранить пароль</button></div></form></section>
<section class="content"><h2>Восстановление доступа</h2><p>Резервный код позволяет восстановить пароль без доступа к серверу.</p>
<p><a href="newpassword.php">Создать резервный код</a> · <a href="setting.php?act=factor">Защита входа</a></p></section>
