<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403); exit;}
require_once __DIR__.'/model-client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
$secureInput=HTTPS || (in_array($_SERVER['REMOTE_ADDR'],['127.0.0.1','::1'],true)
    && in_array($_SERVER['SERVER_NAME'],['localhost','127.0.0.1','::1','[::1]'],true));
$message=''; $error=false; $c=null;
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        if (in_array($_POST['action'] ?? '',['prompt-save','prompt-reset'],true)) {
            $id=$_POST['prompt_id'] ?? null;
            if (!is_string($id)) throw new InvalidArgumentException('Выберите профиль.');
            sps_ai_prompt_save($id,$_POST['extra'] ?? null,$_POST['revision'] ?? null,$_POST['action']==='prompt-reset');
            header('Location: setting.php?act=ai&prompt_saved=1#ai-prompts',true,303);exit;
        }
        if (($_POST['action'] ?? '')==='save') {
            if (!empty($_POST['api_key']) && !$secureInput) {
                throw new RuntimeException('Для ввода ключа откройте админку по HTTPS.');
            }
            sps_ai_save_settings($_POST);
            header('Location: setting.php?act=ai&saved=1',true,303); exit;
        }
        if (($_POST['action'] ?? '')!=='test') throw new RuntimeException('Неизвестное действие.');
        $c=sps_ai_connection(); session_write_close(); sps_ai_check($c);
        $message='Ключ принят. Модель доступна в списке провайдера.';
    } elseif (isset($_GET['prompt_saved'])) $message='Инструкции промта сохранены.';
    elseif (isset($_GET['saved'])) $message='Настройки сохранены.';
    $c ??= sps_ai_connection();
} catch (Throwable $e) {
    $error=true; $message=($e instanceof RuntimeException || $e instanceof InvalidArgumentException || $e instanceof DomainException) ? $e->getMessage() : 'Не удалось обработать настройки ИИ.';
    try { $c ??= sps_ai_connection(); } catch (Throwable $ignored) {}
}
$h='sps_news_h';
?>
<div class="header"><h1>Подключение ИИ</h1></div>
<div class="menu_page"><a class="link" href="setting.php">Настройки сайта</a></div>
<div class="content">
<?php if ($message!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($message)?></p><?php endif; ?>
<?php if ($c): ?>
<p>Подключение используют редактор статей и подбор новостей из RSS.</p>
<form method="post" action="setting.php?act=ai">
<?=sps_admin_csrf_input()?>
<p><label><input type="checkbox" name="enabled" <?=$c['enabled']?'checked':''?>> Включить ИИ</label></p>
<p>Сервис — <?=$c['deepseek']?'DeepSeek':$h(parse_url($c['url'],PHP_URL_HOST))?></p>
<p><label>Модель
<?php if ($c['deepseek'] && !getenv('SPS_NEWS_AI_MODEL')): ?><select name="model">
<?php foreach(SPS_DEEPSEEK_MODELS as $model): ?><option <?=$c['model']===$model?'selected':''?>><?=$h($model)?></option><?php endforeach; ?>
</select><?php else: ?><?=$h($c['model'])?> (настройка хостинга)<?php endif; ?></label></p>
<p>Ключ — <?=$c['server_key']?'задан на хостинге':($c['key']!==''?'сохранен':'не задан')?></p>
<?php if ($c['deepseek'] && !$c['server_key'] && !$secureInput): ?><p>Для ввода ключа откройте админку по HTTPS.</p><?php endif; ?>
<?php if ($c['deepseek'] && !$c['server_key'] && $secureInput): ?>
<p><label><?=$c['key']!==''?'Заменить ключ':'API-ключ DeepSeek'?> <input type="password" name="api_key" autocomplete="new-password" spellcheck="false"></label></p>
<?php if ($c['key']!==''): ?><p><label><input type="checkbox" name="remove_key"> Удалить сохраненный ключ</label></p><?php endif; ?>
<?php endif; ?>
<button name="action" value="save">Сохранить</button>
</form>
<form method="post" action="setting.php?act=ai"><?=sps_admin_csrf_input()?>
<p><button name="action" value="test">Проверить сохраненное подключение</button></p>
<small>Проверка запрашивает список моделей. Текст статей остается на сайте.</small>
</form>
<?php endif; ?>
<?php require __DIR__.'/prompts-panel.php'; ?>
</div>
