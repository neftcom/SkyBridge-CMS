<?php
if (($status ?? '')!=='admin' || !defined('DR')) {http_response_code(403);exit;}
require_once dirname(__DIR__,2).'/ai/client.php';
require_once dirname(__DIR__,3).'/system/ai/prompts.php';
$secureInput=sps_admin_transport_allowed(HTTPS,$_SERVER);
$message='';$error=false;$profiles=null;
$view=$_GET['view']??'ai_connections';
$promptsView=$view==='ai_prompts';$permissionsView=$view==='ai_permissions';
$modelsRequest=$view==='ai_connections'&&($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_POST['action']??'')==='profile-models';
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        $action=$_POST['action'] ?? '';
        if (in_array($action,['prompt-save','prompt-reset','language-save'],true)) {
            if (!$promptsView) throw new InvalidArgumentException(cms_t('request_rejected'));
            $locale=cms_language($_POST['prompt_locale'] ?? null);
            if ($action==='language-save') {
                cms_language_save($_POST['default'] ?? null,$_POST['digest'] ?? null,$_POST['language_revision'] ?? null);
            } else {
                $id=$_POST['prompt_id'] ?? null;
                if (!is_string($id) || !isset(sps_ai_prompt_library()[$id])) throw new InvalidArgumentException(cms_t('request_rejected'));
                sps_ai_prompt_save($id,$_POST['prompt_text'] ?? null,$_POST['revision'] ?? null,$action==='prompt-reset',$locale,$locale);
            }
            header('Location: core.php?view=ai_prompts&prompt_lang='.rawurlencode($locale).'&prompt_saved=1',true,303);exit;
        }
        if ($promptsView) throw new InvalidArgumentException(cms_t('request_rejected'));
        if (!$secureInput) throw new RuntimeException(cms_t('https_required'));
        $permissionAction=in_array($action,['master-save','primary-save','permission-save'],true);
        if ($permissionsView!==$permissionAction) throw new DomainException(cms_t('request_rejected'));
        if ($modelsRequest) {
            $candidate=sps_ai_profile_connection(sps_ai_profile_input($_POST,true));
            $models=sps_ai_list_models($candidate);
            header('Cache-Control: private, no-store');header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['models'=>$models],JSON_THROW_ON_ERROR);exit;
        }
        if ($action==='master-save') {
            cms_ai_master_save($_POST);
        } elseif ($action==='primary-save') {
            cms_ai_primary_save($_POST);
        } elseif ($action==='permission-save') {
            cms_ai_permission_save($_POST);
        } elseif (is_string($action) && str_starts_with($action,'profile-')) {
            sps_ai_profile_change($action,$_POST,'sps_ai_check');
        }
        else throw new RuntimeException(cms_t('request_rejected'));
        header('Location: core.php?view='.($permissionsView?'ai_permissions':'ai_connections').'&saved=1',true,303);exit;
    }
    if (isset($_GET['prompt_saved'])) $message=cms_t('j0438');
    elseif (isset($_GET['saved'])) $message=cms_t('ai_saved');
    if (!$promptsView) $profiles=sps_ai_profile_state();
} catch(Throwable $e) {
    if ($modelsRequest) {
        header('Cache-Control: private, no-store');header('Content-Type: application/json; charset=utf-8');
        http_response_code($e instanceof InvalidArgumentException?422:($e instanceof DomainException?403:503));
        echo json_encode(['error'=>cms_t('ai_model_list_failed')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit;
    }
    $error=true;$message=($e instanceof RuntimeException || $e instanceof InvalidArgumentException || $e instanceof DomainException)?$e->getMessage():cms_t('ai_settings_error');
    if (!$promptsView) try {$profiles=sps_ai_profile_state();} catch(Throwable $ignored) {}
}
$h='cms_h';
?>
<div class="content">
<?php if ($message!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($message)?></p><?php endif; ?>
<?php if ($promptsView): require __DIR__.'/prompts-panel.php'; ?>
</div><?php return; endif; ?>
<?php if ($permissionsView): require dirname(__DIR__,2).'/ai/permissions-panel.php'; ?>
</div><?php return; endif; ?>
<section id="ai-connections">
<?php if ($profiles!==null): require __DIR__.'/profiles-panel.php'; else: ?><p role="alert"><?=$h(cms_t('ai_connections_read'))?></p><?php endif; ?>
</section>
</div>
