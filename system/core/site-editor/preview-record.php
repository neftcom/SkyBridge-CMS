<?php
require_once dirname(__DIR__,3).'/system/editor-drafts.php';
require_once __DIR__.'/article.php';

// Use the same field allowlist as autosave, not a second format or a temporary
// publication. The conversion below does not write the draft or material.
function sps_preview_post(array $context,$value): array {
    $data=sps_editor_draft_data($context,$value);$post=[];
    foreach ($data as $name=>$values) {
        if (str_ends_with($name,'[]')) $post[substr($name,0,-2)]=$values;
        elseif ($values) $post[$name]=$values[0];
    }
    return $post;
}
function sps_preview_page(array $record,string $page,int $selected): array {
    require_once dirname(__DIR__).'/page-tabs.php';
    $tabs=cms_page_authored_tabs($record);
    if ($tabs) {
        if (!isset($tabs[$selected])) throw new InvalidArgumentException(cms_mt('site-editor','tab_unavailable'));
        $active=$tabs[$selected];
        return ['tabs'=>array_column($tabs,'title'),'selected'=>$selected,
            'html'=>sps_site_tab_body($page,$active)];
    }
    if ($selected!==0) throw new InvalidArgumentException(cms_mt('site-editor','tab_unavailable'));
    sps_page_blocks_validate($record['page_blocks']??[]);
    return ['tabs'=>[],'selected'=>0,'html'=>'<div class="sps-prose">'.sps_article_html($record).'</div>'];
}
function sps_preview_model(array $context,array $post,?array $previous,int $selected=0): array {
    $kind=$context['kind'];
    if ($kind!=='page') throw new InvalidArgumentException(cms_mt('site-editor','unknown_editor'));
    $title=trim($post['new_cfg_name'] ?? '');
    if (strlen($title)>8000) throw new InvalidArgumentException(cms_mt('site-editor','title_too_long'));
    $model=['kind'=>$kind,'title'=>$title!==''?$title:cms_mt('site-editor','untitled'),'subtitle'=>'','summary'=>'','cover'=>'','files'=>[],
        'tabs'=>[],'selected'=>0,'html'=>'','note'=>cms_mt('site-editor','preview_note')];
    if ($kind==='page') {
        require_once dirname(__DIR__).'/page-tabs.php';
        $page=$context['mode']==='new'?($post['new_cfg_id_page'] ?? ''):$context['id'];
        if ($page!=='' && !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$page))
            throw new InvalidArgumentException(cms_mt('site-editor','page_address_invalid'));
        $source=$post['editor'] ?? '';
        $record=sps_article_from_form($source,$post,$previous);
        $record=sps_site_page_form_record($record,$post,$context['mode']==='new'?'':$context['id']);
        $model=array_replace($model,sps_preview_page($record,$page,$selected));
        if (($post['new_cfg_module'] ?? 'no/module')!=='no/module')
            $model['note'].=' '.cms_mt('site-editor','preview_module_note');
        else $model['note'].=' '.cms_mt('site-editor','preview_blocks_note');
    }
    // One selected tab at a time; fail rather than truncate a preview.
    if (strlen(json_encode($model,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>12000000)
        throw new RuntimeException(cms_mt('site-editor','preview_too_large'));
    return $model;
}
function sps_preview_from_request($rawContext,$rawData,$rawSelected): array {
    if (!is_string($rawContext) || strlen($rawContext)>2048 || !is_string($rawData) || strlen($rawData)>12500000)
        throw new InvalidArgumentException(cms_mt('site-editor','preview_form_invalid'));
    $context=sps_editor_draft_context(json_decode($rawContext,true,8,JSON_THROW_ON_ERROR));
    $post=sps_preview_post($context,json_decode($rawData,true,32,JSON_THROW_ON_ERROR));
    $selected=filter_var($rawSelected,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>99]]);
    if ($selected===false) throw new InvalidArgumentException(cms_mt('site-editor','select_tab'));
    $prior=null;$lock=null;
    try {
        if (in_array($context['mode'],['edit','copy'],true)) {
            require_once __DIR__.'/history.php';
            $kind=$context['kind'];$id=$context['id'];
            $dir=sps_data_path('pages');
            $lock=sps_history_lock($dir,false);
            $current=sps_history_current($kind,$id);
            $revision=$current['revision'];
            try {sps_editor_revision_require($revision,$context['base']);}
            catch (RuntimeException $error) {throw new SpsDraftConflictException($error->getMessage(),0,$error);}
            $prior=$current['article'];
        }
        return sps_preview_model($context,$post,$prior,$selected);
    } finally {if ($lock) fclose($lock);}
}
