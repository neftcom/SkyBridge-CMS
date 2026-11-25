<?php
require_once dirname(__DIR__,2).'/system/editor-drafts.php';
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
    require_once dirname(__DIR__).'/sps-expert/sections.php';
    $tabs=sps_site_tabs($page,$record);
    if ($tabs) {
        if (!isset($tabs[$selected])) throw new InvalidArgumentException('Вкладка больше недоступна.');
        $active=$tabs[$selected];
        return ['tabs'=>array_column($tabs,'title'),'selected'=>$selected,
            'html'=>sps_site_tab_body($page,$active)];
    }
    if ($selected!==0) throw new InvalidArgumentException('Вкладка больше недоступна.');
    $source=sps_article_html($record);$legacy=in_array($page,['company','services'],true);
    return ['tabs'=>[],'selected'=>0,'html'=>'<div class="sps-prose">'.sps_competence_public_html($source,$legacy)
        .'</div>'.sps_site_render_blocks($record['page_blocks'] ?? [],$source,$legacy)];
}
function sps_preview_model(array $context,array $post,?array $previous,int $selected=0): array {
    $kind=$context['kind'];
    $names=['page'=>'new_cfg_name','newstape'=>'name_news','jobs'=>'name_jobs','scientific'=>'name_development','events'=>'name_event'];
    $title=trim($post[$names[$kind]] ?? '');
    if (strlen($title)>8000) throw new InvalidArgumentException('Название слишком длинное.');
    $model=['kind'=>$kind,'title'=>$title!==''?$title:'Без названия','subtitle'=>'','summary'=>'','cover'=>'','files'=>[],
        'tabs'=>[],'selected'=>0,'html'=>'','note'=>'Предпросмотр не сохраняет и не публикует материал.'];
    if ($kind==='page') {
        require_once dirname(__DIR__).'/sps-expert/sections.php';
        $page=$context['mode']==='new'?($post['new_cfg_id_page'] ?? ''):$context['id'];
        if ($page!=='' && !preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$page))
            throw new InvalidArgumentException('Некорректный адрес страницы.');
        $source=$post['editor'] ?? '';
        $record=sps_article_from_form($source,$post,$previous);
        $record=sps_site_page_form_record($record,$post,$context['mode']==='new'?'':$context['id']);
        $model=array_replace($model,sps_preview_page($record,$page,$selected));
        if (($post['new_cfg_module'] ?? 'no/module')!=='no/module')
            $model['note'].=' Подключенный модуль не запускается в предпросмотре; динамические блоки показывают текущие опубликованные данные.';
        else $model['note'].=' Динамические блоки показывают текущие опубликованные данные.';
    } else {
        if ($selected!==0) throw new InvalidArgumentException('У публикации нет вкладок.');
        $source=$post['content'] ?? '';
        if ($kind==='events') {
            if ($source!==($previous['source_html'] ?? '')) {
                require_once dirname(__DIR__,2).'/system/editor-html.php';
                sps_editor_html_validate($source);
            }
            require_once dirname(__DIR__,2).'/system/competencies.php';
            $model['html']=sps_competence_public_html($source);
            $model['subtitle']=$post['data_event'] ?? '';
            $model['cover']=$post['link_img'] ?? '';
        } else {
            $record=sps_article_from_form($source,$post,$previous);
            $view=sps_article_public_view($record);
            $model['html']=$view['html'];
            $model['summary']=$view['teaser'];
            $model['cover']=$post['link_prev'] ?? '';
            if ($kind==='newstape' && in_array(trim($model['cover']),['','/modules/newstape/default.jpg'],true)) {
                require_once dirname(__DIR__).'/newstape/cover-types.php';
                $model['cover']=sps_news_cover_auto($title);
            }
            if ($kind==='scientific') {
                require_once dirname(__DIR__).'/scientific/cover-types.php';
                $cover=trim($model['cover']);
                $model['cover']=in_array($cover,['','/modules/scientific/default.jpg','modules/scientific/default.jpg'],true)
                    ?sps_science_cover_auto($title):sps_science_cover_saved($cover);
            }
            if ($kind==='jobs' && in_array(trim($model['cover']),['','/modules/jobs/default.jpg'],true)) {
                require_once dirname(__DIR__).'/jobs/topics.php';
                $model['cover']=sps_job_topics()[sps_job_topic(['',$title,'','','','','','','',$post['job_topic'] ?? ''])]['image'];
            }
            $model['subtitle']=$post[$kind==='newstape'?'data_news':'data_development'] ?? '';
        }
        $refs=[$post['link_file'] ?? '',$post['link_source'] ?? '',$post['link_video'] ?? ''];
        foreach ($post['news_attachments'] ?? [] as $file) $refs[]=$file;
        $model['files']=array_values(array_unique(array_filter($refs,static fn($v)=>$v!=='')));
    }
    // One selected tab at a time; fail rather than truncate a preview.
    if (strlen(json_encode($model,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>12000000)
        throw new RuntimeException('Предпросмотр слишком велик.');
    return $model;
}
function sps_preview_from_request($rawContext,$rawData,$rawSelected): array {
    if (!is_string($rawContext) || strlen($rawContext)>2048 || !is_string($rawData) || strlen($rawData)>12500000)
        throw new InvalidArgumentException('Не удалось прочитать форму предпросмотра.');
    $context=sps_editor_draft_context(json_decode($rawContext,true,8,JSON_THROW_ON_ERROR));
    $post=sps_preview_post($context,json_decode($rawData,true,32,JSON_THROW_ON_ERROR));
    $selected=filter_var($rawSelected,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>99]]);
    if ($selected===false) throw new InvalidArgumentException('Выберите вкладку.');
    $prior=null;$lock=null;
    try {
        if (in_array($context['mode'],['edit','copy'],true)) {
            require_once __DIR__.'/history.php';
            $kind=$context['kind'];$id=$context['id'];
            $dir=$kind==='page'?sps_data_path('pages'):sps_module_data($kind);
            $lock=sps_history_lock($dir,false);
            $current=sps_history_current($kind,$id);
            $revision=$kind==='page'?$current['revision']:sps_editor_publication_revision($kind,$id);
            try {sps_editor_revision_require($revision,$context['base']);}
            catch (RuntimeException $error) {throw new SpsDraftConflictException($error->getMessage(),0,$error);}
            $prior=$current['article'];
        }
        return sps_preview_model($context,$post,$prior,$selected);
    } finally {if ($lock) fclose($lock);}
}
