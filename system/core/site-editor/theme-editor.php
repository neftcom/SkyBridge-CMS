<?php
// This controller edits a private source draft, never executable live PHP.
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once DR.'/system/editor-drafts.php';
require_once DR.'/system/core/theme-fields.php';
require_once DR.'/system/core/content-query.php';
require_once DR.'/system/core/content.php';
$root=DR.'/templates';$files=cms_theme_editor_files();$h='cms_h';
$file=$_GET['file']??'site/page.php';$path=cms_theme_editor_source($root,$file);
if ($path===null) {http_response_code(404);echo '<p>'.cms_h(cms_t('unavailable')).'</p>';return;}
$active=file_get_contents($path);if (!is_string($active)) throw new RuntimeException('Template source unavailable.');
$base=hash('sha256',$active);$context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>cms_theme_editor_id($file),'base'=>$base]);
$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);$notice='';$error=false;$contextNotices=[];
// One source draft per file, independent of the selected structure preview.
try {$loaded=sps_editor_draft_read($context);}
catch(Throwable $e) {$loaded=['draft'=>null,'revision'=>''];$secure=false;$error=true;$notice='Хранилище черновиков недоступно. Просмотр исходника разрешен, сохранение отключено.';}
$draft=$loaded['draft'];$source=$draft['data']['source'][0]??$active;$history=[];$inspected=null;
try {if ($secure) $history=sps_editor_template_history($context);} catch(Throwable $e) {$secure=false;$error=true;$notice=cms_mt('site-editor','draft_storage_unavailable');}
$stale=$draft!==null&&!hash_equals($draft['context']['base'],$base);
$placements=[];$choices=[];$config=null;$selected=null;$slots=[];$features=[];$general=cms_theme_general_snippets($file);$schema=[];$placementError=false;$localeKeys=[];
if (isset(cms_theme_contract()[$file])&&str_ends_with($file,'.php')) {
    try {if ($dir=cms_theme_locale_dir('base-minimal')) $localeKeys=cms_locale_index($dir)['ids'];} catch(Throwable $e) {}
}
try {
    if (cms_theme_file_views($file)&&cms_db_exists()) {
        $db=cms_db();
        foreach($db->query("SELECT b.id,b.page_uid,b.enabled,b.config_json,p.title,p.slug FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid WHERE b.module_id='@content' ORDER BY p.position,b.position,b.id") as $row) {
            $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);$mode=$c['view']??'';
            if (!is_string($mode)) continue;
            foreach([false,true] as $detail) {
                $v=cms_theme_content_view(['mode'=>$mode,'detail'=>$detail]);
                if ($v===''||!in_array($v,cms_theme_file_views($file),true)) continue;
                $key=$row['id'].':'.$v;
                $choices[$key]=$row['title'].' · #'.$row['id'].' · '.$v.((int)$row['enabled']?'':' ('.cms_t('structure_off').')');
                $placements[$key]=['row'=>$row,'config'=>$c,'view'=>$v];
            }
        }
        $requested=$_GET['placement']??null;
        if ($requested!==null&&(!is_string($requested)||!isset($placements[$requested]))) throw new InvalidArgumentException('Выбранное размещение недоступно для этого файла.');
        $selected=$placements[$requested??array_key_first($placements)]??null;
        if ($selected!==null) {
            $config=$selected['config'];$type=$config['type']??'';
            if ($type!=='') $schema=cms_content_fields($db,$type);
            else $schema=array_map(static fn($f)=>$f+['public'=>1,'archived'=>0],cms_content_layout_parameters($db,'',true));
            foreach($schema as &$f) $f['title']=cms_text_version($f['title'],$f['title_i18n'],cms_locale(),4096);
            unset($f);
            $slots=cms_theme_slots($file,$selected['view'],$config,$schema);
            $features=cms_theme_feature_slots($file,$selected['view'],$config,$type!==''?cms_content_type($db,$type):null);
        }
    }
} catch(Throwable $e) {$placementError=true;$selected=null;$slots=[];$features=[];}
$url='core.php?'.http_build_query(['view'=>'theme_editor','file'=>$file]+($selected?['placement'=>$selected['row']['id'].':'.$selected['view']]:[]),'','&',PHP_QUERY_RFC3986);
if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
    sps_admin_post();
    try {
        if (!$secure) throw new DomainException('Откройте панель управления по HTTPS.');
        if (!is_string($_POST['base']??null)||!hash_equals($base,$_POST['base'])) throw new SpsDraftConflictException('Исходный файл изменился. Откройте редактор заново.');
        $action=$_POST['action']??null;
        if ($action==='discard') sps_editor_draft_drop($context,$_POST['revision']??null);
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
        } elseif ($action==='save'||$action==='check') {
            $value=$_POST['source']??null;
            if (is_string($value)&&in_array($file,cms_theme_locale_files(true),true)) $value=str_replace("\r\n","\n",$value);
            $data=sps_editor_draft_data($context,['source'=>[$value]]);$source=$data['source'][0];
            if ($action==='check') {
                if (in_array($file,cms_theme_locale_files(true),true)) {
                    $sources=[];
                    foreach(cms_theme_locale_files(true) as $name) {
                        if ($name===$file) {$sources[$name]=$source;continue;}
                        $localePath=cms_theme_editor_source($root,$name);
                        if ($localePath===null) throw new RuntimeException('Locale file unavailable.');
                        $text=cms_locale_read($localePath);$hash=hash('sha256',$text);
                        $localeContext=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>cms_theme_editor_id($name),'base'=>$hash]);
                        $other=sps_editor_draft_read($localeContext)['draft'];
                        if ($other!==null&&!hash_equals($hash,$other['context']['base'])) throw new SpsDraftConflictException('Locale draft base changed.');
                        $sources[$name]=$other['data']['source'][0]??$text;
                    }
                    $original=cms_locale_index($root.'/base-minimal/locales');
                    cms_theme_locale_validate_bundle($sources,$original);
                    $notice=cms_t('theme_locale_checked');
                } elseif (str_ends_with($file,'.php')) {token_get_all($source,TOKEN_PARSE);if ($selected||!cms_theme_file_views($file)) $contextNotices=cms_theme_context_notices($source,$slots,$features);$notice='Синтаксис PHP корректен. Код не исполнялся.';}
                else $notice='Текст прочитан. Проверка CSS и JavaScript требует отдельного инструмента.';
            } else {
                sps_editor_draft_put($context,$data,$_POST['revision']??null);
            }
        } else throw new InvalidArgumentException('Неизвестное действие редактора.');
        if (!in_array($action,['check','inspect'],true)) {header('Location: '.$url.'&saved=1',true,303);exit;}
    } catch(Throwable $e) {
        $error=true;http_response_code($e instanceof SpsDraftConflictException?409:422);
        $notice=$e instanceof ParseError?'Ошибка синтаксиса PHP: '.$e->getMessage():$e->getMessage();
        // A conflict must not silently overwrite the user's submitted text.
        if (is_string($_POST['source']??null)) $source=$_POST['source'];
    }
}
if (isset($_GET['saved'])&&$notice==='') $notice='Черновик сохранен или удален. Действующий шаблон не изменен.';
$groups=[];foreach($files as $name=>$spec) $groups[dirname($name)][]=$name;
$groups['.'][]='template.json'; // Deployment contract is intentionally not editable.
?>
<div class="content cms-theme-workspace">
<aside aria-label="Файлы шаблона"><h3>base-minimal / components</h3>
<?php foreach($groups as $group=>$names): ?><details<?=$group===dirname($file)?' open':''?>><summary><?=$h($group==='.'?'Файлы темы':($group==='components'?'Общие компоненты':$group))?></summary><ul>
<?php foreach($names as $name): ?><li><?php if($name==='template.json'): ?><span title="Контракт поставки, только чтение">template.json</span><?php else: ?><a href="core.php?view=theme_editor&amp;file=<?=rawurlencode($name)?>"<?=$name===$file?' aria-current="page"':''?>><?=$h(basename($name))?></a><?php endif; ?></li><?php endforeach; ?></ul></details><?php endforeach; ?>
</aside>
<section><p><code><?=$h($file)?></code></p><h3><?=$h($files[$file][0])?></h3>
<?php if(str_starts_with($file,'components/')&&($spec=cms_theme_components()[basename($file)]??null)): ?>
<p class="comment">Общий компонент · <?= $h(match($spec[1]){'shared'=>'сайт и админка','public'=>'публичная форма','account'=>'личный кабинет','admin'=>'только админка'}) ?>.</p>
<details><summary>Основные места использования</summary><ul><?php foreach($spec[2] as $caller): ?><li><code><?=$h($caller)?></code></li><?php endforeach; ?></ul></details>
<?php endif; ?>
<?php if($views=cms_theme_file_views($file)): ?><p class="comment">Представления: <?=$h(implode(', ',$views))?>.</p><?php endif; ?>
<?php if($notice!==''): ?><p role="<?=$error?'alert':'status'?>"><?=$h($notice)?></p><?php endif; ?>
<?php if($contextNotices): ?><p>В выбранном контексте недоступны следующие буквальные вставки (проверьте условия вывода):</p><ul><?php foreach($contextNotices as $warning): ?><li><code><?=$h($warning)?></code></li><?php endforeach; ?></ul><?php endif; ?>
<?php if($stale): ?><p role="alert">Исходный файл изменился после сохранения черновика. Скопируйте изменения для сравнения и удалите устаревший черновик перед повторным сохранением.</p><?php endif; ?>
<p class="comment">Правки хранятся в закрытом черновике. PHP, CSS и JS не исполняются и не публикуются из редактора. Для применения передайте проверенный исходник разработчику.</p>
<form method="post" action="<?=$h($url)?>" data-sps-editor data-theme-editor data-theme-dirty="<?=$source===($draft['data']['source'][0]??$active)?'0':'1'?>"><?=sps_admin_csrf_input()?>
<input type="hidden" name="base" value="<?=$h($base)?>"><input type="hidden" name="revision" value="<?=$h($loaded['revision'])?>">
<div class="core-inline"><label><?=cms_h(cms_t('search'))?><input type="search" data-theme-code-query></label><button type="button" data-theme-code-next><?=cms_h(cms_t('next'))?></button><output data-theme-code-position aria-live="polite"></output></div>
<label>Исходный код<textarea name="source" rows="24" spellcheck="false" class="cms-theme-source"<?=$secure?'':' readonly'?>><?= "\n".$h($source)?></textarea></label>
<div class="sps-row-actions"><button name="action" value="save" data-editor-save<?=$secure&&!$stale?'':' disabled'?>>Сохранить черновик</button>
<button name="action" value="check"<?=$secure?'':' disabled'?>>Проверить синтаксис</button><button type="button" data-theme-copy>Копировать исходник</button>
<button type="button" data-theme-download>Скачать исходник</button>
<?php if($draft): ?><button name="action" value="discard"<?=$secure?'':' disabled'?>>Удалить черновик</button><?php endif; ?></div>
<?php if($history): ?><details><summary><?=cms_h(cms_mt('site-editor','theme_history'))?></summary>
<label><?=cms_h(cms_mt('site-editor','theme_history'))?><select name="history_revision"><option value="">—</option><?php foreach($history as $revision=>$version): ?><option value="<?=$h($revision)?>" data-matching-base="<?=hash_equals($base,$version['base'])?'1':'0'?>"><?=$h(gmdate('Y-m-d H:i:s',$version['saved']).' UTC · '.substr($revision,0,12))?><?=hash_equals($base,$version['base'])?'':' · '.cms_h(cms_mt('site-editor','draft_source_changed'))?></option><?php endforeach; ?></select></label>
<button name="action" value="inspect" data-theme-inspect disabled><?=cms_h(cms_t('preview'))?></button>
<button name="action" value="restore" data-theme-restore data-allowed="<?=$secure&&!$stale?'1':'0'?>" disabled><?=cms_h(cms_mt('site-editor','theme_restore'))?></button><small><?=cms_h(cms_mt('site-editor','theme_restore_help'))?></small></details><?php endif; ?>
</form>
<details data-theme-comparison><summary><?=cms_h(cms_mt('site-editor','theme_compare'))?></summary><output data-theme-diff aria-live="polite"></output><pre data-theme-active class="cms-theme-source"><?= "\n".$h($active)?></pre></details>
<?php if($inspected!==null): ?><details open><summary><?=cms_h(cms_mt('site-editor','theme_history'))?> · <?=$h(gmdate('Y-m-d H:i:s',$inspected['updated']).' UTC')?></summary><pre class="cms-theme-source"><?= "\n".$h($inspected['data']['source'][0])?></pre></details><?php endif; ?>
</section>
<aside><h3>Допустимые функции</h3>
<label><?=cms_h(cms_t('search'))?><input type="search" data-theme-find-snippet></label>
<output data-theme-snippet-count aria-live="polite"></output>
<?php if($placementError): ?><p role="alert">Не удалось получить настройки размещения. Справка по его полям недоступна.</p><?php endif; ?>
<?php if($choices): ?><form method="get" action="core.php"><input type="hidden" name="view" value="theme_editor"><input type="hidden" name="file" value="<?=$h($file)?>"><label>Контекст размещения<select name="placement"><?php foreach($choices as $key=>$label): ?><option value="<?=$h($key)?>"<?=$selected&&$key===$selected['row']['id'].':'.$selected['view']?' selected':''?>><?=$h($label)?></option><?php endforeach; ?></select></label><button><?=cms_h(cms_t('component_value_open'))?></button></form><?php endif; ?>
<?php if($selected): ?><p><a href="core.php?view=blocks&amp;page_uid=<?=$h($selected['row']['page_uid'])?>&amp;block_id=<?=$h($selected['row']['id'])?>">Настройки отображаемых параметров</a></p><?php endif; ?>
<?php foreach($slots as $key=>$label): $snippet='<?= cms_theme_field($m, $view, $item, '.var_export($key,true).') ?>'; ?>
<div class="cms-theme-snippet"><strong><?=$h($label)?></strong><code><?=$h($snippet)?></code><button type="button" data-theme-insert="<?=$h($snippet)?>"<?=$secure?'':' disabled'?>>Вставить</button></div><?php endforeach; ?>
<?php foreach($features as $key=>$label): $snippet='<?= cms_theme_feature($m, $view, $block, '.var_export($key,true).') ?>'; ?>
<div class="cms-theme-snippet"><strong><?=$h($label)?></strong><code><?=$h($snippet)?></code><button type="button" data-theme-insert="<?=$h($snippet)?>"<?=$secure?'':' disabled'?>>Вставить</button></div><?php endforeach; ?>
<?php foreach($localeKeys as $key=>$position): if($position<1) continue; $snippet='<?= cms_h(cms_tt(\'base-minimal\', '.var_export($key,true).')) ?>'; ?>
<div class="cms-theme-snippet"><strong><?=$h(cms_tt('base-minimal',$key))?></strong><code><?=$h($snippet)?></code><button type="button" data-theme-insert="<?=$h($snippet)?>"<?=$secure?'':' disabled'?>>Вставить</button></div><?php endforeach; ?>
<?php foreach($general as $label=>$snippet): ?><div class="cms-theme-snippet"><strong><?=$h(cms_t($label))?></strong><code><?=$h($snippet)?></code><button type="button" data-theme-insert="<?=$h($snippet)?>"<?=$secure?'':' disabled'?>>Вставить</button></div><?php endforeach; ?>
<?php if(!$slots&&!$features&&!$general): ?><p class="comment">В этом контексте нет разрешенных вставок параметров материала. Общие файлы могут содержать собственные функции оформления.</p><?php endif; ?>
<p class="comment">Вставляйте внутри цикла материалов, где доступны $m, $view и $item. Значения выводятся только из разрешенной проекции; отсутствие значения дает пустой вывод. Функции размещения вставляются вне цикла материалов. Справка не ограничивает выполнение произвольного PHP.</p>
</aside></div>
<script src="/templates/admin/assets/core/site-editor/theme-editor.js?v=2" defer></script>
<script src="/templates/admin/assets/core/site-editor/editor-guard.js?v=2" defer></script>
