<?php
// This controller edits a private source draft, never executable live PHP.
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/system/core/site-editor/theme-draft-tools.php';
require_once DR.'/system/core/content-query.php';
require_once DR.'/system/core/content.php';
$root=DR.'/templates';$h='cms_h';
require_once DR.'/system/site-templates.php';
$themes=sps_site_template_catalog();
$theme=$_GET['theme']??sps_site_template_current($GLOBALS['Config']->template??'');
if (!is_string($theme)||!isset($themes[$theme])||($themeRoot=cms_theme_editor_root($theme))===null) {http_response_code(404);echo '<p>'.cms_h(cms_t('unavailable')).'</p>';return;}
$files=cms_theme_editor_files($theme);
$file=$_GET['file']??'site/page.php';$path=cms_theme_editor_source($root,$file,$theme);
if ($path===null) {http_response_code(404);echo '<p>'.cms_h(cms_t('unavailable')).'</p>';return;}
$active=file_get_contents($path);if (!is_string($active)) throw new RuntimeException('Template source unavailable.');
$base=hash('sha256',$active);$context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>cms_theme_editor_id($file,$theme),'base'=>$base]);
$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);$notice='';$error=false;$contextNotices=[];
// One source draft per file, independent of the selected structure preview.
try {$loaded=sps_editor_draft_read($context);}
catch(Throwable $e) {$loaded=['draft'=>null,'revision'=>''];$secure=false;$error=true;$notice=cms_mt('site-editor','draft_storage_unavailable');}
$projection=null;$review=null;$rowBundle=null;$rowKey='';$rowValues=[];$rowSubmitted=null;
$localeFile=in_array($file,cms_theme_locale_files(true,$themeRoot),true);
$draft=$loaded['draft'];$source=$draft['data']['source'][0]??$active;$history=[];$inspected=null;
try {if ($secure) $history=sps_editor_template_history($context);} catch(Throwable $e) {$secure=false;$error=true;$notice=cms_mt('site-editor','draft_storage_unavailable');}
$stale=$draft!==null&&!hash_equals($draft['context']['base'],$base);
$outputModes=[];$placements=[];$choices=[];$config=null;$selected=null;$slots=[];$features=[];$general=cms_theme_general_snippets($file);$schema=[];$placementError=false;$localeLabels=[];
if (isset(cms_theme_manifest($themeRoot)['files'][$file])&&str_ends_with($file,'.php')) {
    try {if ($dir=cms_theme_locale_dir($theme)) foreach(cms_locale_index($dir)['ids'] as $key=>$id) $localeLabels[$key]=cms_tt($theme,$key);} catch(Throwable $e) {}
    if ($secure) try {$localeLabels=cms_theme_locale_labels(sps_editor_draft_lock(false,static fn($dir)=>cms_theme_locale_draft_bundle($root,$dir,[],$theme)),cms_ui_locale());} catch(Throwable $e) {}
}
try {
    $module=cms_presentation_module_files()[$file]??null;
    if ($module!==null&&cms_db_exists()) {
        $choices['']=cms_t('site');
        foreach (cms_query(cms_db(),'SELECT b.id,b.page_uid,p.title FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid WHERE b.module_id=? ORDER BY p.position,b.position,b.id',[$module]) as $row) {
            $view=cms_presentation_module_view($module);
            $key=$row['id'].':'.$view;
            $choices[$key]=$row['title'].' · #'.$row['id'];
            $placements[$key]=['row'=>$row,'view'=>$view];
        }
        $requested=$_GET['placement']??'';
        if (!is_string($requested)||!array_key_exists($requested,$choices)) throw new InvalidArgumentException(cms_mt('site-editor','theme_placement_error'));
        if ($requested!=='') {
            $selected=$placements[$requested];
            $outputModes=cms_section_output_modes(cms_db(),$selected['row']['page_uid']);
            $general=cms_theme_general_snippets($file,null,$outputModes);
        }
    } elseif (cms_theme_file_views($file,$themeRoot)&&cms_db_exists()) {
        $db=cms_db();$choices['']=cms_t('site');
        foreach($db->query("SELECT b.id,b.page_uid,b.enabled,b.config_json,p.title,p.slug FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid WHERE b.module_id='@content' ORDER BY p.position,b.position,b.id") as $row) {
            $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);$mode=$c['view']??'';
            if (!is_string($mode)) continue;
            foreach([false,true] as $detail) {
                $v=cms_theme_content_view(['mode'=>$mode,'detail'=>$detail]);
                if ($v===''||!in_array($v,cms_theme_file_views($file,$themeRoot),true)) continue;
                $key=$row['id'].':'.$v;
                $choices[$key]=$row['title'].' · #'.$row['id'].' · '.$v.((int)$row['enabled']?'':' ('.cms_t('structure_off').')');
                $placements[$key]=['row'=>$row,'config'=>$c,'view'=>$v];
            }
        }
        $requested=$_GET['placement']??'';
        if (!is_string($requested)||!array_key_exists($requested,$choices)) throw new InvalidArgumentException(cms_mt('site-editor','theme_placement_error'));
        $selected=$placements[$requested]??null;
        if ($selected===null) [$slots,$features]=cms_theme_shared_slots($file,$themeRoot);
        if ($selected!==null) {
            $config=$selected['config'];$type=$config['type']??'';
            if ($type!=='') $schema=cms_content_fields($db,$type);
            else $schema=array_map(static fn($f)=>$f+['public'=>1,'archived'=>0],cms_content_layout_parameters($db,'',true));
            foreach($schema as &$f) $f['title']=cms_text_version($f['title'],$f['title_i18n'],cms_locale(),4096);
            unset($f);
            $slots=cms_theme_slots($file,$selected['view'],$config,$schema,$themeRoot);
            $features=cms_theme_feature_slots($file,$selected['view'],$config,$type!==''?cms_content_type($db,$type):null,$themeRoot);
        }
    }
} catch(Throwable $e) {$placementError=true;$selected=null;$slots=[];$features=[];$general=[];}
$placementRevision=hash('sha256',json_encode([$selected['row']['id']??null,$slots,$features,$general,$outputModes],JSON_THROW_ON_ERROR));
$snippets=cms_theme_editor_snippets($file,$slots,$features,$general,$localeLabels,$theme);
$url='core.php?'.http_build_query(['view'=>'theme_editor','theme'=>$theme,'file'=>$file]+($selected?['placement'=>$selected['row']['id'].':'.$selected['view']]:[]),'','&',PHP_QUERY_RFC3986);
if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
    sps_admin_post();
    try {
        if (!$secure) throw new DomainException(cms_t('request_rejected'));
        if (!is_string($_POST['base']??null)||!hash_equals($base,$_POST['base'])) throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
        $action=$_POST['action']??null;
        if ($placementError||($selected!==null&&(!is_string($_POST['placement_revision']??null)||!hash_equals($placementRevision,$_POST['placement_revision']))))
            throw new SpsDraftConflictException(cms_t('mt_stale'));
        if ($action==='save_locale_row') $rowSubmitted=$_POST['translations']??null;
        if ($stale&&in_array($action,['preview','review','save_locale_row'],true)) throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
        sps_editor_draft_require_revision($loaded,$_POST['revision']??null);
        if ($action==='save_locale_row'&&$localeFile) {
            $rowKey=$_POST['locale_key']??null;$rowSubmitted=$_POST['translations']??null;
            if (!is_string($rowKey)) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
            cms_theme_locale_save_row($root,$rowKey,$rowSubmitted,$_POST['bundle_stamp']??null,$theme);
        }
        elseif ($action==='discard') {
            $data=sps_editor_draft_data($context,['source'=>[$_POST['source']??null]]);
            $normalize=static fn($v)=>str_replace(["\r\n","\r"],"\n",$v);
            if ($normalize($source)!==$normalize($data['source'][0])&&($_POST['confirm_discard']??null)!=='1')
                throw new SpsDraftConflictException(cms_mt('site-editor','form_changed'));
            sps_editor_draft_drop($context,$_POST['revision']??null);
        }
        elseif (in_array($action,['inspect','restore'],true)) {
            $revision=$_POST['history_revision']??null;
            if (!is_string($revision)) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
            $version=sps_editor_template_history_read($context,$revision);
            $data=sps_editor_draft_data($context,['source'=>[$_POST['source']??null]]);
            if ($action==='inspect') {$inspected=$version;$source=$data['source'][0];}
            else {
                if (!hash_equals($base,$version['context']['base'])) throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
                $normalize=static fn($v)=>str_replace(["\r\n","\r"],"\n",$v);
                if ($normalize($source)!==$normalize($data['source'][0])) throw new SpsDraftConflictException(cms_mt('site-editor','form_changed'));
                sps_editor_draft_put($context,$version['data'],$_POST['revision']??null);
            }
        } elseif (in_array($action,['save','check','preview','review'],true)) {
            $value=$_POST['source']??null;
            if (is_string($value)&&in_array($file,cms_theme_locale_files(true,$themeRoot),true)) $value=str_replace("\r\n","\n",$value);
            $data=sps_editor_draft_data($context,['source'=>[$value]]);$source=$data['source'][0];
            if ($action==='check'||$action==='review'||$action==='preview') {
                if ($localeFile) {
                    $bundle=sps_editor_draft_lock(false,static fn($dir)=>cms_theme_locale_draft_bundle($root,$dir,[$file=>$source],$theme));
                    if ($action==='review') $review=cms_theme_review_create($root,$bundle['sources'],array_map(static fn($ctx)=>$ctx['base'],$bundle['contexts']),$theme);
                    elseif ($action==='preview') throw new InvalidArgumentException(cms_t('request_rejected'));
                    $notice=cms_t('theme_locale_checked');
                } elseif (str_ends_with($file,'.php')) {
                    token_get_all($source,TOKEN_PARSE);
                    if ($selected||!cms_theme_file_views($file,$themeRoot)) $contextNotices=cms_theme_context_notices($source,$slots,$features,cms_theme_module_slots($file,null,$outputModes));
                    if ($action==='preview') {
                        $projection=cms_theme_preview_markup($source,array_map(static fn($v)=>$v[0],$snippets));
                    }
                    $notice=cms_mt('site-editor','theme_php_checked');
                } else {
                    if ($action==='preview') throw new InvalidArgumentException(cms_t('request_rejected'));
                    $notice=cms_mt('site-editor','theme_text_checked');
                }
                if ($action==='review'&&!$localeFile) $review=cms_theme_review_create($root,[$file=>$source],[$file=>$base],$theme);
            } else {
                sps_editor_draft_put($context,$data,$_POST['revision']??null);
            }
        } else throw new InvalidArgumentException(cms_t('request_rejected'));
        if (!in_array($action,['check','inspect','preview','review'],true)) {header('Location: '.$url.($action==='save_locale_row'?'&locale_key='.rawurlencode($rowKey):'').($action==='discard'?'&discarded=1':'&saved=1'),true,303);exit;}
    } catch(Throwable $e) {
        $error=true;http_response_code($e instanceof SpsDraftConflictException?409:422);
        $notice=$e instanceof ParseError?cms_mt('site-editor','theme_php_error').' '.$e->getMessage():($e instanceof SpsDraftConflictException||$e instanceof InvalidArgumentException||$e instanceof DomainException?$e->getMessage():cms_mt('site-editor','draft_process_failed'));
        // A conflict must not silently overwrite the user's submitted text.
        if (is_string($_POST['source']??null)) $source=$_POST['source'];
    }
}
if ($notice==='') {if (isset($_GET['discarded'])) $notice=cms_mt('site-editor','draft_deleted');elseif (isset($_GET['saved'])) $notice=cms_mt('site-editor','draft_saved');}
if ($localeFile&&$secure) try {
    $rowBundle=sps_editor_draft_lock(false,static fn($dir)=>cms_theme_locale_draft_bundle($root,$dir,[],$theme));
    $rowKeys=array_filter($rowBundle['index']['ids'],static fn($id)=>$id>0);
    $requested=$rowKey?:($_GET['locale_key']??array_key_first($rowKeys));
    if (!is_string($requested)||!isset($rowKeys[$requested])) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
    $rowKey=$requested;$rowValues=cms_theme_locale_row($rowBundle,$rowKey);
    require_once DR.'/templates/base-minimal/components/field-control.php';require_once DR.'/system/ai/policy.php';
    $rowAi=cms_ai_allowed('site-editor','translate-label');
} catch(Throwable $e) {$rowBundle=null;}
$groups=[];foreach($files as $name=>$spec) $groups[dirname($name)][]=$name;
$groups['.'][]='template.json'; // Deployment contract is intentionally not editable.
?>
<div class="content cms-theme-workspace">
<aside aria-label="<?=cms_h(cms_mt('site-editor','theme_files'))?>"><?php if(count($themes)>1): ?><form method="get" action="core.php"><input type="hidden" name="view" value="theme_editor"><label><?=cms_h(cms_t('theme'))?><select name="theme"><?php foreach($themes as $name=>$choice): ?><option value="<?=$h($name)?>"<?=$name===$theme?' selected':''?>><?=$h($choice['label'])?></option><?php endforeach; ?></select></label><button><?=cms_h(cms_t('open'))?></button></form><?php else: ?><h3><?=$h($theme)?></h3><?php endif; ?>
<?php foreach($groups as $group=>$names): ?><details<?=$group===dirname($file)?' open':''?>><summary><?=$h($group==='.'?cms_mt('site-editor','theme_root'):($group==='components'?cms_mt('site-editor','theme_shared'):$group))?></summary><ul>
<?php foreach($names as $name): ?><li><?php if($name==='template.json'): ?><span title="<?=cms_h(cms_mt('site-editor','theme_contract_readonly'))?>">template.json</span><?php else: ?><a href="core.php?view=theme_editor&amp;theme=<?=rawurlencode($theme)?>&amp;file=<?=rawurlencode($name)?>"<?=$name===$file?' aria-current="page"':''?>><?=$h(basename($name))?></a><?php endif; ?></li><?php endforeach; ?></ul></details><?php endforeach; ?>
</aside>
<section><p><code><?=$h($file)?></code></p><h3><?=$h(cms_theme_editor_label($file,$files[$file][0]))?></h3>
<?php if(str_starts_with($file,'components/')&&($spec=cms_theme_components()[basename($file)]??null)): ?>
<p class="comment"><?=cms_h(cms_mt('site-editor','theme_shared'))?> · <?= $h(cms_mt('site-editor','theme_scope_'.$spec[1])) ?>.</p>
<details><summary><?=cms_h(cms_mt('site-editor','theme_usage'))?></summary><ul><?php foreach($spec[2] as $caller): ?><li><code><?=$h($caller)?></code></li><?php endforeach; ?></ul><pre class="cms-theme-source"><?=$h($spec[3])?></pre></details>
<?php endif; ?>
<?php if($views=cms_theme_file_views($file,$themeRoot)): ?><p class="comment"><?=cms_h(cms_mt('site-editor','theme_views'))?>: <?=$h(implode(', ',$views))?>.</p><?php endif; ?>
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($notice)?></p><?php endif; ?>
<?php if($contextNotices): ?><p><?=cms_h(cms_mt('site-editor','theme_context_warning'))?></p><ul><?php foreach($contextNotices as $warning): ?><li><code><?=$h($warning)?></code></li><?php endforeach; ?></ul><?php endif; ?>
<?php if($stale): ?><p role="alert"><?=cms_h(cms_mt('site-editor','draft_source_changed'))?></p><?php endif; ?>
<p class="comment"><?=cms_h(cms_mt('site-editor','theme_draft_help'))?></p>
<form method="post" action="<?=$h($url)?>" data-sps-editor data-theme-editor data-theme-dirty="<?=$source===($draft['data']['source'][0]??$active)?'0':'1'?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="placement_revision" value="<?=$h($placementRevision)?>"><input type="hidden" name="base" value="<?=$h($base)?>"><input type="hidden" name="revision" value="<?=$h($loaded['revision'])?>">
<div class="core-inline"><label><?=cms_h(cms_t('search'))?><input type="search" data-theme-code-query></label><button type="button" data-theme-code-next><?=cms_h(cms_t('next'))?></button><output data-theme-code-position aria-live="polite"></output></div>
<label for="theme-source"><?=cms_h(cms_mt('site-editor','theme_source'))?></label>
<div class="core-inline"><label><input type="checkbox" data-theme-highlight checked> <?=cms_h(cms_mt('site-editor','theme_highlight'))?></label><button type="button" data-theme-complete<?=$secure?'':' disabled'?>><?=cms_h(cms_mt('site-editor','theme_complete'))?></button></div>
<div class="cms-theme-code" data-theme-code data-language="<?=$h(pathinfo($file,PATHINFO_EXTENSION))?>"><pre data-theme-colors aria-hidden="true"></pre><textarea id="theme-source" name="source" rows="24" wrap="off" spellcheck="false" class="cms-theme-source"<?=$secure?'':' readonly'?>><?= "\n".$h($source)?></textarea></div>
<div data-theme-completions hidden><select data-theme-completion-list size="5" aria-label="<?=cms_h(cms_mt('site-editor','theme_functions'))?>"></select><button type="button" data-theme-completion-apply><?=cms_h(cms_mt('site-editor','theme_insert'))?></button><output data-theme-completion-status data-empty="<?=cms_h(cms_mt('site-editor','theme_complete_none'))?>" aria-live="polite"></output></div>
<div class="sps-row-actions"><button name="action" value="save" data-editor-save<?=$secure&&!$stale?'':' disabled'?>><?=cms_h(cms_mt('site-editor','draft_save'))?></button>
<button name="action" value="check"<?=$secure?'':' disabled'?>><?=cms_h(cms_mt('site-editor','theme_syntax'))?></button><button type="button" data-theme-copy><?=cms_h(cms_mt('site-editor','theme_copy'))?></button>
<button type="button" data-theme-download><?=cms_h(cms_mt('site-editor','theme_download'))?></button>
<?php if(str_ends_with($file,'.php')): ?><button name="action" value="preview"<?=$secure&&!$stale?'':' disabled'?>><?=cms_h(cms_mt('site-editor','theme_static_preview'))?></button><?php endif; ?>
<button name="action" value="review"<?=$secure&&!$stale?'':' disabled'?>><?=cms_h(cms_mt('site-editor','theme_review_export'))?></button>
<?php if($draft): ?><input type="hidden" name="confirm_discard" value="0"><button name="action" value="discard" data-theme-discard="<?=cms_h(cms_mt('site-editor','theme_discard_unsaved'))?>"<?=$secure?'':' disabled'?>><?=cms_h(cms_mt('site-editor','draft_delete'))?></button><?php endif; ?></div>
<?php if($history): ?><details><summary><?=cms_h(cms_mt('site-editor','theme_history'))?></summary>
<label><?=cms_h(cms_mt('site-editor','theme_history'))?><select name="history_revision"><option value="">—</option><?php foreach($history as $revision=>$version): ?><option value="<?=$h($revision)?>" data-matching-base="<?=hash_equals($base,$version['base'])?'1':'0'?>"><?=$h(gmdate('Y-m-d H:i:s',$version['saved']).' UTC · '.substr($revision,0,12))?><?=hash_equals($base,$version['base'])?'':' · '.cms_h(cms_mt('site-editor','draft_source_changed'))?></option><?php endforeach; ?></select></label>
<button name="action" value="inspect" data-theme-inspect disabled><?=cms_h(cms_t('preview'))?></button>
<button name="action" value="restore" data-theme-restore data-allowed="<?=$secure&&!$stale?'1':'0'?>" disabled><?=cms_h(cms_mt('site-editor','theme_restore'))?></button><small><?=cms_h(cms_mt('site-editor','theme_restore_help'))?></small></details><?php endif; ?>
</form>
<?php if($projection!==null): ?><section data-theme-preview><h3><?=cms_h(cms_mt('site-editor','theme_static_preview'))?></h3><p><?=cms_h(cms_mt('site-editor','theme_static_preview_help'))?> · <?=cms_h((string)$projection['omitted'])?></p><textarea hidden readonly><?= "\n".$h($projection['html'])?></textarea><iframe sandbox="" referrerpolicy="no-referrer" title="<?=cms_h(cms_mt('site-editor','theme_static_preview'))?>" style="width:100%;height:28rem;border:1px solid #aaa"></iframe></section><?php endif; ?>
<?php if($review!==null): ?><details open><summary><?=cms_h(cms_mt('site-editor','theme_review_export'))?></summary><p><?=cms_h(cms_mt('site-editor','theme_review_help'))?></p><textarea data-theme-review readonly rows="8"><?= "\n".$h(json_encode($review,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?></textarea><button type="button" data-theme-review-download><?=cms_h(cms_mt('site-editor','theme_review_download'))?></button></details><?php endif; ?>
<?php if($localeFile): ?><section><h3><?=cms_h(cms_mt('site-editor','theme_locale_row'))?></h3>
<?php if($rowBundle===null): ?><p><?=cms_h(cms_mt('site-editor','theme_locale_row_unavailable'))?></p><?php else: ?>
<p><?=cms_h(cms_mt('site-editor','theme_locale_row_help'))?></p>
<form method="get"><input type="hidden" name="view" value="theme_editor"><input type="hidden" name="theme" value="<?=$h($theme)?>"><input type="hidden" name="file" value="<?=$h($file)?>"><label><?=cms_h(cms_mt('site-editor','theme_locale_row'))?><select name="locale_key"><?php foreach($rowKeys as $key=>$position): ?><option value="<?=$h($key)?>"<?=$rowKey===$key?' selected':''?>><?=$h($key.' · '.$position)?></option><?php endforeach; ?></select></label><button><?=cms_h(cms_t('component_value_open'))?></button></form>
<form method="post" action="<?=$h($url.'&locale_key='.rawurlencode($rowKey))?>"><?=sps_admin_csrf_input()?><?=cms_field_hidden(['action'=>'save_locale_row','base'=>$base,'revision'=>$loaded['revision'],'locale_key'=>$rowKey,'bundle_stamp'=>$rowBundle['stamp']])?>
<?=cms_field_translations(array_intersect_key(cms_languages(),$rowValues),$rowValues,$rowAi,true)?>
<button><?=cms_h(cms_mt('site-editor','draft_save'))?></button></form>
<script src="/templates/admin/assets/locale-translate.js?v=2" defer></script><?php endif; ?>
<?php if(is_array($rowSubmitted)&&$error): ?><pre class="cms-theme-source"><?=$h(json_encode($rowSubmitted,JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE))?></pre><?php endif; ?></section><?php endif; ?>
<details data-theme-comparison><summary><?=cms_h(cms_mt('site-editor','theme_compare'))?></summary><output data-theme-diff aria-live="polite"></output><pre data-theme-active class="cms-theme-source"><?= "\n".$h($active)?></pre></details>
<?php if($inspected!==null): ?><details open><summary><?=cms_h(cms_mt('site-editor','theme_history'))?> · <?=$h(gmdate('Y-m-d H:i:s',$inspected['updated']).' UTC')?></summary><pre class="cms-theme-source"><?= "\n".$h($inspected['data']['source'][0])?></pre></details><?php endif; ?>
</section>
<aside><h3><?=cms_h(cms_mt('site-editor','theme_functions'))?></h3>
<label><?=cms_h(cms_t('search'))?><input type="search" data-theme-find-snippet></label>
<output data-theme-snippet-count aria-live="polite"></output>
<?php if($placementError): ?><p role="alert"><?=cms_h(cms_mt('site-editor','theme_placement_error'))?></p><?php endif; ?>
<?php if($choices): ?><form method="get" action="core.php"><input type="hidden" name="view" value="theme_editor"><input type="hidden" name="theme" value="<?=$h($theme)?>"><input type="hidden" name="file" value="<?=$h($file)?>"><label><?=cms_h(cms_mt('site-editor','theme_placement'))?><select name="placement"><?php foreach($choices as $key=>$label): ?><option value="<?=$h($key)?>"<?=$selected&&$key===$selected['row']['id'].':'.$selected['view']?' selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label><button><?=cms_h(cms_t('component_value_open'))?></button></form><?php endif; ?>
<?php if($selected): ?><p><a href="core.php?view=blocks&amp;page_uid=<?=$h($selected['row']['page_uid'])?>&amp;block_id=<?=$h($selected['row']['id'])?>"><?=cms_h(cms_mt('site-editor','theme_output_settings'))?></a></p><?php endif; ?>
<?php foreach($snippets as $snippet=>[$label,$description]): ?><div class="cms-theme-snippet"><strong><?=$h($label)?></strong><?php if($description!==''): ?><small><?=$h($description)?></small><?php endif; ?><code><?=$h($snippet)?></code><button type="button" data-theme-insert="<?=$h($snippet)?>"<?=$secure?'':' disabled'?>><?=cms_h(cms_mt('site-editor','theme_insert'))?></button></div><?php endforeach; ?>
<?php if(!$snippets): ?><p class="comment"><?=cms_h(cms_mt('site-editor','theme_no_insertions'))?></p><?php endif; ?>
<p class="comment"><?=cms_h(cms_mt('site-editor','theme_insert_help'))?></p>
</aside></div>
<script src="/templates/admin/assets/core/site-editor/theme-editor.js?v=4" defer></script>
<script src="/templates/admin/assets/core/site-editor/editor-guard.js?v=2" defer></script>
