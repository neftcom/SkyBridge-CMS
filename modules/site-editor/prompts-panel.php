<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403);exit;}
$ph=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<section id="ai-prompts">
<h2>Промты ИИ</h2>
<p>Для каждого назначения используется свой штатный промт. Здесь можно посмотреть полный текст и добавить редакционные пожелания. Обязательные правила, формат ответа и ручное подтверждение не отключаются. Изменение промта отбора обновляет оценку только материалов на рассмотрении.</p>
<?php foreach (sps_ai_prompt_registry() as $pid=>$definition): if ($definition['module']!=='site-editor') continue; ?>
<details>
<summary><?=$ph($definition['title'])?></summary>
<?php try {$prompt=sps_ai_prompt($pid);} catch (Throwable $e) { ?>
<p role="alert">Промт недоступен. Проверьте комплект файлов сайта.</p>
</details><?php continue;} ?>
<p><small>Ревизия: <?=$ph(substr($prompt['revision'],0,12))?>. <?=$prompt['extra']!==''?'Есть дополнительные инструкции.':'Штатные инструкции.'?></small></p>
<details><summary>Полный промт, отправляемый модели</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?=$ph($prompt['text'])?></pre></details>
<form method="post" action="setting.php?act=ai&amp;view=prompts">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="prompt_id" value="<?=$ph($pid)?>">
<input type="hidden" name="revision" value="<?=$ph($prompt['revision'])?>">
<p><label>Дополнительные пожелания редактора<br><textarea name="extra" rows="6" cols="70" maxlength="8000"><?=$ph($prompt['extra'])?></textarea></label></p>
<button name="action" value="prompt-save">Сохранить пожелания</button>
<button name="action" value="prompt-reset">Сбросить к штатному</button>
</form></details>
<?php endforeach; ?>
</section>
