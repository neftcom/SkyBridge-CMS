<?php
if (!defined('DR')) {http_response_code(404);exit;}
require_once DR.'/modules/contact-inbox/public.php';
try {$channels=sps_contact_channels(sps_contact_public_settings());} catch (Throwable $e) {$channels=[];}
?>
<section class="base-contact"><h2>Обратная связь</h2>
<?php if (!$channels): ?><p>Прием сообщений пока не настроен.</p><?php else: ?>
<form method="post" action="/modules/contact-inbox/send.php" class="base-form">
<input type="hidden" name="browser_form" value="1"><input type="hidden" name="return_page" value="<?=base_minimal_h($page->id)?>">
<label>Имя<input name="your_name" autocomplete="name" required maxlength="120"></label>
<label>Электронная почта<input type="email" name="your_email" autocomplete="email" required maxlength="254"></label>
<label>Телефон<input type="tel" name="your_number" autocomplete="tel" required maxlength="40"></label>
<label>Канал доставки<select name="channel" required><?php foreach ($channels as $value=>$label): ?><option value="<?=base_minimal_h($value)?>"><?=base_minimal_h($label)?></option><?php endforeach; ?></select></label>
<label>Сообщение<textarea name="your_comment" rows="5" required maxlength="32000"></textarea></label>
<button type="submit">Отправить</button>
</form><?php endif; ?></section>
