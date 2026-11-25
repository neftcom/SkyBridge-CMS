<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/admin-catalog-records.php';
require_once DR.'/modules/sps-expert/sections.php';

function sps_admin_catalog_value($value): string {
    return html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8');
}
function sps_admin_catalog_image($value): string {
    $url=trim(sps_admin_catalog_value($value));
    if ($url==='' || preg_match('~[\x00-\x1f\x7f<>"\\\\]~',$url) || str_starts_with($url,'//')) return '';
    if (str_starts_with($url,'files/')) $url='/'.$url;
    if (str_starts_with($url,'/files/')) return '/vid/media-preview.php?path='.rawurlencode($url);
    if (str_starts_with($url,'/templates/sps-expert/assets/images/') || in_array($url,['/modules/advantages/default.jpg','/modules/gratitude/skr.jpg','/modules/experts/avatar.png'],true)) return $url;
    $parts=parse_url($url);
    return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''),['https','http'],true)
        && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])?$url:'';
}
function sps_admin_catalog_input(string $name,string $label,$value='',bool $required=false,string $id=''): string {
    $h='sps_panel_h';
    return '<label>'.$h($label).' <input type="text" name="'.$h($name).'" value="'.$h(sps_admin_catalog_value($value)).'"'
        .($id!==''?' id="'.$h($id).'"':'').($required?' required':'').'></label>';
}
function sps_admin_catalog_media_field(string $kind,$value): string {
    $h='sps_panel_h';$value=sps_admin_catalog_value($value);$preview=sps_admin_catalog_image($value);
    $label=match($kind){'advantages'=>'Иллюстрация компетенции','gratitude'=>'Скан отзыва',default=>'Фото специалиста'};
    if ($kind==='experts' && $value==='/modules/experts/avatar.png') {$preview='';$value='';}
    $html='<div class="sps-catalog-media"><label>'.$h($label).'<input type="text" name="link_img" id="inputimg" data-preset-scope="'.$h($kind==='experts'?'portrait':$kind).'" value="'.$h($value).'"></label>'
        .'<button type="button" data-image-field="inputimg">Из файлов сайта</button> <button type="button" data-clear-field="inputimg">Убрать изображение</button>'
        .'<img id="img" alt="" class="sps-catalog-preview"'.($preview!==''?' src="'.$h($preview).'"':' hidden').'></div>';
    return $html;
}
function sps_admin_catalog_file_field(string $name,string $label,$value): string {
    return '<div>'.sps_admin_catalog_input($name,$label,$value,false,'catalog-file')
        .'<button type="button" data-file-field="catalog-file">Из файлов сайта</button></div>';
}
function sps_admin_catalog_list(string $kind): void {
    $h='sps_panel_h';$type=sps_admin_catalog_type($kind);$rows=sps_admin_catalog_rows($kind);
    $query=$_GET['q'] ?? '';
    if (!is_string($query) || strlen($query)>512 || !preg_match('//u',$query)) $query='';
    $query=trim($query);$shown=0;$count=count($rows);
    ?><section class="content">
    <div class="page-editor-toolbar"><form method="get" action="module.php" class="sps-publication-search">
    <input type="hidden" name="module" value="<?=$h($kind)?>">
    <input type="search" name="q" aria-label="Поиск карточек" placeholder="Поиск по названию или ID" value="<?=$h($query)?>">
    <button type="submit">Найти</button><?php if ($query!==''): ?><a href="<?=$h(sps_admin_module_url($kind))?>">Сбросить</a><?php endif; ?></form></div>
    <p><a href="content-trash.php?module=<?=$h($kind)?>">Корзина раздела</a></p>
    <table class="tables"><thead><tr><th>Материал</th><th class="sps-action-cell">Действия</th></tr></thead><tbody>
    <?php foreach ($rows as $position=>$line):
        $row=explode('^',$line);$id=$row[0];$title=sps_text($row[1] ?? '');
        $subtitle=match($kind){
            'documents'=>sps_site_doc_groups()[sps_document_group($row)] ?? '',
            'experts'=>sps_text($row[2] ?? ''),
            default=>''
        };
        if ($query!=='' && preg_match('~'.preg_quote($query,'~').'~iu',$title.' '.$subtitle.' '.$id)!==1) continue;
        $shown++;$edit=sps_admin_catalog_edit_url($kind,$id);
        $preview=$type['image']===null?'':sps_admin_catalog_image($row[$type['image']] ?? '');
        ?>
        <tr><td><div class="sps-catalog-list-entry"><?php if ($preview!==''): ?><img loading="lazy" src="<?=$h($preview)?>" alt="" width="56" height="56"><?php endif; ?>
        <div><a class="sps-publication-title" href="<?=$h($edit)?>"><?=$h($title)?></a><?=sps_content_visibility_label($kind,$row)?>
        <?php if ($subtitle!==''): ?><div class="comment"><?=$h($subtitle)?></div><?php endif; ?></div></div></td>
        <td class="sps-action-cell"><?=sps_admin_content_actions($kind,$position,$rows,$edit)?></td></tr>
    <?php endforeach; if (!$shown): ?><tr><td colspan="2">Материалы не найдены.</td></tr><?php endif; ?>
    </tbody></table></section><?php
}
function sps_admin_catalog_form(string $kind,?array $current=null): void {
    global $Config,$status;
    $type=sps_admin_catalog_type($kind);$h='sps_panel_h';$edit=$current!==null;
    $row=$current['row'] ?? [];$cfg=$current['config'] ?? [];$id=$current['id'] ?? null;
    $title=$kind==='experts'?($cfg[1] ?? $row[1] ?? ''):($row[1] ?? '');
    ?><section class="content"><form name="forma" method="post" action="<?=$h(sps_admin_module_url($kind))?>" data-sps-catalog-editor class="sps-publication-editor sps-catalog-editor">
    <?=sps_admin_csrf_input()?><input type="hidden" name="act" value="<?=$edit?'edblock':'addblock'?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?=$h($id)?>">
        <?php if ($kind!=='experts') echo sps_editor_card_revision_input($kind,$id); ?>
    <?php endif; ?>
    <div class="page-editor-toolbar"><button type="submit">Сохранить</button><a href="<?=$h(sps_admin_module_url($kind))?>">К списку</a></div>
    <h2><?=$h($type['title'])?></h2>
    <div class="settings-grid">
    <?=sps_admin_catalog_input($type['title_field'],match($kind){'experts'=>'Ф.И.О.','gratitude'=>'Название компании','advantages'=>'Название компетенции',default=>'Название документа'},$title,true)?>
    <?php if (sps_content_visibility_column($kind)!==null): ?><label>Видимость <?=sps_content_visibility_select($kind,$row)?></label><?php endif; ?>
    <?php if ($kind==='documents'): ?><label>Раздел <select name="doc_group">
        <?php foreach (sps_site_doc_groups() as $key=>$label): ?><option value="<?=$h($key)?>"<?=sps_document_group($row)===$key?' selected':''?>><?=$h($label)?></option><?php endforeach; ?>
        </select></label>
        <?=sps_admin_catalog_file_field('link_doc','Адрес документа',$row[2] ?? '')?>
    <?php elseif ($kind==='gratitude'): ?>
        <?=sps_admin_catalog_file_field('link_file','Адрес файла отзыва',$row[3] ?? '')?>
    <?php elseif ($kind==='experts'): ?>
        <?=sps_admin_catalog_input('speciality','Звание / специальность',$cfg[2] ?? '')?>
        <?=sps_admin_catalog_input('qualification','Квалификация',$cfg[4] ?? '')?>
        <?=sps_admin_catalog_input('job_title','Должность',$cfg[9] ?? '')?>
        <label>Направление экспертной деятельности <textarea name="area_activity" rows="3"><?=$h(sps_admin_catalog_value($cfg[5] ?? ''))?></textarea></label>
        <label><span><input type="checkbox" name="show_data" value="y"<?=(!$edit || ($cfg[8] ?? '')==='1')?' checked':''?>> Выводить полную информацию</span></label>
        <label><span><input type="checkbox" name="show_content" value="x"<?=($cfg[10] ?? '')==='1'?' checked':''?>> Выводить описание в превью</span></label>
    <?php endif; ?>
    </div>
    <?php if ($type['image']!==null):
        $default=match($kind){'advantages'=>'/modules/advantages/default.jpg','gratitude'=>'/modules/gratitude/skr.jpg',default=>''};
        $image=$kind==='experts'?($cfg[3] ?? ''):($row[$type['image']] ?? $default);
        echo sps_admin_catalog_media_field($kind,$image);
    endif; ?>
    <?php if (in_array($kind,['documents','experts'],true)): ?>
        <div class="sps-publication-body"><h2><?=$kind==='experts'?'Краткое описание':'Описание документа'?></h2>
        <textarea class="editor" name="<?=$kind==='experts'?'prev_content':'content'?>" rows="12" cols="80"><?=$h($current['body'] ?? '')?></textarea></div>
    <?php endif; ?>
    <?php if ($kind==='experts'):
        require_once DR.'/modules/experts/document-form.php';
        require_once DR.'/modules/experts/publications.php';
        echo sps_expert_document_fields($row,$cfg).sps_expert_publications_field($id);
    endif; ?>
    <div class="page-editor-toolbar"><button type="submit">Сохранить</button><a href="<?=$h(sps_admin_module_url($kind))?>">К списку</a></div>
    </form></section>
    <script src="/modules/site-editor/editor-guard.js?v=3" defer></script>
    <?php if (in_array($kind,['documents','experts'],true) && $Config->wysiwyg && Module::isWysiwyg($Config->wysiwyg))
        require Module::pathRun($Config->wysiwyg,'wysiwyg');
}
function sps_admin_catalog_screen(string $kind,string $act,$selectedRow=null): void {
    if (in_array($act,['cfg','addcfg','settings','addsettings'],true)) {
        require_once __DIR__.'/admin-module-settings.php';
        sps_admin_module_settings_screen($kind,$act);return;
    }
    try {
        if (in_array($act,['addblock','edblock'],true)) {
            sps_admin_post();
            if (!is_resource($selectedRow['lock'] ?? null)) throw new RuntimeException('Не удалось открыть раздел для записи.');
            $id=sps_admin_catalog_save($kind,$act==='edblock',$_POST);
            $_SESSION['catalog_notice'][$kind]='Карточка сохранена.';
            header('Location: '.sps_admin_catalog_edit_url($kind,$id),true,303);exit;
        }
        if (isset($_SESSION['catalog_notice'][$kind])) {
            echo '<p role="status">'.sps_panel_h($_SESSION['catalog_notice'][$kind]).'</p>';
            unset($_SESSION['catalog_notice'][$kind]);
        }
        if ($act==='index') sps_admin_catalog_list($kind);
        elseif ($act==='add_block') sps_admin_catalog_form($kind);
        elseif ($act==='editor') sps_admin_catalog_form($kind,sps_admin_catalog_read($kind,sps_admin_catalog_find($kind,sps_admin_catalog_rows($kind),$_GET)));
        else {http_response_code(404);echo '<p role="alert">Действие не найдено.</p>';}
    } catch (Throwable $error) {
        $known=$error instanceof RuntimeException || $error instanceof InvalidArgumentException || $error instanceof JsonException;
        http_response_code($error instanceof InvalidArgumentException || $error instanceof JsonException?422:($known?409:500));
        if (!$known) error_log('SPS: catalog editor failed: '.get_class($error));
        echo '<p role="alert">'.sps_panel_h($known?$error->getMessage():'Не удалось обработать карточку.').'</p>';
        echo '<p><a href="'.sps_panel_h(sps_admin_module_url($kind)).'">К списку материалов</a></p>';
    }
}
