<?php
if(!defined('DR')||($status??'')!=='admin'||!Module::enabled('text-library')) {http_response_code(403);return;}
require_once __DIR__.'/ai.php';
require_once DR.'/system/core/blocks.php';
$tr=static fn(string $k)=>cms_h(cms_mt('text-library',$k));$h='cms_h';$url=sps_admin_module_url('text-library');
$link=static fn(array $p=[])=>$url.($p?'&'.http_build_query($p,'','&',PHP_QUERY_RFC3986):'');
$notice='';$error=false;
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    try {
        if(!sps_admin_transport_allowed(HTTPS,$_SERVER)) throw new DomainException('HTTPS required.');
        require_once DR.'/system/content-backup.php';$lock=sps_backup_lock(false);
        try {
            $db=cms_module_db('text-library');if(!cms_module_owner_session($db)) throw new DomainException('Owner required.');
            if($act==='reindex') {
                require_once DR.'/system/core/db-repair.php';
                $e=mod_text_library__integer($_POST['id']??null,1);$rev=mod_text_library__integer($_POST['revision']??null,1);
                $edition=mod_text_library__row($db,'edition',$e);
                if(!$edition||$edition['state']!=='published'||(int)$edition['revision']!==$rev) throw new DomainException('Published edition changed.');
                $repair=cms_db_repair_projection($db,'text-library','search-reindex',$e,$rev,
                    static fn(PDO $db)=>mod_text_library__index_edition($db,$e,$rev),
                    static fn(PDO $db)=>mod_text_library__index_verify_edition($db,$e,$rev));
                $selection=['work'=>(int)$edition['work_id'],'edition'=>$e];
            } else $selection=cms_transaction($db,static function(PDO $db)use($act): array {
                if(!Module::enabled('text-library')) throw new DomainException('Module unavailable.');
                if($act==='save_work') return ['work'=>mod_text_library__save_work($db,$_POST)];
                if($act==='save_edition') $e=mod_text_library__save_edition($db,$_POST);
                elseif($act==='save_section') {$s=mod_text_library__save_section($db,$_POST);$e=(int)mod_text_library__row($db,'section',$s)['edition_id'];}
                elseif($act==='import_sections') {
                    $e=mod_text_library__integer($_POST['id']??null,1);
                    $json=$_POST['manifest']??null;if(!is_string($json)) throw new InvalidArgumentException('Invalid manifest.');
                    mod_text_library__import_sections($db,$e,mod_text_library__integer($_POST['revision']??null,1),$json);
                } elseif($act==='align') {
                    $s=mod_text_library__integer($_POST['id']??null,1);$r=mod_text_library__integer($_POST['revision']??null,1);
                    mod_text_library__align($db,$s,mod_text_library__integer($_POST['other']??null,1),$r,mod_text_library__integer($_POST['other_revision']??null,1),$_POST['relation']??'');$e=(int)mod_text_library__row($db,'section',$s)['edition_id'];
                } elseif($act==='ai_grant') {
                    $e=mod_text_library__integer($_POST['id']??null,1);
                    $mode=$_POST['mode']??null;$expected=$_POST['expected_generation']??null;if(!is_string($mode)||!is_string($expected)) throw new InvalidArgumentException('Invalid AI rights selection.');
                    mod_text_library__ai_grant($db,$e,mod_text_library__integer($_POST['revision']??null,1),$mode,$_POST['confirm']??null,$expected);
                } elseif(in_array($act,['publish','withdraw'],true)) {
                    $e=mod_text_library__integer($_POST['id']??null,1);$rev=mod_text_library__integer($_POST['revision']??null,1);
                    if($act==='publish') mod_text_library__publish($db,$e,$rev,$_POST['confirm']??null);
                    else mod_text_library__withdraw($db,$e,$rev,$_POST['confirm']??null);
                } else throw new InvalidArgumentException('Unknown library action.');
                return ['work'=>(int)mod_text_library__row($db,'edition',$e)['work_id'],'edition'=>$e]+(isset($s)?['section'=>$s]:[]);
            });
        } finally {fclose($lock);}
        header('Location: '.$link($selection+['saved'=>isset($repair)&&!$repair['receipt']?'unconfirmed':'1']),true,303);exit;
    } catch(Throwable $e) {$error=true;$notice=$tr('failed');http_response_code(409);error_log('CMS: library write rejected: '.get_class($e));}
}
try {
    $db=cms_module_db('text-library');if(!cms_module_owner_session($db)) throw new DomainException('Owner required.');
    $w=mod_text_library__integer($_GET['work']??0);$e=mod_text_library__integer($_GET['edition']??0);$s=mod_text_library__integer($_GET['section']??0);$n=mod_text_library__integer($_GET['p']??1,1);
    [$work,$edition,$section,$slice,$pinned,$aiGrant]=cms_transaction($db,static function(PDO $db)use($w,$e,$s,$n) {
        $work=$w?mod_text_library__row($db,'work',$w):null;$edition=$e?mod_text_library__row($db,'edition',$e):null;$section=$s?mod_text_library__row($db,'section',$s):null;
        if(($w&&!$work)||($e&&(!$work||!$edition||(int)$edition['work_id']!==$w))||($s&&(!$edition||!$section||(int)$section['edition_id']!==$e))) throw new DomainException('Selection unavailable.');
        if($edition) {
            $from=' FROM mod_text_library__sections WHERE edition_id=? AND '.($s?'parent_id=?':'parent_id IS NULL');
            $slice=cms_query_page($db,'SELECT count(*)'.$from,'SELECT id,label,reference,position,revision'.$from.' ORDER BY position,id LIMIT ? OFFSET ?',$s?[$e,$s]:[$e],$n,30);
        }
        elseif($work) {$from=' FROM mod_text_library__editions WHERE work_id=?';$slice=cms_query_page($db,'SELECT count(*)'.$from,'SELECT id,title,kind,state,revision'.$from.' ORDER BY id LIMIT ? OFFSET ?',[$w],$n,30);}
        else {$from=' FROM mod_text_library__works w LEFT JOIN core_content_entries e ON e.entry_id=w.entry_id';$slice=cms_query_page($db,'SELECT count(*)'.$from,'SELECT w.id,coalesce(e.title,\'\') AS title,w.kind,w.revision'.$from.' ORDER BY e.title,w.id LIMIT ? OFFSET ?',[],$n,30);}
        return [$work,$edition,$section,$slice,$section?mod_text_library__owner_files($db,$section):[], $edition?(mod_text_library__ai_grants($db,$w)[$e]??null):null];
    });
} catch(Throwable $e) {http_response_code(404);echo '<p role="alert">'.$tr('unavailable').'</p>';return;}
if(!$error&&($_GET['saved']??null)==='1') $notice=$tr('saved');
if(!$error&&($_GET['saved']??null)==='unconfirmed') {$error=true;$notice=$h(cms_mt('diagnostics','repair_receipt_unconfirmed'));}
$form=static function(string $action,int $id,int $revision)use($h,$url): void {echo '<form method="post" class="core-field-form" action="'.$h($url).'">'.sps_admin_csrf_input().'<input type="hidden" name="act" value="'.$h($action).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="revision" value="'.$revision.'">';};
$input=static function(string $k,array $row,bool $required=false,bool $area=false)use($tr,$h): void {
    echo '<label>'.$tr($k=== 'title'?'edition_title':$k);$v=$row[$k]??'';
    if($area) echo '<textarea name="'.$k.'" rows="4"'.($required?' required':'').'>'.$h($v).'</textarea>';
    else echo '<input name="'.$k.'" value="'.$h($v).'"'.($k==='language'?' list="edition-language-options"':'').($required?' required':'').'>';
    echo '</label>';
};
$select=static function(string $key,array $values,string $current,string $prefix)use($tr,$h): void {echo '<label>'.$tr($key).'<select name="'.$key.'">';foreach($values as $v) echo '<option value="'.$h($v).'"'.($v===$current?' selected':'').'>'.$tr($prefix.$v).'</option>';echo '</select></label>';};
$save=static function(){echo '<button type="submit">'.cms_h(cms_t('save')).'</button></form>';};
$editionFields=static function(array $row)use($input,$select): void {$input('title',$row,true);$input('language',$row+['language'=>'en'],true);$select('kind',mod_text_library__edition_kinds(),$row['kind']??'original','kind_');$input('supersedes',$row+['supersedes'=>0]);foreach(['contributor','bibliography','date_note','source_url','license','attribution','evidence'] as $k)$input($k,$row,$k==='bibliography',in_array($k,['bibliography','attribution','evidence'],true));};
$sectionFields=static function(array $row,int $e,int $ev,int $parent)use($input,$h): void {echo '<input type="hidden" name="edition_id" value="'.$e.'"><input type="hidden" name="edition_revision" value="'.$ev.'">';foreach(['parent_id','position','reference','label','entry_id','entry_revision'] as $k) $input($k,$row+['parent_id'=>$parent,'position'=>1],in_array($k,['parent_id','position','reference','label'],true));};
?>
<section class="content">
<datalist id="edition-language-options">
<?php foreach(cms_ui_languages()+['sa-Deva'=>cms_mt('text-library','lang_sa-deva'),'sa-Latn'=>cms_mt('text-library','lang_sa-latn')] as $code=>$name): ?>
<option value="<?=$h($code)?>" label="<?=$h($name)?>"></option>
<?php endforeach; ?>
</datalist>
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$notice?></p><?php endif; ?>
<p><?=$tr('owner_help')?></p>
<nav><a href="<?=$h($url)?>"><?=$tr('catalog')?></a><?php if($work): ?> · <a href="<?=$h($link(['work'=>$w]))?>"><?=$tr('work')?> #<?=$w?></a><?php endif; ?><?php if($edition): ?> · <a href="<?=$h($link(['work'=>$w,'edition'=>$e]))?>"><?=$h($edition['title'])?></a><?php endif; ?><?php if($section): ?> · <a href="<?=$h($link(['work'=>$w,'edition'=>$e,'section'=>(int)($section['parent_id']??0)]))?>"><?=$tr('parent_id')?></a> · <?=$h($section['label'])?> #<?=$s?><?php endif; ?></nav>
<?php if($pinned): ?><details open><summary><?=$tr('historical_files')?></summary><ul><?php foreach($pinned as $f): ?><li><?php if($f['url']!==null): ?><a href="<?=$h($f['url'])?>" target="_blank" rel="noopener noreferrer"><?=$h($f['name'])?></a><?php else: ?><?=$h($f['name'])?> · <?=$tr('file_unavailable')?><?php endif; ?> · v<?=$h($f['version'])?><?php if($f['historical']): ?> · <?=$tr('historical')?><?php endif; ?></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if(!$edition): ?>
<details<?=!$work?' open':''?>><summary><?=$tr($work?'edit':'create_work')?></summary><?php $form('save_work',$w,(int)($work['revision']??0));$input('entry_id',$work??[],true);$input('entry_revision',$work??[],true);$select('kind',mod_text_library__work_kinds(),$work['kind']??'book','kind_');foreach(['collection','author','identifiers'] as $k)$input($k,$work??[]);$save(); ?></details>
<?php if($work): ?><details><summary><?=$tr('create_edition')?></summary><?php $form('save_edition',0,0); ?><input type="hidden" name="work_id" value="<?=$w?>"><?php $editionFields([]);$save(); ?></details><?php endif; ?>
<?php else: ?>
<p><?=$tr($edition['state'])?> · v<?=$h($edition['revision'])?></p>
<?php if($edition['state']==='draft'): ?>
<details><summary><?=$tr('edit')?> · <?=$tr('source')?></summary><?php $form('save_edition',$e,(int)$edition['revision']); ?><input type="hidden" name="work_id" value="<?=$w?>"><?php $editionFields($edition);$save(); ?></details>
<?php if($section): ?><details><summary><?=$tr('edit')?> · <?=$h($section['label'])?></summary><?php $form('save_section',$s,(int)$section['revision']);$sectionFields(array_replace($section,['parent_id'=>(int)($section['parent_id']??0)]),$e,(int)$edition['revision'],0);$save(); ?></details><?php endif; ?>
<details><summary><?=$tr('create_section')?></summary><?php $form('save_section',0,0);$sectionFields([],$e,(int)$edition['revision'],$s);$save(); ?></details>
<details><summary><?=$tr('import_sections')?></summary><p><?=$tr('import_help')?></p><p><?=$tr('import_material_help')?></p><?php $form('import_sections',$e,(int)$edition['revision']); ?><label><?=$tr('import_manifest')?><textarea name="manifest" rows="8" required placeholder="<?=cms_h('[{"key":"volume-1","parent":"","position":1,"reference":"I","label":"Volume I"}]')?>"></textarea></label><?php $save(); ?></details>
<?php $form('publish',$e,(int)$edition['revision']); ?><label><input type="checkbox" name="confirm" value="1" required> <?=$tr('review_confirm')?></label><button><?=$tr('publish')?></button></form>
<?php elseif($edition['state']==='published'): ?><p><?=$tr('immutable')?></p>
<?php $aiGranted=$aiGrant!==null; ?><details><summary><?=$tr('ai_rights')?></summary><p><?=$tr($aiGranted?'ai_allowed':'ai_denied')?></p><?php $form('ai_grant',$e,(int)$edition['revision']); ?><input type="hidden" name="mode" value="<?=$aiGranted?'deny':'allow'?>"><input type="hidden" name="expected_generation" value="<?=$h($aiGrant['generation']??'none')?>"><label><input type="checkbox" name="confirm" value="1" required> <?=$tr($aiGranted?'ai_revoke_confirm':'ai_rights_confirm')?></label><button type="submit"><?=$tr($aiGranted?'ai_revoke':'ai_allow')?></button></form></details>
<?php $form('reindex',$e,(int)$edition['revision']); ?><p><?=$h(cms_mt('diagnostics','repair_checkpoint_help'))?></p><button type="submit"><?=$tr('reindex')?></button></form><?php $form('withdraw',$e,(int)$edition['revision']); ?><label><input type="checkbox" name="confirm" value="1" required> <?=$tr('withdraw_confirm')?></label><button><?=$tr('withdraw')?></button></form>
<?php if($section): ?><details><summary><?=$tr('align')?></summary><?php $form('align',$s,(int)$section['revision']);$input('other',[],true);$input('other_revision',[],true);$select('relation',['exact','partial','uncertain'],'uncertain','relation_');$save(); ?></details><?php endif; endif; ?>
<?php endif; ?>
<h2><?=$tr($edition?'sections':($work?'editions':'catalog'))?></h2>
<ul><?php foreach($slice['items'] as $row): $p=$edition?['work'=>$w,'edition'=>$e,'section'=>(int)$row['id']]:($work?['work'=>$w,'edition'=>(int)$row['id']]:['work'=>(int)$row['id']]); ?><li><a href="<?=$h($link($p))?>"><?=$h($row['title']??$row['label'])?></a> · #<?=$h($row['id'])?> · v<?=$h($row['revision'])?><?php if(isset($row['kind'])): ?> · <?=$tr('kind_'.$row['kind'])?><?php endif; ?><?php if(isset($row['state'])): ?> · <?=$tr($row['state'])?><?php endif; ?></li><?php endforeach; ?></ul>
<?php if(!$slice['items']): ?><p><?=$tr('empty')?></p><?php endif; ?>
<?php if($slice['pages']>1): ?><nav><?php foreach(cms_block_page_links($slice['number'],$slice['pages'],static fn($page)=>$link(array_filter(['work'=>$w,'edition'=>$e,'section'=>$s,'p'=>$page]))) as $page=>$href): ?><a href="<?=$h($href)?>" <?=$page===$slice['number']?'aria-current="page"':''?>><?=$page?></a> <?php endforeach; ?></nav><?php endif; ?>
</section>
