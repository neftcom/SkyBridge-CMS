<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/module-health.php';
require_once DR.'/system/admin-navigation.php';
require_once DR.'/system/admin-module-list.php';
$registry=Module::registry();
$notice='';$zipReview=null;$pendingPackages=[];
$method=$_SERVER['REQUEST_METHOD']??'GET';
if ($method==='POST'&&$act==='recover_zip') {
    sps_admin_post();
    try {
        if (!HTTPS||cms_primary_origin()!==cms_current_origin()) {http_response_code(403);exit;}
        require_once DR.'/system/core/module-attach.php';
        $id=$_POST['module']??null;
        if (!is_string($id)||!in_array($id,cms_module_zip_pending_ids(),true)) throw new DomainException(cms_t('mt_stale'));
        cms_module_zip_recover_locked(cms_db(),$id);
        unset($_SESSION['module_zip_offer']);
        header('Location: modules.php?group=diagnostics',true,303);exit;
    } catch(Throwable $failure) {http_response_code(503);$notice=cms_t('unavailable');}
    $act='index';$_GET['group']='diagnostics';
} elseif ($method==='POST'&&in_array($act,['inspect_zip','attach_zip'],true)) {
    sps_admin_post();
    try {
        $file=$_FILES['package']??null;
        if (!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))
            throw new InvalidArgumentException(cms_t('mt_upload_error'));
        require_once DR.'/system/core/module-attach.php';
        if ($act==='inspect_zip') {
            unset($_SESSION['module_zip_offer']);
            $zipReview=cms_module_zip_review(cms_db(),$file['tmp_name'],$registry);
            if (cms_module_zip_trusted($zipReview)) $_SESSION['module_zip_offer']=cms_module_zip_offer($zipReview);
        } else {
            if (!HTTPS||cms_primary_origin()!==cms_current_origin()) {http_response_code(403);exit;}
            $offer=$_SESSION['module_zip_offer']??null;
            if (!is_array($offer)||($offer['sha256']??null)!==($_POST['sha256']??'')) throw new DomainException(cms_t('mt_stale'));
            $receipt=cms_module_zip_attach(cms_db(),$file['tmp_name'],$offer);
            unset($_SESSION['module_zip_offer']);
            System::notification(cms_t('module_zip_attached').' '.$receipt['id'].' '.$receipt['version'].' · '.$receipt['transaction']);
            header('Location: modules.php?act=info&module='.rawurlencode($receipt['id']),true,303);exit;
        }
    } catch (DomainException|InvalidArgumentException $failure) {
        http_response_code(422);$notice=$failure->getMessage();
    } catch (Throwable $failure) {
        http_response_code(503);$notice=cms_t('unavailable');
    }
    $act='index';$_GET['group']='diagnostics';
} elseif ($method==='POST'&&in_array($act,['switch','schema','remove'],true)) {
    sps_admin_post();
    try {
        $target=$_POST['module']??null;
        $def=is_string($target)?($registry[$target]??null):null;
        if (!$def||!empty($def['core'])||!empty($def['internal'])) throw new InvalidArgumentException(cms_t('module_remove_unavailable'));
        $row=sps_module_health_report()['modules'][$target];
        $next=$_POST['enable']??null;
        if ($act==='switch'&&!in_array($next,['0','1'],true)) throw new InvalidArgumentException(cms_t('block_error'));
        if (($act==='schema'||$next==='1')&&(!$row['installed']||$row['missing']||$row['extensions']))
            throw new DomainException(cms_t($row['extensions']?'module_environment':'module_incomplete'));
        if($act==='remove') {
            if(($_POST['confirm']??null)!=='1')throw new DomainException(cms_t('module_remove_confirm'));
            if(!Module::removePackage($target))throw new DomainException(cms_t('module_remove_host').' modules/'.$target.'/');
            System::notification(cms_t('module_removed').' '.$target);
            $href=sps_admin_module_return_url($_POST,sps_admin_module_groups(),sps_admin_module_group_for($target,$registry));
        } elseif ($act==='schema') {
            Module::prepareSchema($target);
            System::notification('Подготовлена схема '.$target);
            $href='modules.php?act=info&module='.rawurlencode($target);
        } else {
            Module::setEnabled($target,$next==='1',$next==='0');
            System::notification(cms_t($next==='1'?'module_ready':'module_off').' '.$target);
            $href=sps_admin_module_return_url($_POST,sps_admin_module_groups(),sps_admin_module_group_for($target,$registry));
        }
        header('Location: '.$href,true,303);exit;
    } catch(Throwable $failure) {
        http_response_code(409);
        $notice=$failure instanceof InvalidArgumentException||$failure instanceof DomainException||
            ($failure instanceof RuntimeException&&!($failure instanceof PDOException))?$failure->getMessage():'Состояние не изменено.';
        $act='index';
        if(is_string($_POST['return_group']??null))$_GET['group']=$_POST['return_group'];
        if(is_string($_POST['return_state']??null))$_GET['state']=$_POST['return_state'];
        if(is_string($_POST['return_q']??null))$_GET['q']=$_POST['return_q'];
        if(is_string($_POST['return_p']??null))$_GET['p']=$_POST['return_p'];
    }
} elseif (!in_array($act,['index','info'],true)||!in_array($method,['GET','HEAD'],true)) {http_response_code(405);exit;}
$id=$_GET['module']??null;
if ($act==='info'&&(!is_string($id)||!isset($registry[$id])||!empty($registry[$id]['core']))) {http_response_code(404);exit;}
$groups=sps_admin_module_groups();
$group=sps_admin_module_list_group($_GET['group']??null,$groups);
$checkingZip=$act==='index'&&$group==='diagnostics';
if ($checkingZip) {
    require_once DR.'/system/core/package-catalog.php';
    $packageCatalog=cms_package_catalog_model('modules',array_column(cms_module_discovery()['packages'],'version','id'),
        CMS_MODULE_API,$method==='GET'&&($_GET['catalog']??null)==='1');
}
if ($checkingZip) {
    require_once DR.'/system/core/module-attach.php';
    try {$pendingPackages=cms_module_zip_pending_ids();}
    catch(Throwable $failure) {$notice=cms_t('unavailable');}
}
$report=$checkingZip?['registry_errors'=>sps_module_registry_errors($registry)]:sps_module_health_report();
$labels=$checkingZip?[]:sps_module_health_labels();
$filter=$_GET['state']??'all';
if (!in_array($filter,['all','ready','off','problem'],true)) $filter='all';
$query=is_string($_GET['q']??null)?trim($_GET['q']):'';
$page=max(1,filter_var($_GET['p']??1,FILTER_VALIDATE_INT)?:1);
$connections=[];
if ($act==='index'&&$group!=='diagnostics') {
    $rows=$report['modules'];
    require_once DR.'/system/admin-module-connections.php';
    foreach(sps_module_connections($report) as $service) $connections[$service['module']][]=$service;
    if(isset($rows['site-editor'])) $rows['site-editor']['internal']=false;
    $modulePage=sps_admin_module_list_page($rows,$group,$filter,$query,$page);
}
require DR.'/templates/admin/start.php';
?>
<section class="content">
<?php if($notice!==''): ?><p role="alert"><?=cms_h($notice)?></p><?php endif; ?>
<?php if($act==='info'):
    $def=$registry[$id];$row=$report['modules'][$id];
    $schemaModel=$row['schema'];
    if ($schemaModel['status']!=='error'&&$schemaModel['target']>$schemaModel['installed']) {
        try {$schemaModel['steps']=cms_module_pending_steps(cms_module_package($id),$schemaModel['installed']);}
        catch (Throwable $failure) {$schemaModel['status']='error';}
    }
    $schemaModel['can_prepare']=false; // First activation owns initialization; details are diagnostic.
    $schemaModel['module_id']=$id;$schemaModel['csrf']=$_SESSION['csrf']??'';
    $capabilityModel=$row['capabilities'];
    $facts=['ID'=>$id,cms_t('module_version')=>cms_module_discovery()['packages'][$id]['version']??'—',cms_t('description')=>$def['description']??'',cms_t('status')=>$labels[$row['state']],cms_t('enabled')=>$row['requested']===null?'—':cms_t($row['requested']?'yes':'no')];
?>
<?php if(($_GET['remove']??null)==='1'): ?>
<h2><?=cms_h(cms_t('module_remove_package'))?></h2>
<p><?=cms_h(cms_t('module_remove_preserve'))?></p>
<?php $removal=cms_module_removal_state($id,$registry,$row,null,array_column($report['modules'],'requested','id'));$returnUrl=sps_admin_module_return_url($_GET,$groups,sps_admin_module_group_for($id,$registry)); ?>
<?php if($removal==='ready'): ?><form method="post" action="modules.php"><?=sps_admin_csrf_input()?><input type="hidden" name="act" value="remove"><input type="hidden" name="module" value="<?=cms_h($id)?>"><?php foreach(['return_group','return_state','return_q','return_p'] as $name): if(is_string($_GET[$name]??null)): ?><input type="hidden" name="<?=$name?>" value="<?=cms_h($_GET[$name])?>"><?php endif; endforeach; ?><label class="core-inline"><input type="checkbox" name="confirm" value="1" required><?=cms_h(cms_t('module_remove_confirm'))?></label><button type="submit"<?=cms_admin_icon_control('trash',cms_t('module_remove_package'))?>><?=cms_admin_icon('trash')?></button></form>
<?php else: ?><p role="status"><?=cms_h(cms_t($removal))?></p><?php if($removal==='module_remove_host'): ?><p><code><?=cms_h('modules/'.$id.'/')?></code></p><?php endif; endif; ?>
<p><a href="<?=cms_h($returnUrl)?>"<?=cms_admin_icon_control('back',cms_t('previous'))?>><?=cms_admin_icon('back')?></a></p>
<?php else: ?>
<dl class="module-info"><?php foreach($facts as $label=>$value): ?><dt><?=cms_h($label)?></dt><dd><?=cms_h($value)?></dd><?php endforeach; ?></dl>
<?php foreach(['needs'=>'module_needs','used_by'=>'module_used_by'] as $field=>$label):
    $peers=$field==='needs'?array_keys($row[$field]):$row[$field];if(!$peers)continue; ?>
<h3><?=cms_h(cms_t($label))?></h3><ul><?php foreach($peers as $peer): ?><li>
<?php if(isset($registry[$peer])): ?><a href="<?=cms_h(!empty($registry[$peer]['core'])?'core.php?view=services':'modules.php?act=info&module='.rawurlencode($peer))?>"><?=cms_h($registry[$peer]['title'])?></a><?php else: ?><code><?=cms_h($peer)?></code><?php endif; ?>
 · <?=cms_h($labels[$report['modules'][$peer]['state']??'missing'])?></li><?php endforeach; ?></ul><?php endforeach; ?>
<?php if(!empty($row['dependency_error'])): ?><p role="alert"><?=cms_h(cms_t('module_registry_errors'))?></p><?php endif; ?>
<details class="module-nav-details"><summary><?=cms_h(cms_t('module_db_schema'))?></summary><?php require DR.'/templates/admin/components/module-schema.php'; ?></details>
<?php if(!empty($capabilityModel)||!empty($def['uses'])): ?><details class="module-nav-details"><summary><?=cms_h(cms_t('module_capabilities'))?></summary><?php require DR.'/templates/admin/components/module-capabilities.php'; ?></details><?php endif; ?>
<details class="module-nav-details" <?=sps_module_health_problem($row)?'open':''?>><summary><?=cms_h(cms_t('settings_check'))?></summary>
<?php if(!$row['installed']): ?><p><?=cms_h(cms_t('module_missing'))?></p><?php endif; ?>
<?php if($row['missing']): ?><details open><summary><?=cms_h(cms_t('module_incomplete'))?>: <?=count($row['missing'])?></summary><ul><?php foreach($row['missing'] as $path): ?><li><code><?=cms_h($path)?></code></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if($row['extensions']): ?><p role="alert"><?=cms_h(cms_t('module_degraded'))?>: <?=cms_h(implode(', ',$row['extensions']))?></p><?php endif; ?>
<p class="comment"><?=cms_h(cms_t('module_diagnostics_local'))?></p></details>
<?php if($theme=$def['theme']??null): ?><p>Шаблон: <code><?=cms_h($theme['directory'])?></code></p><p>Макеты: обычная страница<?=empty($theme['layouts'])?'':', '.cms_h(implode(', ',$theme['layouts']))?>.</p><?php endif; ?>
<?php if(!empty($def['relations'])): ?><details class="module-nav-details"><summary><?=cms_h(cms_t('module_relations'))?></summary><table class="tables"><thead><tr><th><?=cms_h(cms_t('name'))?></th><th><?=cms_h(cms_t('description'))?></th><th><?=cms_h(cms_t('status'))?></th></tr></thead><tbody>
<?php foreach($def['relations'] as $peer=>$purpose): if(!isset($report['modules'][$peer])) continue;$related=$report['modules'][$peer];$href=!empty($registry[$peer]['core'])?'core.php?view=services':'modules.php?act=info&module='.rawurlencode($peer); ?>
<tr><td><a href="<?=cms_h($href)?>"><?=cms_h($related['title'])?></a></td><td><?=cms_h($purpose)?></td><td><?=cms_h($labels[$related['state']])?></td></tr>
<?php endforeach; ?></tbody></table><p><?=cms_h(cms_t('module_relations_help'))?></p></details><?php endif; ?>
<?php if(!$row['optional']): ?><p><?=cms_h(cms_t('module_required'))?></p><?php endif; ?>
<?php endif; elseif($group==='diagnostics'): ?>
<?php require DR.'/templates/admin/components/package-catalog.php'; ?>
<?php if($report['registry_errors']): ?><details open><summary><?=cms_h(cms_t('module_registry_errors'))?>: <?=count($report['registry_errors'])?></summary><ul><?php foreach($report['registry_errors'] as $problem): ?><li><?=cms_h($problem)?></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if($pendingPackages): ?><h3><?=cms_h(cms_t('module_zip_recovery'))?></h3><?php foreach($pendingPackages as $pendingId): ?>
<form method="post" action="modules.php?group=diagnostics">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="recover_zip"><input type="hidden" name="module" value="<?=cms_h($pendingId)?>">
<code><?=cms_h($pendingId)?></code> <button><?=cms_h(cms_t('module_zip_recovery'))?></button></form><?php endforeach; endif; ?>
<p><?=cms_h(cms_t('module_zip_help'))?></p><form method="post" enctype="multipart/form-data" action="modules.php?group=diagnostics">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="inspect_zip">
<label>ZIP <input type="file" name="package" accept=".zip,application/zip" required></label>
<button><?=cms_h(cms_t('module_zip_review'))?></button></form>
<?php if($zipReview): ?><h3><?=cms_h($zipReview['id'])?></h3>
<dl class="module-info"><?php foreach([cms_t('module_version')=>($zipReview['current']??'—').' → '.$zipReview['version'],
    'API'=>$zipReview['api'],cms_t('module_db_schema')=>$zipReview['installed'].' → '.$zipReview['schema'],
    cms_t('module_needs')=>implode(', ',$zipReview['requires'])?:'—','SHA-256'=>$zipReview['sha256'],cms_t('module_zip_steps')=>implode(', ',array_keys($zipReview['migrations']))?:'—'] as $label=>$value): ?>
<dt><?=cms_h($label)?></dt><dd style="overflow-wrap:anywhere"><?=cms_h($value)?></dd><?php endforeach; ?></dl>
<details><summary><?=cms_h(cms_t('files'))?> (<?=count($zipReview['files'])?>)</summary><ul><?php foreach($zipReview['files'] as $name=>$size): ?>
<li><code><?=cms_h($name)?></code> · <?=cms_h($size)?> B</li><?php endforeach; ?></ul></details>
<?php if (!empty($_SESSION['module_zip_offer'])): ?><form method="post" enctype="multipart/form-data" action="modules.php?group=diagnostics">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="attach_zip"><input type="hidden" name="sha256" value="<?=cms_h($zipReview['sha256'])?>">
<label><?=cms_h(cms_t('module_zip_reselect'))?> <input type="file" name="package" accept=".zip,application/zip" required></label>
<button><?=cms_h(cms_t('module_zip_attach'))?></button></form>
<?php else: ?><p role="status"><?=cms_h(cms_t('module_zip_untrusted'))?></p><?php endif; endif; ?>
<?php else: require DR.'/templates/admin/components/module-list.php'; ?>
<?php endif; ?>
</section>
<?php require DR.'/templates/admin/end.php';
