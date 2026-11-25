<?php
// Shared editorial record adapter. Existing publication formats and history
// remain authoritative; no migration of published data is necessary.
require_once dirname(__DIR__).'/site-editor/article.php';
require_once dirname(__DIR__,2).'/system/editor-revision.php';
require_once __DIR__.'/covers.php';
require_once dirname(__DIR__).'/newstape/storage.php';
require_once dirname(__DIR__).'/newstape/attachments.php';
require_once dirname(__DIR__).'/events/save.php';

function sps_admin_publication_types(): array {
    return [
        'newstape'=>['label'=>'Новость','id'=>'id_news','title'=>'name_news','date'=>'data_news','rss'=>7,'modified'=>9],
        'jobs'=>['label'=>'Работа','id'=>'id_jobs','title'=>'name_jobs','date'=>null,'rss'=>4,'modified'=>6],
        'scientific'=>['label'=>'Научный материал','id'=>'id_development','title'=>'name_development','date'=>'data_development','rss'=>6,'modified'=>8],
        'events'=>['label'=>'Анонс','id'=>'id_event','title'=>'name_event','date'=>'data_event','rss'=>null,'modified'=>null]
    ];
}
function sps_admin_publication_type(string $kind): array {
    return sps_admin_publication_types()[$kind] ?? throw new InvalidArgumentException('Неизвестный раздел публикаций.');
}
function sps_admin_publication_lines(string $kind): array {
    sps_admin_publication_type($kind);
    $lines=explode("\n",sps_editor_revision_file(sps_module_data($kind).'/list.dat'));
    if (end($lines)==='') array_pop($lines);
    return array_map(static fn($line)=>rtrim($line,"\r"),$lines);
}
function sps_admin_publication_id(string $kind,string $line): string {
    return $kind==='events'?$line:explode('^',$line,2)[0];
}
function sps_admin_publication_find(string $kind,array $lines,array $query): array {
    // Old bookmarks use str/nom_file. New links always use the stable ID.
    $explicit=array_key_exists('id',$query) || ($kind==='events' && array_key_exists('nom_file',$query));
    if ($explicit) $id=$query['id'] ?? $query['nom_file'] ?? null;
    else {
        $position=$query['str'] ?? null;
        if ((!is_string($position) && !is_int($position)) || ($position=filter_var($position,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]))===false
            || !isset($lines[$position])) throw new InvalidArgumentException('Выберите материал из списка.');
        $id=sps_admin_publication_id($kind,$lines[$position]);
    }
    if (!System::validPath($id)) throw new InvalidArgumentException('Некорректный идентификатор материала.');
    $matches=[];
    foreach ($lines as $pos=>$line) if (sps_admin_publication_id($kind,$line)===$id) $matches[$pos]=$line;
    if (count($matches)!==1) throw new RuntimeException('Материал не найден или его идентификатор неоднозначен.');
    $position=array_key_first($matches);
    return ['id'=>$id,'position'=>$position,'line'=>$matches[$position]];
}
function sps_admin_publication_edit_url(string $kind,string $id): string {
    sps_admin_publication_type($kind);
    if (!System::validPath($id)) throw new InvalidArgumentException('Некорректный идентификатор материала.');
    return 'module.php?module='.rawurlencode($kind).'&act=editor&id='.rawurlencode($id);
}
function sps_admin_publication_meta(string $kind,string $id,string $line): array {
    $type=sps_admin_publication_type($kind);
    if (!System::validPath($id)) throw new InvalidArgumentException('Некорректный идентификатор материала.');
    if ($kind==='events') {
        $fields=sps_event_record_decode(sps_editor_revision_file(sps_module_data($kind).'/cfg_'.$id.'.dat'));
        return ['row'=>[],'event'=>$fields,'title'=>$fields['name_event'],'date'=>$fields['data_event'],'modified'=>(int)$fields['last_edit_date']];
    }
    $row=explode('^',$line);
    return ['row'=>$row,'event'=>[],'title'=>$row[1] ?? '','date'=>$type['date']===null?'':($row[2] ?? ''),'modified'=>(int)($row[$type['modified']] ?? 0)];
}
function sps_admin_publication_read(string $kind,array $selected): array {
    $id=$selected['id'];$dir=sps_module_data($kind);
    $meta=sps_admin_publication_meta($kind,$id,$selected['line']);
    $body=sps_editor_revision_file($dir.($kind==='events'?'/content_'.$id.'.dat':'/txt-'.$id.'.dat'));
    return $selected+$meta+['article'=>$kind==='events'?sps_article_empty($body):sps_article_decode($body)];
}
function sps_admin_publication_text($value,string $label,bool $required=false,bool $row=true): string {
    if (!is_string($value) || !preg_match('//u',$value) || preg_match('/[\x00-\x1f\x7f]/',$value)
        || ($row && str_contains($value,'^'))) throw new InvalidArgumentException('Проверьте поле «'.$label.'».');
    $value=trim($value);
    if ($required && $value==='') throw new InvalidArgumentException('Заполните поле «'.$label.'».');
    // Browser fields contain decoded text; the storage contract uses escaped values.
    return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function sps_admin_publication_link($value,string $label): string {
    $url=sps_article_video_field($value);
    if ($url===null) throw new InvalidArgumentException('Проверьте адрес в поле «'.$label.'».');
    return $url;
}
// Caller owns the section write lock and revision check in admin-content.php.
// The existing domain writers preserve attachment ownership, history and receipts.
function sps_admin_publication_save(string $kind,bool $edit,array $post): string {
    $type=sps_admin_publication_type($kind);
    $id=$post[$type['id']] ?? null;
    if (!System::validPath($id)) throw new InvalidArgumentException('Некорректный идентификатор материала.');
    $old=null;$previous=null;$row=[];$event=[];
    if ($edit) {
        $old=$post[$kind==='events'?'nom_file':'id_old'] ?? null;
        sps_editor_revision_require(sps_editor_publication_revision($kind,$old),$post['publication_revision'] ?? null);
        $previous=sps_admin_publication_read($kind,sps_admin_publication_find($kind,sps_admin_publication_lines($kind),['id'=>$old]));
        $row=$previous['row'];$event=$previous['event'];
    }
    $name=sps_admin_publication_text($post[$type['title']] ?? null,'Название',true,$kind!=='events');
    $content=$post['content'] ?? null;
    if (!is_string($content)) throw new InvalidArgumentException('Проверьте содержание материала.');
    $date=$type['date']===null?'':sps_admin_publication_text($post[$type['date']] ?? '', 'Дата',$kind==='events',$kind!=='events');
    // Publication timestamps are server-owned; an edit retains the original RSS date.
    $rss=$kind==='events'?($event['data_for_rss'] ?? null):($row[$type['rss']] ?? null);
    $clock=$kind==='events'?($event['time_for_rss'] ?? null):($row[$type['rss']+1] ?? null);
    $rss=$rss ?? date('D, d M Y');$clock=$clock ?? date('H:i:s O');
    if (preg_match('/[\r\n^]/',$rss.$clock)) throw new RuntimeException('Повреждены параметры даты публикации.');
    $now=(string)time();
    if ($kind==='events') {
        $cover=sps_pub_cover_field($post['link_img'] ?? '',$kind);
        [$mime,$size]=sps_news_cover_info(html_entity_decode($cover,ENT_QUOTES|ENT_HTML5,'UTF-8'));
        $record=['name_event'=>$name,'link_img'=>$cover,'imagetype'=>$mime,'length'=>(string)$size,
            'link_file'=>sps_admin_publication_link($post['link_file'] ?? '','Файл'),
            'link_source'=>sps_admin_publication_link($post['link_source'] ?? '','Источник'),
            'data_for_rss'=>$rss,'time_for_rss'=>$clock,'data_event'=>$date,'last_edit_date'=>$now];
        foreach (['title_event'=>'Заголовок SEO','keywords_event'=>'Ключевые слова','description_event'=>'Описание SEO'] as $key=>$label)
            $record[$key]=sps_admin_publication_text($post[$key] ?? '',$label,false,false);
        sps_event_save($old,$id,sps_event_record_encode($record),$content);
    } else {
        $video=sps_admin_publication_link($post['link_video'] ?? '','Видео');
        if ($kind==='jobs') {
            $cover=sps_job_photo_field($post['link_prev'] ?? '');
            [$size,$mime]=sps_job_photo_meta($cover);
            $topic=sps_job_topic_input($post['job_topic'] ?? null,$row ?: [$id,$name]);
            $fields=[$id,$name,$video,$cover,$rss,$clock,$now,$size,$mime,$topic,''];
        } else {
            $cover=sps_pub_cover_field($post['link_prev'] ?? '',$kind);
            $file=sps_admin_publication_link($post['link_file'] ?? '','Файл');
            $fields=[$id,$name,$date,$file,$video,$cover];
            if ($kind==='newstape') $fields[]=sps_admin_publication_link($post['link_source'] ?? '','Источник');
            array_push($fields,$rss,$clock,$now);
            if ($kind==='newstape') {
                [$mime,$size]=sps_news_cover_info(html_entity_decode($cover,ENT_QUOTES|ENT_HTML5,'UTF-8'));
                array_push($fields,(string)$size,$mime,sps_news_attachment_column($post,$old));
            }
            $fields[]='';
        }
        foreach ($fields as $field) if (preg_match('/[\r\n^]/',(string)$field))
            throw new InvalidArgumentException('В полях карточки недопустимы переносы строк и знак ^.');
        $line=implode('^',$fields);
        if ($kind==='newstape') {
            sps_news_save($old,$id,$line,$content,$post['related_json'] ?? null,$edit?null:($post['rss_candidate'] ?? null),$post);
        } else {
            $article=sps_article_from_form($content,$post,$previous['article'] ?? null);
            sps_article_save_row(sps_module_data($kind),$id,$old,$line,sps_article_bytes($article));
        }
    }
    sps_editor_draft_after_publish($kind,$post);
    return $id;
}
