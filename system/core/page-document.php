<?php
require_once dirname(__DIR__).'/page-composition.php';

// One current authored page document. Do not infer a storage format from text.
function cms_page_document_new(string $source=''): array {
    return ['schema'=>'sps.article','version'=>1,'source_html'=>$source,'layout'=>[],
        'summary'=>'','seo'=>['phrase'=>'','title'=>'','description'=>''],
        'composition_version'=>1,'page_view'=>'simple','page_blocks'=>[]];
}
function cms_page_document_text($value): bool {
    return is_string($value)&&preg_match('//u',$value)===1&&!str_contains($value,"\0");
}
function cms_page_document_decode(string $bytes): array {
    $data=json_decode($bytes,false,512,JSON_THROW_ON_ERROR);
    $keys=['schema','version','source_html','layout','summary','seo','composition_version','page_view','page_blocks'];
    $optional=['page_tabs','page_tabs_source_hash','history_id','history_version'];
    if (!$data instanceof stdClass||array_diff($keys,array_keys(get_object_vars($data)))||
        array_diff(array_keys(get_object_vars($data)),[...$keys,...$optional])||
        $data->schema!=='sps.article'||$data->version!==1||!cms_page_document_text($data->source_html)||
        !cms_page_document_text($data->summary)||!is_array($data->layout)||!$data->seo instanceof stdClass||
        !is_array($data->page_blocks))
        throw new InvalidArgumentException('Invalid authored page document.');
    $seo=get_object_vars($data->seo);
    if (count($seo)!==3||array_diff(['phrase','title','description'],array_keys($seo)))
        throw new InvalidArgumentException('Invalid authored page SEO.');
    foreach($seo as $value) if (!cms_page_document_text($value)) throw new InvalidArgumentException('Invalid authored page SEO.');
    foreach($data->layout as $op) if (!$op instanceof stdClass) throw new InvalidArgumentException('Invalid page layout operation.');
    if (property_exists($data,'page_tabs')) {
        if (!is_array($data->page_tabs)) throw new InvalidArgumentException('Invalid page tabs.');
        foreach($data->page_tabs as $tab) {
            if (!$tab instanceof stdClass||array_diff(['uid','id','title','html','blocks','appearance'],array_keys(get_object_vars($tab)))||
                count(get_object_vars($tab))!==6||!is_array($tab->blocks)||
                !cms_page_document_text($tab->title)||!cms_page_document_text($tab->html))
                throw new InvalidArgumentException('Invalid page tab document.');
        }
    }
    if (property_exists($data,'page_tabs_source_hash')&&(!is_string($data->page_tabs_source_hash)||
        !preg_match('/^[a-f0-9]{64}$/D',$data->page_tabs_source_hash)))
        throw new InvalidArgumentException('Invalid page source hash.');
    if (property_exists($data,'history_id')!==property_exists($data,'history_version')||
        (property_exists($data,'history_id')&&(!is_string($data->history_id)||!preg_match('/^[a-f0-9]{32}$/D',$data->history_id)||
        !is_string($data->history_version)||!preg_match('/^\d{8}-\d{6}-\d{6}-[a-f0-9]{8}$/D',$data->history_version))))
        throw new InvalidArgumentException('Invalid page history identity.');
    // Decode without coercing HTML, order, SEO, inactive tabs or lineage.
    $record=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    sps_page_composition_check($record);
    return $record;
}
// Text owned by a page is independent of route, order and presentation.
// A renamed or reordered tab with identical HTML is not a new text write.
function cms_page_document_changed_html(array $record,?array $previous): array {
    $changed=[];
    if ($previous===null||$record['source_html']!==$previous['source_html'])
        $changed['source']=$record['source_html'];
    $old=array_column($previous['page_tabs']??[],'html','uid');
    foreach($record['page_tabs']??[] as $tab)
        if (!array_key_exists($tab['uid'],$old)||$old[$tab['uid']]!==$tab['html'])
            $changed['tab:'.$tab['uid']]=$tab['html'];
    return $changed;
}
function cms_page_document_validate_changed_html(array $record,?array $previous): void {
    $changed=cms_page_document_changed_html($record,$previous);
    if (!$changed) return;
    require_once dirname(__DIR__).'/editor-html.php';
    foreach($changed as $html) if ($html!=='') sps_editor_html_validate($html);
}
