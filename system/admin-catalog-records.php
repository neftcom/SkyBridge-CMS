<?php
// One record adapter for the four catalog sections. Domain writers retain their
// storage format and locking contract; this layer owns validation and IDs.
require_once __DIR__.'/admin-content.php';
require_once dirname(__DIR__).'/modules/site-editor/article.php';

function sps_admin_catalog_types(): array {
    return [
        'documents'=>['title'=>'Документ','title_field'=>'name_doc','image'=>null],
        'experts'=>['title'=>'Специалист','title_field'=>'name_experts','image'=>3],
        'advantages'=>['title'=>'Компетенция','title_field'=>'txt_content','image'=>2],
        'gratitude'=>['title'=>'Отзыв','title_field'=>'name_company','image'=>2]
    ];
}
function sps_admin_catalog_type(string $kind): array {
    return sps_admin_catalog_types()[$kind] ?? throw new InvalidArgumentException('Неизвестный раздел материалов.');
}
function sps_admin_catalog_rows(string $kind): array {
    sps_admin_catalog_type($kind);
    [, $rows]=sps_content_index_read(sps_module_data($kind).'/list.dat');
    return $rows;
}
function sps_admin_catalog_find(string $kind,array $rows,array $query): array {
    sps_admin_catalog_type($kind);
    if (array_key_exists('id',$query)) $id=$query['id'];
    else {
        $position=$query['str'] ?? null;
        if ((!is_string($position) && !is_int($position))
            || ($position=filter_var($position,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]))===false
            || !isset($rows[$position])) throw new InvalidArgumentException('Выберите карточку из списка.');
        $id=explode('^',$rows[$position],2)[0];
    }
    if (!System::validPath($id)) throw new InvalidArgumentException('Некорректный идентификатор карточки.');
    $matches=[];
    foreach ($rows as $position=>$line)
        if (explode('^',$line,2)[0]===$id) $matches[$position]=$line;
    if (count($matches)!==1) throw new RuntimeException('Карточка удалена или изменена.');
    $position=array_key_first($matches);
    return ['id'=>$id,'position'=>$position,'row'=>explode('^',$matches[$position])];
}
function sps_admin_catalog_edit_url(string $kind,string $id): string {
    sps_admin_catalog_type($kind);
    if (!System::validPath($id)) throw new InvalidArgumentException('Некорректный идентификатор карточки.');
    return 'module.php?module='.rawurlencode($kind).'&act=editor&id='.rawurlencode($id);
}
function sps_admin_catalog_read(string $kind,array $selected): array {
    $id=$selected['id'];$dir=sps_module_data($kind);
    if ($kind==='documents') $selected['body']=sps_editor_revision_file($dir.'/txt-'.$id.'.dat');
    elseif ($kind==='experts') {
        require_once __DIR__.'/record-fields.php';
        $bytes=sps_editor_revision_file($dir.'/cfg-'.$id.'.dat');
        $selected['config']=sps_fields_decode($bytes,['cfg_file'])['cfg_file'] ?? [];
        $selected['body']=sps_editor_revision_file($dir.'/prev-'.$id.'.dat');
    }
    return $selected;
}
function sps_admin_catalog_text($value,string $label,bool $required=false): string {
    if (!is_string($value) || !preg_match('//u',$value) || preg_match('/[\x00-\x1f\x7f^]/',$value))
        throw new InvalidArgumentException('Проверьте поле «'.$label.'».');
    $value=trim($value);
    if ($required && $value==='') throw new InvalidArgumentException('Заполните поле «'.$label.'».');
    return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function sps_admin_catalog_link($value,string $label,string $previous=''): string {
    if (!is_string($value)) throw new InvalidArgumentException('Проверьте поле «'.$label.'».');
    // Do not silently break an unchanged historical link while editing other
    // metadata. New links must pass the same URL rules as publication links.
    $decoded=html_entity_decode($previous,ENT_QUOTES|ENT_HTML5,'UTF-8');
    if ($value===$decoded && !preg_match('/[\r\n\x00^]/',$previous)) return $previous;
    $link=sps_article_video_field($value);
    if ($link===null) throw new InvalidArgumentException('Проверьте адрес в поле «'.$label.'».');
    return $link;
}
// Called under the existing section write lock. No position is accepted as a
// write target. Revisions also protect visibility and the description file.
function sps_admin_catalog_save(string $kind,bool $edit,array $post): string {
    global $status;
    $type=sps_admin_catalog_type($kind);
    $id=null;$row=[];$current=null;
    if ($edit) {
        $id=$post['id'] ?? null;
        $token=$kind==='experts'?'profile_revision':'content_revision';
        sps_editor_revision_require(sps_editor_card_revision($kind,$id),$post[$token] ?? null);
        $current=sps_admin_catalog_read($kind,sps_admin_catalog_find($kind,sps_admin_catalog_rows($kind),['id'=>$id]));
        $row=$current['row'];
    }
    if ($kind==='experts') {
        // The expert domain writer reads the existing POST contract, including
        // certificates and publication selections; do not fork that logic.
        require_once dirname(__DIR__).'/modules/experts/document-form.php';
        require_once dirname(__DIR__).'/modules/experts/publications.php';
        require_once dirname(__DIR__).'/modules/experts/save.php';
        if ($post!==$_POST) throw new LogicException('Expert save requires the current validated request.');
        return sps_expert_save(!$edit);
    }
    $title=sps_admin_catalog_text($post[$type['title_field']] ?? null,'Название',true);
    if ($kind==='documents') {
        $body=$post['content'] ?? null;
        if (!is_string($body)) throw new InvalidArgumentException('Проверьте описание документа.');
        if ($body!==($current['body'] ?? null)) {
            require_once __DIR__.'/editor-html.php';sps_editor_html_validate($body);
        }
        $group=$post['doc_group'] ?? ($edit?sps_document_group($row):'company');
        if (!is_string($group)) throw new InvalidArgumentException('Проверьте раздел документа.');
        return sps_content_document_save($id,$title,sps_admin_catalog_link($post['link_doc'] ?? '','Документ',$row[2] ?? ''),$group,$body,$post['content_visibility'] ?? null);
    }
    $image=sps_admin_catalog_link($post['link_img'] ?? '','Изображение',$row[2] ?? '');
    $fields=[$title,$image];
    if ($kind==='gratitude') $fields[]=sps_admin_catalog_link($post['link_file'] ?? '','Файл',$row[3] ?? '');
    return sps_content_simple_save($kind,$id,$fields,$kind==='advantages'?($post['content_visibility'] ?? null):null);
}
