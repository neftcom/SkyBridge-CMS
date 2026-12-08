<?php
// Owner-only controller, registered by the fixed core administration catalog.
if(($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/system/core/theme-reconfigure.php';
$h='cms_h';$themes=cms_theme_setup_catalogue();
$theme=$_GET['theme']??sps_site_template_current($GLOBALS['Config']->template??'');
if(!is_string($theme)||!isset($themes[$theme])) {http_response_code(404);echo '<p>'.$h(cms_t('unavailable')).'</p>';return;}
$url='core.php?'.http_build_query(['view'=>'theme_manifest','theme'=>$theme]);
$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);
$language=cms_language_settings()['default'];$origin=cms_primary_origin();$db=cms_db();
$error=false;$notice='';$receipt=null;$plan=null;
if(($_SERVER['REQUEST_METHOD']??'')==='POST') {
    sps_admin_post();
    try {
        if(!$secure||($_POST['action']??null)!=='apply'||($_POST['confirm_recipe']??null)!=='1'||
            !is_string($_POST['stamp']??null)||!is_array($_POST['changes']??null))
            throw new InvalidArgumentException('Confirmation required.');
        // Never retain a shared bootstrap barrier when entering the exclusive recipe writer.
        if(isset($contentBackupGate)&&is_resource($contentBackupGate)) {
            fclose($contentBackupGate);$contentBackupGate=null;
        }
        $receipt=cms_theme_reconfigure_apply($db,$theme,$origin,$language,$_POST['stamp'],$_POST['changes']);
        $_SESSION['theme_recipe_receipt']=$receipt;
        header('Location: '.$url,true,303);exit;
    } catch(Throwable $e) {
        $error=true;$notice=cms_t($e instanceof CmsThemeReconfigureBusy?'block_busy':'theme_manifest_rejected');
        error_log('CMS theme recipe application rejected: '.get_class($e));
        http_response_code(409);
    }
} elseif(isset($_SESSION['theme_recipe_receipt'])) {
    $receipt=$_SESSION['theme_recipe_receipt'];unset($_SESSION['theme_recipe_receipt']);
}
try {$plan=cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_review($db,$theme,$origin,$language));}
catch(Throwable $e) {$error=true;$notice=cms_t('theme_manifest_rejected');}
?>
<section class="content">
<p><?=$h(cms_t('theme_manifest_help'))?></p>
<form method="get" action="core.php"><input type="hidden" name="view" value="theme_manifest">
<label><?=$h(cms_t('theme'))?><select name="theme"><?php foreach($themes as $id=>$recipe): ?>
<option value="<?=$h($id)?>" <?=$id===$theme?'selected':''?>><?=$h(cms_tt($id,'title',null,$recipe['product_name']))?></option>
<?php endforeach; ?></select></label><button><?=$h(cms_t('theme_manifest_review'))?></button></form>
<?php if($notice!==''): ?><p role="alert"><?=$h($notice)?></p><?php endif; ?>
<?php if(is_array($receipt)): ?><p role="status"><?=$h(cms_t('saved'))?> · <?=count($receipt['applied'])?> · <?=$h(cms_t('backups'))?>: <code><?=$h($receipt['backup'])?></code></p><?php endif; ?>
<?php if($plan!==null): ?>
<?php if($plan['conflicts']): ?><h3><?=$h(cms_t('theme_manifest_conflicts'))?></h3>
<ul><?php foreach($plan['conflicts'] as $id=>$reason): ?><li><code><?=$h($id)?></code> · <?=$h(cms_t('theme_manifest_conflict_'.$reason))?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if($plan['unchanged']): ?><details><summary><?=$h(cms_t('theme_manifest_unchanged'))?> · <?=count($plan['unchanged'])?></summary><ul><?php foreach($plan['unchanged'] as $id): ?><li><code><?=$h($id)?></code></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if($plan['actions']): ?>
<form method="post" action="<?=$h($url)?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="action" value="apply"><input type="hidden" name="stamp" value="<?=$h($plan['stamp'])?>">
<fieldset><legend><?=$h(cms_t('theme_manifest_changes'))?></legend>
<?php foreach($plan['actions'] as $id=>$action): ?>
<div><label><input type="checkbox" name="changes[]" value="<?=$h($id)?>" <?=$secure?'':'disabled'?>>
<?=$h(cms_t($action['kind']==='setting'?'settings':'theme_manifest_'.$action['kind']))?> · <?php if($action['kind']==='block'): ?><?=$h(cms_core_service_block_label($action['target'],cms_ui_locale()))?> · <?php elseif($action['kind']==='module'): ?><?=$h(cms_mt($action['target'],'title',$action['target']))?> · <?php endif; ?><code><?=$h($action['target'])?></code></label>
<?php if($action['requires']): ?><small><?=$h(cms_t('theme_manifest_dependencies'))?>: <?=$h(implode(', ',$action['requires']))?></small><?php endif; ?>
<?php if($action['kind']==='setting'): ?>
<p><code><?=$h(json_encode($action['before'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?></code> → <code><?=$h(json_encode($action['value'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?></code></p>
<?php endif; ?>
<?php if($action['kind']==='placement'||$action['kind']==='page'): $values=$action['changes']??(['title'=>$action['entry']['title']]+$action['entry']['config']); ?>
<details><summary><?=$h(cms_t('settings'))?></summary><dl><?php foreach($values as $key=>$value): ?>
<dt><code><?=$h($key)?></code></dt><dd><pre><?=$h(json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT))?></pre></dd>
<?php endforeach; ?></dl></details>
<?php endif; ?>
</div>
<?php endforeach; ?>
</fieldset>
<label><input type="checkbox" name="confirm_recipe" value="1" required <?=$secure?'':'disabled'?>> <?=$h(cms_t('theme_manifest_confirm'))?></label>
<button type="submit" <?=$secure?'':'disabled'?>><?=$h(cms_t('theme_manifest_apply'))?></button></form>
<?php else: ?><p><?=$h(cms_t('theme_manifest_no_changes'))?></p><?php endif; ?>
<?php endif; ?>
</section>
