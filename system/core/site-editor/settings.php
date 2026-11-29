<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/model-client.php';
require_once dirname(__DIR__,3).'/system/ai/prompts.php';
$secureInput=sps_admin_transport_allowed(HTTPS,$_SERVER);
$message='';$error=false;$c=null;$profiles=null;
$promptsView=($_GET['view'] ?? '')==='ai_prompts';
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        $action=$_POST['action'] ?? '';
        if (in_array($action,['prompt-save','prompt-reset','language-save'],true)) {
            if (!$promptsView) throw new InvalidArgumentException('Unknown prompt action.');
            $locale=cms_language($_POST['prompt_locale'] ?? null);
            if ($action==='language-save') {
                cms_language_save($_POST['default'] ?? null,$_POST['digest'] ?? null,$_POST['language_revision'] ?? null);
            } else {
                $id=$_POST['prompt_id'] ?? null;
                if (!is_string($id) || !isset(sps_ai_prompt_library()[$id])) throw new InvalidArgumentException('Неизвестный промт.');
                sps_ai_prompt_save($id,$_POST['prompt_text'] ?? null,$_POST['revision'] ?? null,$action==='prompt-reset',$locale,$locale);
            }
            header('Location: core.php?view=ai_prompts&prompt_lang='.rawurlencode($locale).'&prompt_saved=1',true,303);exit;
        }
        if ($promptsView) throw new InvalidArgumentException('Действие доступно во вкладке подключений.');
        if (!$secureInput) throw new RuntimeException('Откройте панель управления по HTTPS.');
        if ($action==='master-save') {
            cms_ai_master_save($_POST);
        } elseif ($action==='primary-save') {
            cms_ai_primary_save($_POST);
        } elseif ($action==='permission-save') {
            cms_ai_permission_save($_POST);
        } elseif (is_string($action) && str_starts_with($action,'profile-')) {
            sps_ai_profile_change($action,$_POST,'sps_ai_check');
        } elseif ($action==='replace') {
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
        header('Location: core.php?view=ai_connections&saved=1#ai-connections',true,303);exit;
    }
    if (isset($_GET['prompt_saved'])) $message=cms_t('j0438');
    elseif (isset($_GET['saved'])) $message='Настройки подключения сохранены.';
    if (!$promptsView) {$profiles=sps_ai_profile_state();$c=$profiles['legacy'];}
} catch(Throwable $e) {
    $error=true;$message=($e instanceof RuntimeException || $e instanceof InvalidArgumentException || $e instanceof DomainException)?$e->getMessage():'Не удалось обработать настройки ИИ.';
    if (!$promptsView) try {$profiles=sps_ai_profile_state();$c=$profiles['legacy'];} catch(Throwable $ignored) {}
}
$h='cms_h';
?>
<div class="content">
<?php if ($message!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($message)?></p><?php endif; ?>
<?php if ($promptsView): require __DIR__.'/prompts-panel.php'; ?>
</div><?php return; endif; ?>
<p>Единая точка управления ИИ. Проверка подключения запрашивает список моделей без передачи материалов. Выберите один основной ИИ и подтвердите все перечисленные задачи ниже либо настройте их по отдельности.</p>
<section id="ai-connections"><h2>Подключенные ИИ</h2>
<p class="comment">Основное подключение может обслуживать все задачи. Каждое разрешение привязывается к явно подтвержденному подключению. При его замене, выключении или удалении запросы останавливаются; автоматического переключения на другой сервис нет.</p>
<?php if ($c && $c['configured']): ?>
<div class="sps-ai-cards"><article class="sps-ai-card">
<div class="sps-ai-card-heading"><h3><?=$c['deepseek']?'DeepSeek':$h(parse_url($c['url'],PHP_URL_HOST))?></h3><span class="sps-ai-state" data-enabled="<?=$c['enabled']?'yes':'no'?>"><?=$c['enabled']?'Включен':'Выключен'?></span></div>
<p>Модель: <strong><?=$h($c['model'])?></strong> · <?=($profiles['active'] ?? 'legacy')==='legacy'?'Основное подключение':'Дополнительное подключение'?></p>
<p><?=$c['verified']?'Подключение проверено':'Подключение сохранено, требуется проверка'?> · <?=$c['server_key']?'ключ задан на хостинге':($c['key']!==''?'ключ сохранен':'локальное подключение без ключа')?></p>
<div class="sps-ai-actions">
<?php if (($profiles['active'] ?? 'legacy')!=='legacy' && $c['ready']): ?><form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?><input type="hidden" name="connection_id" value="legacy"><button name="action" value="profile-select">Сделать основным</button></form><?php endif; ?>
<form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?><input type="hidden" name="enabled" value="<?=$c['enabled']?'0':'1'?>"><button name="action" value="toggle"><?=$c['enabled']?'Выключить':'Включить'?></button></form>
<form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?><button name="action" value="test">Проверить подключение</button></form>
</div>
<?php if ($c['deepseek'] && !$c['server_key'] && $secureInput): ?>
<details><summary>Изменить ключ</summary><form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?>
<label>Новый API-ключ <input type="password" name="api_key" autocomplete="new-password" spellcheck="false" required></label>
<button name="action" value="replace">Проверить и сохранить</button>
</form><p class="comment">При ошибке проверки предыдущий ключ сохраняется.</p></details>
<?php else: ?><p class="comment">Ключ управляется настройками хостинга.</p><?php endif; ?>
<?php if ($c['deepseek'] && !getenv('SPS_NEWS_AI_MODEL') && $secureInput): ?>
<details><summary>Изменить модель</summary><form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?>
<?php if ($c['enabled']): ?><input type="hidden" name="enabled" value="1"><?php endif; ?>
<label>Модель <select name="model"><?php foreach(SPS_DEEPSEEK_MODELS as $model): ?><option <?=$c['model']===$model?'selected':''?>><?=$h($model)?></option><?php endforeach; ?></select></label>
<button name="action" value="connect">Проверить и сохранить</button></form></details>
<?php endif; ?>
<?php if ($c['deepseek'] && !$c['server_key'] && $secureInput): ?><details><summary>Удалить подключение</summary><p>Ключ будет удален, ИИ выключен.</p><form method="post" action="core.php?view=ai_connections"><?=sps_admin_csrf_input()?><button name="action" value="remove" onclick="return confirm('Удалить сохраненный ключ?')">Удалить ключ</button></form></details><?php endif; ?>
</article></div>
<?php endif; ?>
<?php if ($profiles): require __DIR__.'/profiles-panel.php'; endif; ?>
<?php if (!$c || (!$c['configured'] && empty($profiles['profiles']))): ?><p>Нет настроенного подключения.</p><?php endif; ?>
</section>
<?php if ($c && !$c['configured'] && !$c['deepseek']): ?><p class="comment">Чтобы использовать существующий совместимый адрес хостинга, задайте его модель и ключ в конфигурации сервера.</p><?php endif; ?>
<?php require dirname(__DIR__,2).'/ai/permissions-panel.php'; ?>
<p>Редакционные инструкции настраиваются во вкладке «Промты ИИ»; инструкции отбора — в модуле подбора новостей.</p>
</div>
