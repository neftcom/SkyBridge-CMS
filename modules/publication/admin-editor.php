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
    if ($kind==='events') {
        require_once dirname(__DIR__).'/news-digest/event-candidates.php';
        $candidates=sps_digest_event_candidates();
        echo '<section class="content"><p><a href="module.php?module=news-digest&amp;filter=pending">Проверить источники анонсов</a></p>';
        if ($candidates) {
            echo '<h2>Анонсы на проверке</h2><ul>';
            foreach ($candidates as $candidateId=>$candidate) {
                $label=$candidate['title'].(($candidate['event_date'] ?? '')!==''?' — '.$candidate['event_date']:' — уточнить дату');
                echo '<li>'.$h($label).' <a href="module.php?module=events&amp;act=add_block&amp;candidate='.rawurlencode($candidateId).'">Подготовить анонс</a></li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }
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
function sps_admin_publication_candidate(string $kind): array {
    $candidateId=$_GET['candidate'] ?? '';
    if (!is_string($candidateId)) throw new InvalidArgumentException('Некорректный материал источника.');
    if ($candidateId==='') return [];
    if ($kind==='newstape') {
        require_once dirname(__DIR__).'/news-digest/drafts.php';
        if (isset(sps_digest_published_news()[$candidateId])) throw new RuntimeException('Новость уже опубликована.');
        $candidate=sps_digest_ready_candidate($candidateId);
        $draft=$candidate['draft'];
        $article=sps_article_empty(sps_digest_draft_html($draft));
        $article['summary']=$draft['summary'];
        $article['seo']=['phrase'=>$draft['phrase'],'title'=>$draft['seo_title'],'description'=>$draft['description']];
        return ['candidate'=>$candidate,'candidateId'=>$candidateId,'article'=>$article,'title'=>$draft['title'],
            'source'=>$candidate['url']];
    }
    if ($kind==='events') {
        require_once dirname(__DIR__).'/news-digest/event-candidates.php';
        $candidate=sps_digest_event_candidate($candidateId);
        $date='';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$candidate['event_date'] ?? ''))
            $date=substr($candidate['event_date'],8,2).'.'.substr($candidate['event_date'],5,2).'.'.substr($candidate['event_date'],0,4);
        return ['title'=>$candidate['title'],'source'=>$candidate['url'],'date'=>$date,
            'id'=>'event-'.substr(hash('sha256',$candidate['url']),0,24),
            'article'=>sps_article_empty('<p>'.sps_panel_h($candidate['source_text'] ?? $candidate['title']).'</p>')];
    }
    throw new InvalidArgumentException('Материал источника не относится к этому разделу.');
}
function sps_admin_publication_form(string $kind,?array $current=null): void {
    global $Config,$status;
    $h='sps_panel_h';$type=sps_admin_publication_type($kind);$edit=$current!==null;
    $candidate=$edit?[]:sps_admin_publication_candidate($kind);
    $row=$current['row'] ?? [];$event=$current['event'] ?? [];
    $article=$current['article'] ?? $candidate['article'] ?? null;
    $id=$current['id'] ?? $candidate['id'] ?? ($kind==='events'?uniqid():(string)time());
    $title=$current['title'] ?? $candidate['title'] ?? '';
    $date=$current['date'] ?? $candidate['date'] ?? ($kind==='events'?'':date('d.m.Y'));
    $source=$kind==='events'?($event['link_source'] ?? $candidate['source'] ?? ''):($row[6] ?? $candidate['source'] ?? '');
    $file=$kind==='events'?($event['link_file'] ?? ''):($row[3] ?? '');
    $video=$row[$kind==='jobs'?2:4] ?? '';
    $approval=$candidate['candidate'] ?? null;
    $submit=$approval?'Согласовать и опубликовать':'Сохранить';
    $rss=$kind==='events'?($event['data_for_rss'] ?? ''):($row[$type['rss']] ?? date('D, d M Y'));
    $clock=$kind==='events'?($event['time_for_rss'] ?? ''):($row[$type['rss']+1] ?? date('H:i:s O'));
    ?><section class="content"><form name="forma" data-sps-editor class="sps-publication-editor" method="post" action="<?=$h(sps_admin_module_url($kind))?>">
    <?=sps_admin_csrf_input().sps_admin_publication_hidden('act',$edit?'edblock':'addblock')?>
    <?php if ($edit): ?>
    <?=sps_editor_publication_revision_input($kind,$id).sps_admin_publication_hidden($kind==='events'?'nom_file':'id_old',$id)?>
    <?php endif; ?>
    <?=sps_admin_publication_hidden('data_for_rss',$rss).sps_admin_publication_hidden('time_for_rss',$clock)?>
    <?php if ($kind==='newstape'): ?><?=sps_admin_publication_hidden('rss_candidate',$candidate['candidateId'] ?? '')?><?php endif; ?>
    <?php if ($approval): ?><?=sps_admin_publication_hidden('rss_candidate_revision',sps_digest_candidate_revision($approval))?><?php endif; ?>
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
    <?php if ($approval): ?>
    <?php if ($approval['url']!==''): ?><p><a href="<?=$h($approval['url'])?>" target="_blank" rel="noopener noreferrer">Проверить оригинал источника</a></p><?php endif; ?>
    <?php if ($approval['url']==='' || sps_digest_manual($approval)): ?><details><summary>Исходный текст редактора</summary><p><?=$h($approval['source_text'] ?? '')?></p></details><?php endif; ?>
    <p><label><input type="checkbox" name="candidate_approved" value="1" required> Проверил исходный источник и согласовал окончательный текст для публикации</label></p>
    <?php endif; ?>
    <div class="page-editor-toolbar"><button type="submit"><?=$h($submit)?></button><a href="<?=$h(sps_admin_module_url($kind))?>">К списку</a></div>
    </form></section><script type="module" src="/modules/publication/admin-editor.js?v=1"></script>
    <?php require DR.'/templates/admin/components/wysiwyg.php';
}
function sps_admin_publication_publish_channels(string $id): array {
    $messages=[];
    foreach (['telegram'=>'Telegram','max'=>'MAX'] as $service=>$label) {
        try {
            require_once DR.'/modules/'.$service.'/client.php';
            if (sps_tg_settings($service)['auto']) $messages[]=sps_tg_publish($id,$service==='max'?'sps_max_news_send':'sps_tg_api',$service);
        } catch (Throwable $error) {$messages[]=$label.': '.($error instanceof RuntimeException||$error instanceof InvalidArgumentException?$error->getMessage():'Не удалось подтвердить отправку.');}
    }
    return $messages;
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
            if ($kind==='newstape' && $act==='addblock') {
                flock($selectedRow['lock'],LOCK_UN);
                $message.=' '.implode(' ',sps_admin_publication_publish_channels($id));
            }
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
