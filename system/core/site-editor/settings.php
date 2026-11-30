<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403);exit;}
require_once dirname(__DIR__,2).'/ai/client.php';
require_once dirname(__DIR__,3).'/system/ai/prompts.php';
$secureInput=sps_admin_transport_allowed(HTTPS,$_SERVER);
$message='';$error=false;$profiles=null;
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
        }
        else throw new RuntimeException('Неизвестное действие.');
        header('Location: core.php?view=ai_connections&saved=1#ai-connections',true,303);exit;
    }
    if (isset($_GET['prompt_saved'])) $message=cms_t('j0438');
    elseif (isset($_GET['saved'])) $message='Настройки подключения сохранены.';
    if (!$promptsView) $profiles=sps_ai_profile_state();
} catch(Throwable $e) {
    $error=true;$message=($e instanceof RuntimeException || $e instanceof InvalidArgumentException || $e instanceof DomainException)?$e->getMessage():'Не удалось обработать настройки ИИ.';
    if (!$promptsView) try {$profiles=sps_ai_profile_state();} catch(Throwable $ignored) {}
}
$h='cms_h';
?>
<div class="content">
<?php if ($message!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($message)?></p><?php endif; ?>
<?php if ($promptsView): require __DIR__.'/prompts-panel.php'; ?>
</div><?php return; endif; ?>
<p>Единая точка управления ИИ. Проверка подключения запрашивает список моделей без передачи материалов. Выберите один основной ИИ и подтвердите поддерживаемые задачи ниже либо настройте их по отдельности.</p>
<section id="ai-connections"><h2>Подключенные ИИ</h2>
<p class="comment">Основное подключение может обслуживать задачи, поддерживаемые его адаптером. Каждое разрешение привязывается к явно подтвержденному подключению. При его замене, выключении или удалении запросы останавливаются; автоматического переключения на другой сервис нет.</p>
<?php if ($profiles): require __DIR__.'/profiles-panel.php'; endif; ?>
<?php if (empty($profiles['profiles'])): ?><p>Нет настроенного подключения.</p><?php endif; ?>
</section>
<?php require dirname(__DIR__,2).'/ai/permissions-panel.php'; ?>
<p>Редакционные инструкции настраиваются во вкладке «Промты ИИ»; инструкции отбора — в модуле подбора новостей.</p>
</div>
