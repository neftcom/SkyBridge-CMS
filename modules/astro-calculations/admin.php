<?php
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('astro-calculations')) {http_response_code(403);return;}
require_once __DIR__.'/provider.php';
require_once __DIR__.'/facts.php';
require_once __DIR__.'/interpretation-facts.php';
require_once __DIR__.'/charts.php';
require_once __DIR__.'/archive.php';
require_once DR.'/system/core/api.php';
require_once DR.'/system/core/owner.php';
require_once DR.'/system/core/blocks.php';
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$h='cms_h';$t=static fn(string $k): string=>cms_h(cms_mt('astro-calculations',$k,$k));
$url=sps_admin_module_url('astro-calculations');$error='';$notice='';$chart=null;$facts=null;$selected=null;$label='';
$archive=['items'=>[],'number'=>1,'pages'=>1,'total'=>0];
$archiveReady=false;$events=null;$lunar=null;$panchang=null;$months=null;
$input=['profile'=>'jyotish-natal','local_time'=>'','zone'=>'UTC','offset'=>'','latitude'=>'','longitude'=>'','ayanamsa'=>'profile','houses'=>'profile','nodes'=>'profile'];
// Owner ID is derived only from the core authenticated owner session.
$ownerId=static function(PDO $db): int {
    if (!cms_module_owner_session($db)) throw new DomainException('archive_unavailable');
    $owner=cms_owner_row($db);
    if (!$owner) throw new DomainException('archive_unavailable');
    return (int)$owner['id'];
};
$write=static function(callable $fn)use($ownerId): mixed {
    require_once DR.'/system/content-backup.php';
    $gate=sps_backup_lock(false);
    try {
        $db=cms_module_db('astro-calculations');
        return cms_transaction($db,static function(PDO $db)use($fn,$ownerId): mixed {
            if (!Module::enabled('astro-calculations')) throw new DomainException('archive_unavailable');
            return $fn($db,$ownerId($db));
        });
    } finally {fclose($gate);}
};
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    try {
        if (!sps_admin_transport_allowed(HTTPS,$_SERVER)) throw new DomainException('archive_unavailable');
        if (($act??null)==='calculate') {
            foreach($input as $key=>$_) {
                if (!is_string($_POST[$key]??null)||strlen($_POST[$key])>160) throw new VedaAstroInput('invalid_time');
                $input[$key]=$_POST[$key];
            }
            $save=$_POST['save_chart']??'0';
            if (!in_array($save,['0','1'],true)) throw new VedaAstroInput('save_consent_required');
            if ($save==='1') {
                $label=mod_astro_calculations__archive_label($_POST['label']??'');
                if (($_POST['confirm_save']??null)!=='1') throw new VedaAstroInput('save_consent_required');
            }
            mod_astro_calculations__instant($input);mod_astro_calculations__profile($input);
            $calculated=cms_core_api_call('module.astro-calculations.calculate',$input,CmsCoreApiContext::owner(cms_db()),1);
            $facts=mod_astro_calculations__facts($calculated);$chart=$calculated;
            // Do not store anything for the ordinary calculation action.
            if ($save==='1') {
                $saved=$write(static fn(PDO $db,int $actor)=>mod_astro_calculations__archive_save($db,$actor,$calculated,$label,'1'));
                $selected=$saved['record'];$notice=$saved['created']?'chart_saved':'chart_already_saved';
            }
        } elseif (($act??null)==='month_search') {
            $db=cms_db();$actor=$ownerId($db);
            if (!cms_rate_reserve('astro-owner-event-search',(string)$actor,6,60)) throw new VedaAstroUnavailable('event_budget');
            $args=[];foreach(['anchor_utc','ayanamsa'] as $k) {
                if (!is_string($_POST[$k]??null)||strlen($_POST[$k])>128) throw new VedaAstroInput('invalid_event_time');
                $args[$k]=$_POST[$k];
            }
            $months=cms_core_api_call('module.astro-calculations.month_window',$args,CmsCoreApiContext::owner($db),1)['window'];
        } elseif (($act??null)==='panchang_search') {
            $db=cms_db();$actor=$ownerId($db);
            if (!cms_rate_reserve('astro-owner-event-search',(string)$actor,6,60)) throw new VedaAstroUnavailable('event_budget');
            $args=[];foreach(['date','zone','latitude','longitude','ayanamsa','sunrise_convention'] as $k) {
                if (!is_string($_POST[$k]??null)||strlen($_POST[$k])>128) throw new VedaAstroInput('invalid_civil_date');
                $args[$k]=$_POST[$k];
            }
            $panchang=cms_core_api_call('module.astro-calculations.panchang_window',$args,CmsCoreApiContext::owner($db),1)['window'];
        } elseif (in_array($act??null,['transit_search','lunar_search'],true)) {
            $db=cms_db();$actor=$ownerId($db);
            if (!cms_rate_reserve('astro-owner-event-search',(string)$actor,6,60)) throw new VedaAstroUnavailable('event_budget');
            $args=[];foreach(['start_utc','end_utc'] as $k) {
                if (!is_string($_POST[$k]??null)) throw new VedaAstroInput('invalid_event_time');
                $args[$k]=$_POST[$k];
            }
            if ($act==='transit_search') {
                $args+=['chart_id'=>mod_astro_calculations__archive_id($_POST['chart']??null),
                    'revision'=>mod_astro_calculations__archive_revision($_POST['revision']??null),
                    'body'=>$_POST['body']??null,'natal_body'=>$_POST['natal_body']??null,
                    'aspect'=>filter_var($_POST['aspect']??null,FILTER_VALIDATE_INT)];
                if (!is_int($args['aspect'])||!is_string($args['body'])||!is_string($args['natal_body']))
                    throw new VedaAstroInput('invalid_event_target');
                $events=cms_core_api_call('module.astro-calculations.transit_window',$args,CmsCoreApiContext::owner($db),1);
            } else {
                if (!is_string($_POST['ayanamsa']??null)) throw new VedaAstroInput('invalid_profile');
                $args['ayanamsa']=$_POST['ayanamsa'];
                $lunar=cms_core_api_call('module.astro-calculations.lunar_window',$args,CmsCoreApiContext::owner($db),1)['window'];
            }
        } elseif (in_array($act??null,['rename','delete'],true)) {
            $id=mod_astro_calculations__archive_id($_POST['chart']??null);
            $revision=mod_astro_calculations__archive_revision($_POST['revision']??null);
            if ($act==='rename') {
                $label=mod_astro_calculations__archive_label($_POST['label']??null);
                $selected=$write(static function(PDO $db,int $actor)use($id,$revision,$label): array {
                    mod_astro_calculations__archive_rename($db,$actor,$id,$revision,$label);
                    return mod_astro_calculations__archive_read($db,$actor,$id)??throw new DomainException('archive_unavailable');
                });$notice='chart_renamed';
            } else {
                $write(static fn(PDO $db,int $actor)=>mod_astro_calculations__archive_delete($db,$actor,$id,$revision,$_POST['confirm_delete']??null));
                $notice='chart_deleted';
            }
        } else throw new DomainException('archive_unavailable');
    } catch(VedaAstroInput $e) {http_response_code(422);$error=$e->getMessage();}
    catch(DomainException $e) {http_response_code(409);$error='archive_unavailable';}
    catch(VedaAstroUnavailable $e) {http_response_code(503);$error=$e->getMessage();}
    catch(Throwable $e) {http_response_code(503);$error='calculation_failed';error_log('CMS: astro operation unavailable: '.get_class($e));}
}
try {
    $db=cms_db();
    if (cms_module_installed($db,'astro-calculations')) {
        // Old none-storage development receipts are not silently converted.
        if (cms_module_schema_status('astro-calculations',$db)['status']!=='ready')
            throw new VedaAstroUnavailable('archive_schema_unavailable');
        $archiveReady=true;
        $archivePage=filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($archivePage===false) throw new VedaAstroInput('invalid_archive_page');
        $target=(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&isset($_GET['chart']))?mod_astro_calculations__archive_id($_GET['chart']):null;
        [$archive,$read]=cms_transaction($db,static function(PDO $db)use($ownerId,$archivePage,$target): array {
            $actor=$ownerId($db);
            return [mod_astro_calculations__archive_page($db,$actor,$archivePage),
                $target===null?null:mod_astro_calculations__archive_read($db,$actor,$target)];
        });
        if ($target!==null&&$read===null) throw new DomainException('archive_unavailable');
        if ($read!==null) $selected=$read;
    } elseif (isset($_GET['chart'])) throw new DomainException('archive_unavailable');
    if ($selected!==null&&$chart===null) {
        $facts=mod_astro_calculations__facts($selected['chart']);$chart=$selected['chart'];
        $input=array_replace($input,array_intersect_key($chart['input'],$input),[
            'profile'=>$chart['profile']['id'],'ayanamsa'=>$chart['profile']['ayanamsa'],
            'houses'=>$chart['profile']['houses'],'nodes'=>$chart['profile']['nodes']]);
        $label=$selected['label'];
    }
} catch(VedaAstroInput $e) {http_response_code(422);if($error==='')$error=$e->getMessage();}
catch(DomainException $e) {http_response_code(404);if($error==='')$error='archive_unavailable';}
catch(VedaAstroUnavailable $e) {http_response_code(503);if($error==='')$error=$e->getMessage();}
catch(Throwable $e) {http_response_code(503);if($error==='')$error='archive_unavailable';error_log('CMS: astro archive unavailable: '.get_class($e));}
$select=static function(string $name,array $values)use($t,$h,$input): void {
    echo '<label>'.$t($name).'<select name="'.$h($name).'">';
    foreach($values as $v) echo '<option value="'.$h($v).'" '.($input[$name]===$v?'selected':'').'>'.$t('choice_'.$v).'</option>';
    echo '</select></label>';
};
?>
<section class="content">
<h2><?=$t('title')?></h2>
<p><?=$t('qualification')?></p>
<?php if($notice!==''): ?><p role="status"><?=$t($notice)?></p><?php endif; ?>
<p><?=$t(is_dir(mod_astro_calculations__candidate_root())?'engine_present':'engine_missing')?></p>
<?php if($error!==''): ?><p role="alert"><?=$t($error)?></p><?php endif; ?>
<form method="post" action="<?=$h($url)?>" class="core-field-form" autocomplete="off">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="calculate">
<?php $select('profile',array_keys(mod_astro_calculations__profiles())); ?>
<label><?=$t('local_time')?><input name="local_time" type="datetime-local" step="1" value="<?=$h($input['local_time'])?>" required></label>
<label><?=$t('zone')?><input name="zone" value="<?=$h($input['zone'])?>" placeholder="Europe/Amsterdam" required></label>
<label><?=$t('offset')?><input name="offset" value="<?=$h($input['offset'])?>" placeholder="+02:00"></label>
<label><?=$t('latitude')?><input name="latitude" inputmode="decimal" value="<?=$h($input['latitude'])?>" placeholder="52.370216" required></label>
<label><?=$t('longitude')?><input name="longitude" inputmode="decimal" value="<?=$h($input['longitude'])?>" placeholder="4.895168" required></label>
<?php $select('ayanamsa',['profile','none','lahiri','raman','krishnamurti']);$select('houses',['profile','whole-sign','equal','regiomontanus','placidus']);$select('nodes',['profile','mean','true']); ?>
<fieldset><legend><?=$t('archive_save_options')?></legend>
<label><?=$t('archive_label')?><input name="label" maxlength="256" value="<?=$h($label)?>" placeholder="<?=$t('label_example')?>"></label>
<label><input type="checkbox" name="confirm_save" value="1"> <?=$t('save_privacy')?></label>
<button name="save_chart" value="0" type="submit"><?=$t('calculate')?></button>
<button name="save_chart" value="1" type="submit"><?=$t('calculate_save')?></button>
</fieldset>
</form>
<?php require DR.'/templates/admin/modules/astro-calculations/archive.php'; ?>
<?php require DR.'/templates/admin/modules/astro-calculations/events.php'; ?>
<?php require DR.'/templates/admin/modules/astro-calculations/panchang.php'; ?>
<?php require DR.'/templates/admin/modules/astro-calculations/months.php'; ?>
<?php if($chart!==null): ?>
<?php require DR.'/templates/base-minimal/modules/astro-calculations/visualizations.php'; ?>
<details><summary><?=$t('copy_interpretation_facts')?></summary><p><?=$t('facts_privacy')?></p><textarea rows="8" readonly aria-label="<?=$t('copy_interpretation_facts')?>"><?=$h(json_encode(mod_astro_calculations__interpretation_facts($chart),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea></details>
<details><summary><?=$t('receipt')?></summary><pre><?=cms_h(json_encode($chart,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES))?></pre></details>
<?php endif; ?>
</section>
