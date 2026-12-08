<?php
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('astro-calendar')) {http_response_code(403);return;}
require_once __DIR__.'/model.php';
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$t=static fn(string $k): string=>cms_h(cms_mt('astro-calendar',$k,$k));$h='cms_h';
$url=sps_admin_module_url('astro-calendar');$error='';$result=null;$raw='';$zone='UTC';$panchang=null;$dayRaw='';$month=null;$monthRaw='';$monthZone='UTC';
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    try {
        $db=cms_db();
        if (!sps_admin_transport_allowed(HTTPS,$_SERVER)||!cms_module_owner_session($db)||!in_array($act??null,['render','render_panchang','render_month'],true)) throw new DomainException('Denied.');
        if ($act==='render_month') {
            $monthRaw=$_POST['month_json']??null;$monthZone=$_POST['month_zone']??null;
            if (!is_string($monthRaw)||strlen($monthRaw)>65536||!is_string($monthZone)) mod_astro_calendar__reject('invalid_month_window');
            try {$window=json_decode($monthRaw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){mod_astro_calendar__reject('invalid_month_window');}
            if (!is_array($window)) mod_astro_calendar__reject('invalid_month_window');
            $month=cms_core_api_call('module.astro-calendar.render_month',['window'=>$window,'zone'=>$monthZone],CmsCoreApiContext::owner($db),1);
        } elseif ($act==='render_panchang') {
            $dayRaw=$_POST['day_json']??null;
            if (!is_string($dayRaw)||strlen($dayRaw)>262144) mod_astro_calendar__reject('invalid_window');
            try {$window=json_decode($dayRaw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){mod_astro_calendar__reject('invalid_window');}
            if (!is_array($window)) mod_astro_calendar__reject('invalid_window');
            $panchang=cms_core_api_call('module.astro-calendar.render_panchang',['window'=>$window],CmsCoreApiContext::owner($db),1);
        } else {
        $raw=$_POST['window_json']??null;$zone=$_POST['zone']??null;
        if (!is_string($raw)||strlen($raw)>131072||!is_string($zone)) mod_astro_calendar__reject('invalid_window');
        try {$window=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){mod_astro_calendar__reject('invalid_window');}
        if (!is_array($window)) mod_astro_calendar__reject('invalid_window');
        $result=cms_core_api_call('module.astro-calendar.render_window',['window'=>$window,'zone'=>$zone],CmsCoreApiContext::owner($db),1);
        }
    } catch(AstroCalendarInput $e) {$error=$e->getMessage();http_response_code(422);}
    catch(Throwable $e) {$error='unavailable';http_response_code(503);error_log('CMS: calendar unavailable: '.get_class($e));}
}
if (!is_string($raw)||strlen($raw)>131072) $raw='';
if (!is_string($dayRaw)||strlen($dayRaw)>262144) $dayRaw='';
if (!is_string($monthRaw)||strlen($monthRaw)>65536) $monthRaw='';
if (!is_string($monthZone)||strlen($monthZone)>128) $monthZone='';
if (!is_string($zone)||strlen($zone)>128) $zone='';
$local=static function(array $v)use($h,$t): string {
    return $h($v['date'].' '.$v['time'].' '.$v['offset']).' · '.$t('weekday_'.$v['weekday']);
};
$name=static fn(array $r): string=>($r['paksha']!==''?$t($r['paksha']).' ':'').$h($r['name']);
?>
<section class="content">
<h2><?=$t('title')?></h2><p><?=$t('help')?></p>
<?php if($error!==''): ?><p role="alert"><?=$t($error)?></p><?php endif; ?>
<form method="post" action="<?=$h($url)?>" class="core-field-form" autocomplete="off"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="render">
<label><?=$t('zone')?><input name="zone" value="<?=$h($zone)?>" placeholder="Asia/Kolkata" required></label>
<label><?=$t('window_json')?><textarea name="window_json" rows="12" required><?=$h($raw)?></textarea></label>
<button><?=$t('render')?></button></form>
<?php if($result!==null): ?>
<p><?=$t('manual_provenance')?> · <?=$h($result['ayanamsa'])?> · <?=$h($result['zone'])?> · <?=$t('civil_only')?></p>
<p><?=$local($result['start_local'])?> — <?=$local($result['end_local'])?></p>
<h3><?=$t('initial')?></h3><table><thead><tr><th><?=$t('quantity')?></th><th><?=$t('name')?></th><th><?=$t('index')?></th></tr></thead><tbody>
<?php foreach($result['initial'] as $r): ?><tr><th scope="row"><?=$t(str_replace('-','_',$r['kind']))?></th><td><?=$name($r)?></td><td><?=$h($r['index'])?></td></tr><?php endforeach; ?>
</tbody></table>
<h3><?=$t('transitions')?></h3>
<?php if(!$result['events']): ?><p><?=$t('empty')?></p><?php else: ?>
<table><thead><tr><th><?=$t('quantity')?></th><th><?=$t('name')?></th><th><?=$t('lower_bound')?></th><th><?=$t('upper_bound')?></th></tr></thead><tbody>
<?php foreach($result['events'] as $r): ?><tr><th scope="row"><?=$t(str_replace('-','_',$r['kind']))?></th><td><?=$name($r)?> · <?=$h($r['index'])?></td><td><?=$local($r['from_local'])?><small> · <?=$h($r['from_utc'])?></small></td><td><?=$local($r['to_local'])?><small> · <?=$h($r['to_utc'])?></small></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<details><summary><?=$t('receipt')?></summary><textarea rows="12" readonly aria-label="<?=$t('receipt')?>"><?=$h(json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea></details>
<?php endif; ?>
<?php require DR.'/templates/admin/modules/astro-calendar/panchang.php'; ?>
<?php require DR.'/templates/admin/modules/astro-calendar/months.php'; ?>
</section>
