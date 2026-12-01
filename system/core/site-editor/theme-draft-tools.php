<?php
// Draft tools never include or evaluate edited PHP. They use the normal draft
// store and a synthetic projection; no production content is read for preview.
require_once dirname(__DIR__,2).'/editor-drafts.php';
require_once dirname(__DIR__).'/theme-fields.php';
function cms_theme_preview_code_key(string $source): string {
    $out=[];foreach(token_get_all($source) as $token) {
        if (is_array($token)&&in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)) continue;
        $out[]=is_array($token)?[$token[0],in_array($token[0],[T_OPEN_TAG,T_OPEN_TAG_WITH_ECHO,T_CLOSE_TAG],true)?trim($token[1]):$token[1]]:$token;
    }
    return hash('sha256',json_encode($out,JSON_THROW_ON_ERROR));
}
function cms_theme_preview_markup(string $source,array $samples): array {
    $html='';$php='';$omitted=0;$lookup=[];
    foreach($samples as $code=>$label) $lookup[cms_theme_preview_code_key($code)]=$label;
    foreach(token_get_all($source,TOKEN_PARSE) as $token) {
        if (is_array($token)&&$token[0]===T_INLINE_HTML) {$html.=$token[1];continue;}
        $php.=is_array($token)?$token[1]:$token;
        if (is_array($token)&&$token[0]===T_CLOSE_TAG) {
            $code=trim($php);$php='';
            // Match only the exact examples supplied by the declared context.
            if (isset($lookup[$key=cms_theme_preview_code_key($code)])) $html.=cms_h('['.$lookup[$key].']');
            else ++$omitted;
        }
    }
    if ($php!=='') ++$omitted;
    return ['html'=>$html,'omitted'=>$omitted];
}
// One projection for the sidebar, completion and synthetic preview.
function cms_theme_editor_snippets(string $file,array $slots,array $features,array $general,array $labels,string $theme='base-minimal'): array {
    $out=[];
    foreach(['field'=>$slots,'output'=>$features] as $kind=>$values) foreach($values as $key=>$label) {
        $description=$kind==='output'?cms_mt('site-editor',cms_theme_contract()[cms_content_output_functions()[$key][3]][0]):'';
        $out[cms_presentation_example($kind,$key)]=[$label,$description];
    }
    foreach($labels as $key=>$label) $out['<?= cms_h(cms_tt('.var_export($theme,true).', '.var_export($key,true).')) ?>']=[$label,''];
    foreach($general as $label=>$snippet) $out[$snippet]=[cms_theme_snippet_label($file,$label),''];
    return $out;
}
function cms_theme_locale_labels(array $bundle,string $locale): array {
    $rows=[];$out=[];
    foreach(cms_locale_fallback_chain($locale) as $lang) if (isset($bundle['sources']['locales/'.$lang.'.txt']))
        $rows[]=cms_locale_rows_decode($bundle['sources']['locales/'.$lang.'.txt'],$bundle['index']['count']);
    foreach($bundle['index']['ids'] as $key=>$id) {
        if ($id<0) {$out[$key]=cms_t(-$id);continue;}
        $out[$key]=$key;foreach($rows as $list) if ($list[$id-1]!=='') {$out[$key]=$list[$id-1];break;}
    }
    return $out;
}
function cms_theme_locale_draft_bundle(string $root,string $dir,array $override=[],string $theme='base-minimal'): array {
    $sources=[];$contexts=[];$revisions=[];
    foreach(cms_theme_locale_files(true,$root.'/'.$theme) as $file) {
        $path=cms_theme_editor_source($root,$file,$theme);
        if ($path===null) throw new RuntimeException(cms_mt('site-editor','draft_read_failed'));
        $active=cms_locale_read($path);
        $context=sps_editor_draft_context(['kind'=>'template','mode'=>'edit','id'=>cms_theme_editor_id($file,$theme),'base'=>hash('sha256',$active)]);
        $loaded=sps_editor_draft_read_at($dir.'/'.sps_editor_draft_key($context).'.json',$context);
        if ($loaded['draft']!==null&&$loaded['draft']['context']['base']!==$context['base']) throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
        $sources[$file]=$override[$file]??$loaded['draft']['data']['source'][0]??$active;
        $contexts[$file]=$context;$revisions[$file]=$loaded['revision'];
    }
    $original=cms_locale_index_decode(cms_locale_read($root.'/'.$theme.'/locales/ids.json'),$root.'/'.$theme.'/locales');
    cms_theme_locale_validate_bundle($sources,$original,$root.'/'.$theme);
    $index=cms_locale_index_decode($sources['locales/ids.json'],$root.'/'.$theme.'/locales');
    $stamp=hash('sha256',json_encode([$contexts,$revisions],JSON_THROW_ON_ERROR));
    return ['theme_root'=>$root.'/'.$theme]+compact('sources','contexts','revisions','original','index','stamp');
}
function cms_theme_locale_row(array $bundle,string $key,?array $input=null): array {
    $id=$bundle['index']['ids'][$key]??0;
    if ($id<1) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
    $sources=$bundle['sources'];$values=[];
    foreach($sources as $file=>$raw) if ($file!=='locales/ids.json') {
        $lang=basename($file,'.txt');$rows=cms_locale_rows_decode($raw,$bundle['index']['count']);
        $values[$lang]=$rows[$id-1];
        if ($input!==null) {
            $value=$input[$lang]??null;
            if (!is_string($value)||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value)||str_starts_with($value,"\xef\xbb\xbf"))
                throw new InvalidArgumentException(cms_mt('site-editor','draft_text_invalid'));
            $rows[$id-1]=$value;$sources[$file]=implode("\n",$rows)."\n";
        }
    }
    if ($input===null) return $values;
    if (array_diff_key($input,$values)||array_diff_key($values,$input)) throw new InvalidArgumentException(cms_mt('site-editor','draft_fields_missing'));
    cms_theme_locale_validate_bundle($sources,$bundle['original'],$bundle['theme_root']??null);
    return $sources;
}
function cms_theme_locale_save_row(string $root,string $key,$values,$stamp,string $theme='base-minimal'): void {
    if (!is_array($values)||!is_string($stamp)) throw new InvalidArgumentException(cms_mt('site-editor','draft_field_invalid'));
    sps_editor_draft_lock(true,static function($dir) use($root,$key,$values,$stamp,$theme) {
        $bundle=cms_theme_locale_draft_bundle($root,$dir,[],$theme);
        if (!hash_equals($bundle['stamp'],$stamp)) throw new SpsDraftConflictException(cms_mt('site-editor','draft_other_window'));
        $next=cms_theme_locale_row($bundle,$key,$values);$changes=[];
        foreach($next as $file=>$source) if ($source!==$bundle['sources'][$file])
            $changes[]=[$bundle['contexts'][$file],['source'=>[$source]],$bundle['revisions'][$file]];
        sps_editor_draft_write_locked($dir,$changes);
    });
}
// Export a reviewed candidate, not executable or published source. Whole locale
// bundles are required; before/after hashes are checked again by the CLI.
function cms_theme_review_create(string $root,array $sources,array $bases,string $theme='base-minimal'): array {
    $files=[];
    foreach($sources as $file=>$after) {
        $path=cms_theme_editor_source($root,$file,$theme);if ($path===null) throw new InvalidArgumentException(cms_t('request_rejected'));
        $before=file_get_contents($path);if (!is_string($before)) throw new RuntimeException(cms_mt('site-editor','draft_read_failed'));
        if (!isset($bases[$file])||!hash_equals($bases[$file],hash('sha256',$before))) throw new SpsDraftConflictException(cms_mt('site-editor','draft_source_changed'));
        $files[$file]=['base'=>$bases[$file],'next'=>hash('sha256',$after),'source'=>$after];
    }
    return ['schema'=>'sps.theme.review','files'=>$files]+($theme==='base-minimal'?[]:['theme'=>$theme]);
}
