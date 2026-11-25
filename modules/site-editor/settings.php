<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/model-client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
$secureInput=sps_admin_transport_allowed(HTTPS,$_SERVER);
$message='';$error=false;$c=null;
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        $action=$_POST['action'] ?? '';
        if (in_array($action,['prompt-save','prompt-reset'],true)) {
            $id=$_POST['prompt_id'] ?? null;
            if (!is_string($id)) throw new InvalidArgumentException('Выберите профиль.');
            sps_ai_prompt_save($id,$_POST['extra'] ?? null,$_POST['revision'] ?? null,$action==='prompt-reset');
            header('Location: setting.php?act=ai&prompt_saved=1#ai-prompts',true,303);exit;
        }
        if (!$secureInput) throw new RuntimeException('Откройте панель управления по HTTPS.');
        if ($action==='replace') {
            $key=$_POST['api_key'] ?? '';
            if (!is_string($key)) throw new RuntimeException('Неверный формат ключа.');
            sps_ai_replace_key($key,'sps_ai_check');
        } elseif (in_array($action,['connect','save'],true)) {
            sps_ai_save_settings($_POST,$action==='save'?null:'sps_ai_check');
        } elseif ($action==='test') {
            sps_ai_verify_saved('sps_ai_check');
        } elseif ($action==='toggle') {
            if (!in_array($_POST['enabled'] ?? null,['0','1'],true)) throw new InvalidArgumentException('Недопустимое состояние.');
            sps_ai_toggle($_POST['enabled']==='1');
        } elseif ($action==='remove') sps_ai_remove_local_key();
        else throw new RuntimeException('Неизвестное действие.');
        header('Location: setting.php?act=ai&saved=1#ai-connections',true,303);exit;
    }
    if (isset($_GET['prompt_saved'])) $message='Инструкции промта сохранены.';
    elseif (isset($_GET['saved'])) $message='Настройки подключения сохранены.';
    $c=sps_ai_connection();
} catch(Throwable $e) {
    $error=true;$message=($e instanceof RuntimeException || $e instanceof InvalidArgumentException || $e instanceof DomainException)?$e->getMessage():'Не удалось обработать настройки ИИ.';
    try {$c=sps_ai_connection();} catch(Throwable $ignored) {}
}
$h='sps_news_h';
?>
<div class="content">
<?php if ($message!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($message)?></p><?php endif; ?>
<p>Подключение используют редактор статей и подбор новостей. Проверка запрашивает список моделей без отправки текста публикаций.</p>
<div class="sps-ai-shortcuts"><a href="#ai-connections">Подключения</a><a href="#ai-prompts">Промты</a></div>
<section id="ai-connections"><h2>Подключенные ИИ</h2>
<?php if ($c && $c['configured']): ?>
<div class="sps-ai-cards"><article class="sps-ai-card">
<div class="sps-ai-card-heading"><h3><?=$c['deepseek']?'DeepSeek':$h(parse_url($c['url'],PHP_URL_HOST))?></h3><span class="sps-ai-state" data-enabled="<?=$c['enabled']?'yes':'no'?>"><?=$c['enabled']?'Включен':'Выключен'?></span></div>
<p>Модель: <strong><?=$h($c['model'])?></strong></p>
<p><?=$c['verified']?'Подключение проверено':'Подключение сохранено, требуется проверка'?> · <?=$c['server_key']?'ключ задан на хостинге':($c['key']!==''?'ключ сохранен':'локальное подключение без ключа')?></p>
<div class="sps-ai-actions">
<form method="post" action="setting.php?act=ai"><?=sps_admin_csrf_input()?><input type="hidden" name="enabled" value="<?=$c['enabled']?'0':'1'?>"><button name="action" value="toggle"><?=$c['enabled']?'Выключить':'Включить'?></button></form>
<form method="post" action="setting.php?act=ai"><?=sps_admin_csrf_input()?><button name="action" value="test">Проверить подключение</button></form>
</div>
<?php if ($c['deepseek'] && !$c['server_key'] && $secureInput): ?>
<details><summary>Изменить ключ</summary><form method="post" action="setting.php?act=ai"><?=sps_admin_csrf_input()?>
<label>Новый API-ключ <input type="password" name="api_key" autocomplete="new-password" spellcheck="false" required></label>
<button name="action" value="replace">Проверить и сохранить</button>
</form><p class="comment">При ошибке проверки предыдущий ключ сохраняется.</p></details>
<?php else: ?><p class="comment">Ключ управляется настройками хостинга.</p><?php endif; ?>
<?php if ($c['deepseek'] && !getenv('SPS_NEWS_AI_MODEL') && $secureInput): ?>
<details><summary>Изменить модель</summary><form method="post" action="setting.php?act=ai"><?=sps_admin_csrf_input()?>
<?php if ($c['enabled']): ?><input type="hidden" name="enabled" value="1"><?php endif; ?>
<label>Модель <select name="model"><?php foreach(SPS_DEEPSEEK_MODELS as $model): ?><option <?=$c['model']===$model?'selected':''?>><?=$h($model)?></option><?php endforeach; ?></select></label>
<button name="action" value="connect">Проверить и сохранить</button></form></details>
<?php endif; ?>
<?php if ($c['deepseek'] && !$c['server_key'] && $secureInput): ?><details><summary>Удалить подключение</summary><p>Ключ будет удален, ИИ выключен.</p><form method="post" action="setting.php?act=ai"><?=sps_admin_csrf_input()?><button name="action" value="remove" onclick="return confirm('Удалить сохраненный ключ?')">Удалить ключ</button></form></details><?php endif; ?>
</article></div>
<?php else: ?><p>Нет настроенного подключения.</p><?php endif; ?>
</section>
<?php if ($c && !$c['configured']): ?>
<section id="ai-add"><h2>Подключить ИИ</h2>
<?php if ($c['deepseek'] && !$c['server_key'] && $secureInput): ?>
<form method="post" action="setting.php?act=ai"><?=sps_admin_csrf_input()?><input type="hidden" name="enabled" value="1">
<p><strong>DeepSeek</strong></p>
<?php if (!getenv('SPS_NEWS_AI_MODEL')): ?><p><label>Модель <select name="model"><?php foreach(SPS_DEEPSEEK_MODELS as $model): ?><option <?=$c['model']===$model?'selected':''?>><?=$h($model)?></option><?php endforeach; ?></select></label></p><?php else: ?><p>Модель: <?=$h($c['model'])?> (настройка хостинга)</p><?php endif; ?>
<p><label>API-ключ <input type="password" name="api_key" autocomplete="new-password" spellcheck="false" required></label></p>
<button name="action" value="connect">Проверить и подключить</button></form>
<?php else: ?><p>Адрес, модель и ключ этого подключения задаются на хостинге. Для ввода ключа требуется HTTPS.</p><?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__.'/prompts-panel.php'; ?>
</div>
