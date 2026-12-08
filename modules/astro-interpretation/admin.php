<?php
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('astro-interpretation')) {http_response_code(403);return;}
require_once __DIR__.'/store.php';
require_once __DIR__.'/explain.php';
require_once DR.'/system/core/owner.php';
require_once DR.'/system/core/blocks.php';
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
$t=static fn(string $k)=>cms_h(cms_mt('astro-interpretation',$k,$k));$h='cms_h';
$url=sps_admin_module_url('astro-interpretation');$link=static fn(array $p)=>$url.'&'.http_build_query($p,'','&',PHP_QUERY_RFC3986);
$notice='';$error='';$result=null;$draft=null;$selected=null;$factsText='';$ruleText='';$setKey='';$version=0;
$slice=['items'=>[],'pages'=>1,'number'=>1,'total'=>0];
$guard=static function(PDO $db): void {
    if (!cms_module_owner_session($db)||!Module::enabled('astro-interpretation')) throw new AstroRulesUnavailable('ruleset_unavailable');
};
try {
    if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        sps_admin_post();$db=cms_db();$guard($db);
        if (!sps_admin_transport_allowed(HTTPS,$_SERVER)) throw new AstroRulesUnavailable('ruleset_unavailable');
        $setKey=mod_astro_interpretation__key($_POST['set_key']??null);
        $version=mod_astro_interpretation__post_int($_POST['version']??0,$act==='create'?0:1);
        if (in_array($act,['create','approve','withdraw'],true)) {
            require_once DR.'/system/content-backup.php';$gate=sps_backup_lock(false);
            try {
                $db=cms_module_db('astro-interpretation');
                $version=cms_transaction($db,static function(PDO $db)use($guard,$act,$setKey,$version): int {
                    $guard($db);
                    if ($act==='create') return mod_astro_interpretation__create($db,$setKey,$version,
                        mod_astro_interpretation__json($_POST['rules_json']??null,524288));
                    mod_astro_interpretation__review($db,$setKey,$version,mod_astro_interpretation__post_int($_POST['review_revision']??null,1),
                        $act,$_POST['confirm_review']??null);
                    return $version;
                });
            } finally {fclose($gate);}
            $notice='saved';
        } elseif (in_array($act,['evaluate','explain'],true)) {
            if (!cms_module_installed($db,'astro-interpretation')) throw new AstroRulesUnavailable('ruleset_unavailable');
            $factsText=$_POST['facts_json']??'';
            $facts=mod_astro_interpretation__json($factsText,65536);
            if (($_POST['confirm_input']??null)!=='1') mod_astro_interpretation__fail('input_consent');
            $result=cms_transaction($db,static function(PDO $db)use($guard,$setKey,$version,$facts): array {
                $guard($db);return mod_astro_interpretation__evaluate_approved($db,$setKey,$version,$facts);
            });
            if ($act==='explain') {
                if (($_POST['confirm_ai']??null)!=='1') mod_astro_interpretation__fail('ai_consent');
                $owner=cms_owner_row($db);
                if (!$owner||!cms_rate_reserve('astro-interpretation-ai',(string)$owner['id'],3,60)) throw new AstroRulesUnavailable('ai_budget');
                $stamp=cms_ai_permission_stamp('astro-interpretation','explain-reviewed');
                $language=cms_ui_locale();
                $before=$result;
                $draft=mod_astro_interpretation__explain($result,$language,$stamp);
                $guard($db);
                $current=cms_transaction($db,static fn(PDO $db)=>mod_astro_interpretation__evaluate_approved($db,$setKey,$version,$facts));
                if ($current!==$before) {$draft=null;$result=null;throw new AstroRulesUnavailable('ruleset_changed');}
                cms_ai_assert_stamp('astro-interpretation','explain-reviewed',$stamp);
            }
        } else mod_astro_interpretation__fail('invalid_rule_value');
    } else {
        $setKey=isset($_GET['set'])?mod_astro_interpretation__key($_GET['set']):'';
        $version=mod_astro_interpretation__post_int($_GET['version']??0,0);
    }
} catch(AstroRulesInput|AstroRulesUnavailable $e) {$draft=null;$result=null;$error=$e->getMessage();http_response_code(422);}
catch(Throwable $e) {$draft=null;$result=null;$error='unavailable';http_response_code(503);error_log('CMS: interpretation unavailable: '.get_class($e));}
try {
    $db=cms_db();$guard($db);
    if (cms_module_installed($db,'astro-interpretation')) {
        [$slice,$selected]=cms_transaction($db,static function(PDO $db)use($setKey,$version): array {
            return [mod_astro_interpretation__page($db,mod_astro_interpretation__post_int($_GET['p']??1,1)),
                $setKey!==''&&$version>0?mod_astro_interpretation__read($db,$setKey,$version):null];
        });
        if ($selected!==null) $ruleText=json_encode($selected['set'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
    }
} catch(Throwable $e) {if($error==='')$error='unavailable';}
if (!is_string($factsText)||strlen($factsText)>65536) $factsText='';
?>
<section class="content">
<h2><?=$t('title')?></h2><p><?=$t('help')?></p>
<?php if($notice!==''): ?><p role="status"><?=$t($notice)?></p><?php endif; ?>
<?php if($error!==''): ?><p role="alert"><?=$t($error)?></p><?php endif; ?>
<h3><?=$t('sets')?></h3>
<?php if(!$slice['items']): ?><p><?=$t('empty')?></p><?php else: ?>
<table><thead><tr><th><?=$t('set_key')?></th><th><?=$t('version')?></th><th><?=$t('profile')?></th><th><?=$t('state')?></th></tr></thead><tbody>
<?php foreach($slice['items'] as $r): ?><tr><th scope="row"><a href="<?=$h($link(['set'=>$r['set_key'],'version'=>$r['version']]))?>"><?=$h($r['set_key'])?> · <?=$h($r['title'])?></a></th><td><?=$h($r['version'])?></td><td><?=$h($r['profile'])?></td><td><?=$t('state_'.$r['state'])?></td></tr><?php endforeach; ?>
</tbody></table>
<?php if($slice['pages']>1): ?><nav><?php foreach(cms_block_page_links($slice['number'],$slice['pages'],static fn(int $p)=>$link(['p'=>$p])) as $n=>$href): ?><a href="<?=$h($href)?>" <?=$n===$slice['number']?'aria-current="page"':''?>><?=$h($n)?></a> <?php endforeach; ?></nav><?php endif; endif; ?>
<?php if($selected!==null): ?>
<h3><?=$h($selected['title'])?> · <?=$h($selected['version'])?> · <?=$t('state_'.$selected['state'])?></h3>
<p>SHA-256: <?=$h($selected['payload_sha256'])?></p>
<?php if($selected['state']!=='withdrawn'): ?>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="<?=$selected['state']==='draft'?'approve':'withdraw'?>">
<input type="hidden" name="set_key" value="<?=$h($selected['set_key'])?>"><input type="hidden" name="version" value="<?=$h($selected['version'])?>">
<input type="hidden" name="review_revision" value="<?=$h($selected['review_revision'])?>">
<label><input name="confirm_review" type="checkbox" value="1" required> <?=$t($selected['state']==='draft'?'approve_confirm':'withdraw_confirm')?></label>
<button><?=$t($selected['state']==='draft'?'approve':'withdraw')?></button>
</form>
<?php endif; endif; ?>
<h3><?=$t('new_version')?></h3><p><?=$t('new_version_help')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="create">
<label><?=$t('set_key')?><input name="set_key" value="<?=$h($setKey)?>" placeholder="jyotish-school-a" maxlength="64" required></label>
<label><?=$t('expected_version')?><input name="version" type="number" min="0" value="<?=$h($version)?>" required></label>
<label><?=$t('rules_json')?><textarea name="rules_json" rows="18" required><?=$h($ruleText)?></textarea></label>
<button><?=$t('create_draft')?></button></form>
<?php if($selected!==null&&$selected['state']==='approved'): ?>
<h3><?=$t('evaluate')?></h3><p><?=$t('manual_input_help')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form" autocomplete="off"><?=sps_admin_csrf_input()?>
<input type="hidden" name="set_key" value="<?=$h($selected['set_key'])?>"><input type="hidden" name="version" value="<?=$h($selected['version'])?>">
<label><?=$t('facts_json')?><textarea name="facts_json" rows="12" required><?=$h($factsText)?></textarea></label>
<label><input name="confirm_input" type="checkbox" value="1" required> <?=$t('input_consent')?></label>
<button name="act" value="evaluate"><?=$t('evaluate')?></button>
<label><input name="confirm_ai" type="checkbox" value="1"> <?=$t('ai_consent')?></label>
<button name="act" value="explain" <?=cms_ai_allowed('astro-interpretation','explain-reviewed')?'':'disabled'?>><?=$t('explain')?></button>
</form><?php endif; ?>
<?php if($result!==null): ?>
<h3><?=$t('results')?></h3><p><?=$t('manual_unverified')?></p>
<p><?=$t('matched')?> <?=$h($result['counts']['matched'])?> · <?=$t('not_matched')?> <?=$h($result['counts']['not_matched'])?> · <?=$t('unknown')?> <?=$h($result['counts']['unknown'])?></p>
<table><thead><tr><th><?=$t('rule')?></th><th><?=$t('state')?></th><th><?=$t('polarity')?></th><th><?=$t('meaning')?></th><th><?=$t('sources')?></th></tr></thead><tbody>
<?php foreach($result['rules'] as $r): ?><tr><th scope="row"><?=$h($r['title'])?></th><td><?=$t($r['state'])?></td><td><?=$t($r['polarity'])?></td><td><?=$h($r['meaning'])?></td><td><?=$h(implode(', ',$r['source_ids']))?></td></tr><?php endforeach; ?>
</tbody></table>
<?php if($result['conflicts']): ?><h4><?=$t('conflict')?></h4><ul><?php foreach($result['conflicts'] as $c): ?><li><?=$h($c['a'].' ↔ '.$c['b'])?> · <?=$t($c['state'])?></li><?php endforeach; ?></ul><?php endif; ?>
<h4><?=$t('sources')?></h4><ul><?php foreach($result['sources'] as $s): ?><li><?=$h($s['id'].' · '.$s['work'].' · '.$s['edition'].' · '.$s['locator'])?><?php if($s['reference_url']!==''): ?> · <?=$h($s['reference_url'])?><?php endif; ?></li><?php endforeach; ?></ul>
<?php if($draft!==null): ?><h3><?=$t('ai_draft')?></h3><p><?=$t('ai_draft_help')?></p><h4><?=$t('synthesis')?></h4><p><?=$h($draft['synthesis']['text'])?> · <?=$h(implode(', ',$draft['synthesis']['source_ids']))?></p><?php foreach($draft['items'] as $r): ?><p><strong><?=$h($r['rule_id'])?></strong> · <?=$h($r['text'])?> · <?=$h(implode(', ',$r['source_ids']))?></p><?php endforeach; endif; ?>
<details><summary><?=$t('receipt')?></summary><pre><?=$h(json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></pre></details>
<?php endif; ?>
</section>
