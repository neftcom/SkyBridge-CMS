<?php
if (!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/admin-records.php';
require_once __DIR__.'/catalog.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/article-form.php';
require_once dirname(__DIR__).'/newstape/media-form.php';

function sps_admin_publication_hidden(string $name,$value): string {
    return '<input type="hidden" name="'.sps_panel_h($name).'" value="'.sps_panel_h($value).'">';
}
function sps_admin_publication_input(string $name,string $label,$value,bool $required=false,?string $id=null): string {
    $value=html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8');
    return '<label>'.sps_panel_h($label).' <input type="text" name="'.sps_panel_h($name).'" value="'.sps_panel_h($value).'"'
        .($required?' required':'').($id!==null?' id="'.sps_panel_h($id).'"':'').'></label>';
}
function sps_admin_publication_list(string $kind): void {
    $h='sps_panel_h';$lines=sps_admin_publication_lines($kind);$count=count($lines);
    $query=$_GET['q'] ?? '';
    if (!is_string($query) || strlen($query)>512 || !preg_match('//u',$query)) $query='';
    $query=trim($query);
    $section=sps_feed_section($kind);
    $shown=0;
    ?><section class="content"><div class="page-editor-toolbar">
    <form method="get" action="module.php" class="sps-publication-search">
    <?=sps_admin_publication_hidden('module',$kind)?><input type="search" name="q" value="<?=$h($query)?>" placeholder="Поиск по названию или ID" aria-label="Поиск публикаций">
    <button type="submit">Найти</button><?php if ($query!==''): ?> <a href="<?=$h(sps_admin_module_url($kind))?>">Сбросить</a><?php endif; ?></form></div>
    <p><a href="files.php?act=trash">Корзина</a></p>
    <table class="tables"><thead><tr><th>Материал</th><th class="sps-action-cell">Действия</th></tr></thead><tbody>
    <?php foreach (array_reverse($lines,true) as $position=>$line):
        $id=sps_admin_publication_id($kind,$line);
        if (!System::validPath($id)) continue;
        try {$meta=sps_admin_publication_meta($kind,$id,$line);}
        catch (Throwable $error) {
            echo '<tr><td colspan="2" role="alert">Недоступен материал '.$h($id).'</td></tr>';continue;
        }
        $title=sps_text($meta['title']);
        if ($query!=='' && preg_match('~'.preg_quote($query,'~').'~iu',$title.' '.$id)!==1) continue;
        $shown++;
        $edit=sps_admin_publication_edit_url($kind,$id);
        $public='';
        if ($section) {
            $public='/'.rawurlencode($section->id);
            $public.=$kind==='events'?'/'.rawurlencode($id):'?'.(['newstape'=>'id-news','jobs'=>'id-jobs','scientific'=>'id-scientific'][$kind]).'='.rawurlencode($id);
        }
        ?>
        <tr><td><a class="sps-publication-title" href="<?=$h($edit)?>"><?=$h($title)?></a>
        <div class="comment"><?php if ($kind==='jobs'): ?><?=$h(sps_job_topics()[sps_job_topic($meta['row'])]['label'])?> · <?php endif; ?>
        <?php if ($meta['date']!==''): ?><?=$h(sps_text($meta['date']))?> · <?php endif; ?>
        <?php if ($meta['modified']>0): ?>Изменено <?=$h(date('d.m.Y H:i',$meta['modified']))?> · <?php endif; ?>
        <?php if ($public!==''): ?><a href="<?=$h($public)?>" target="_blank" rel="noopener">На сайте ↗</a><?php endif; ?></div></td>
        <td class="sps-action-cell"><?=sps_admin_content_actions($kind,$position,$lines,$edit)?></td></tr>
    <?php endforeach; if (!$shown): ?><tr><td colspan="2">Материалы не найдены.</td></tr><?php endif; ?>
    </tbody></table></section><?php
}
function sps_admin_publication_form(string $kind,?array $current=null): void {
    global $Config,$status;
    $h='sps_panel_h';$type=sps_admin_publication_type($kind);$edit=$current!==null;
    if (isset($_GET['candidate'])) throw new DomainException('Импорт выполняется только в конструкторе.');
    $row=$current['row'] ?? [];$event=$current['event'] ?? [];
    $article=$current['article'] ?? null;
    $id=$current['id'] ?? ($kind==='events'?uniqid():(string)time());
    $title=$current['title'] ?? '';
    $date=$current['date'] ?? ($kind==='events'?'':date('d.m.Y'));
    $source=$kind==='events'?($event['link_source'] ?? ''):($row[6] ?? '');
    $file=$kind==='events'?($event['link_file'] ?? ''):($row[3] ?? '');
    $video=$row[$kind==='jobs'?2:4] ?? '';
    $submit='Сохранить';
    $rss=$kind==='events'?($event['data_for_rss'] ?? ''):($row[$type['rss']] ?? date('D, d M Y'));
    $clock=$kind==='events'?($event['time_for_rss'] ?? ''):($row[$type['rss']+1] ?? date('H:i:s O'));
    ?><section class="content"><form name="forma" data-sps-editor class="sps-publication-editor" method="post" action="<?=$h(sps_admin_module_url($kind))?>">
    <?=sps_admin_csrf_input().sps_admin_publication_hidden('act',$edit?'edblock':'addblock')?>
    <?php if ($edit): ?>
    <?=sps_editor_publication_revision_input($kind,$id).sps_admin_publication_hidden($kind==='events'?'nom_file':'id_old',$id)?>
    <?php endif; ?>
    <?=sps_admin_publication_hidden('data_for_rss',$rss).sps_admin_publication_hidden('time_for_rss',$clock)?>
    <?php require_once DR.'/system/core/catalogs.php'; if (cms_catalog_supported($kind)): $catalogForm=cms_catalog_form($kind,$edit?$id:null); require DR.'/templates/admin/components/catalog-membership.php'; endif; ?>
    <div class="page-editor-toolbar">
    <a href="<?=$h(sps_admin_module_url($kind))?>">К списку</a>
    <?php if (!$approval): ?><button type="submit">Сохранить</button><?php endif; ?>
    <?php if ($kind==='events' && $edit): ?><a href="history.php?kind=events&amp;id=<?=rawurlencode($id)?>" target="_blank" rel="noopener">История правок</a><?php endif; ?>
    </div>
    <div class="settings-grid">
    <?=sps_admin_publication_input($type['title'],'Название',$title,true,$kind==='events'?'header':null)?>
    <div><?=sps_admin_publication_input($type['id'],'Идентификатор (адрес)',$id,true,$kind==='events'?'id':null)?>
    <?php if ($kind==='events'): ?><button type="button" data-publication-generate>Из названия</button><?php endif; ?></div>
    <?php if ($type['date']!==null): ?><?=sps_admin_publication_input($type['date'],$kind==='events'?'Дата мероприятия (дд.мм.гггг)':'Дата публикации',$date,$kind==='events')?><?php endif; ?>
    </div>
    <div class="sps-publication-body"><h2>Содержание</h2>
    <textarea class="editor" name="content" rows="14" cols="80"<?=$kind==='newstape'?' data-news-content':''?>><?=$h($article['source_html'] ?? '')?></textarea>
    <?php if ($kind!=='events') echo sps_article_form($kind,$article,$edit?$id:null); ?>
    </div>
    <h2>Изображение и материалы</h2>
    <table class="tblform"><tbody>
    <?php if ($kind==='newstape'): ?>
        <?=sps_news_media_form($row).sps_news_related_form($row)?>
    <?php elseif ($kind==='jobs'): ?>
        <?=sps_pub_cover_form($kind,'link_prev',$row[3]??'',$title)?>
    <?php else: ?>
        <?=sps_pub_cover_form($kind,$kind==='events'?'link_img':'link_prev',$kind==='events'?($event['link_img'] ?? ''):($row[5] ?? ''),$title)?>
        <tr><td>Файл</td><td><?=sps_admin_publication_input('link_file','Адрес файла',$file,false,'publication-file')?>
        <button type="button" data-publication-file>Из файлов сайта</button></td></tr>
    <?php endif; ?>
    <?php if ($kind!=='events'): ?><tr><td>Видео</td><td><?=sps_admin_publication_input('link_video','Адрес видео',$video)?></td></tr><?php endif; ?>
    <?php if (in_array($kind,['newstape','events'],true)): ?><tr><td>Источник</td><td><?=sps_admin_publication_input('link_source','Адрес источника',$source)?></td></tr><?php endif; ?>
    </tbody></table>
    <?php if ($kind==='events'): ?><details class="settings-advanced"><summary>SEO</summary><div class="settings-grid">
    <?=sps_admin_publication_input('title_event','Заголовок SEO',$event['title_event'] ?? '')?>
    <label>Ключевые слова <textarea name="keywords_event" rows="3"><?=$h(html_entity_decode($event['keywords_event'] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'))?></textarea></label>
    <label>Описание <textarea name="description_event" rows="3"><?=$h(html_entity_decode($event['description_event'] ?? '',ENT_QUOTES|ENT_HTML5,'UTF-8'))?></textarea></label>
    </div></details><?php endif; ?>
    <div class="page-editor-toolbar"><button type="submit"><?=$h($submit)?></button><a href="<?=$h(sps_admin_module_url($kind))?>">К списку</a></div>
    </form></section><script type="module" src="/modules/publication/admin-editor.js?v=1"></script>
    <?php require DR.'/templates/admin/components/wysiwyg.php';
}
function sps_admin_publication_screen(string $kind,string $act,$selectedRow=null): void {
    if (in_array($act,['cfg','addcfg','info'],true)) {
        require_once DR.'/system/admin-module-settings.php';
        sps_admin_module_settings_screen($kind,$act);return;
    }
    try {
        if ($act==='addblock' || $act==='edblock') {
            sps_admin_post();
            if (!is_resource($selectedRow['lock'] ?? null)) throw new RuntimeException('Не удалось открыть раздел для записи.');
            $id=sps_admin_publication_save($kind,$act==='edblock',$_POST,$selectedRow['pages_lock'] ?? null);
            $message='Материал сохранен.';
            $_SESSION['publication_notice'][$kind]=trim($message);
            header('Location: '.sps_admin_publication_edit_url($kind,$id),true,303);exit;
        }
        if (isset($_SESSION['publication_notice'][$kind])) {
            echo '<p role="status">'.sps_panel_h($_SESSION['publication_notice'][$kind]).'</p>';
            unset($_SESSION['publication_notice'][$kind]);
        }
        if ($act==='index') sps_admin_publication_list($kind);
        elseif ($act==='add_block') sps_admin_publication_form($kind);
        elseif ($act==='editor') sps_admin_publication_form($kind,sps_admin_publication_read($kind,sps_admin_publication_find($kind,sps_admin_publication_lines($kind),$_GET)));
        else {http_response_code(404);echo '<p role="alert">Действие не найдено.</p>';}
    } catch (Throwable $error) {
        $known=$error instanceof RuntimeException||$error instanceof InvalidArgumentException||$error instanceof JsonException;
        http_response_code($error instanceof InvalidArgumentException||$error instanceof JsonException?422:($known?409:500));
        if (!$known) error_log('SPS: publication editor failed: '.get_class($error));
        echo '<p role="alert">'.sps_panel_h($known?$error->getMessage():'Не удалось обработать материал.').'</p>';
        echo '<p><a href="'.sps_panel_h(sps_admin_module_url($kind)).'">К списку материалов</a></p>';
    }
}
