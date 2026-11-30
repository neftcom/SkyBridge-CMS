<?php
require_once dirname(__DIR__,2).'/system/core/content-input.php';
require_once dirname(__DIR__,2).'/system/core/content-choices.php';
// Shared presentation of trusted field projections; controllers retain validation,
// authorization, revisions, submission completeness and file/reference handling.
// Like the other theme partials, use the core helpers loaded by the dispatcher.
// Only fixed, trusted attribute names are accepted; values are escaped once.
function cms_field_attrs(array $values,array $flags=[]): string {
    $out='';
    foreach($values as $key=>$value) {
        if (!in_array($key,['name','id','type','value','class','rows','cols','maxlength','placeholder','inputmode','autocomplete','min','max','accept','aria-label'],true)) throw new LogicException('Unknown field attribute.');
        if ($value!==null&&!is_scalar($value)) throw new LogicException('Invalid field attribute value.');
        if ($value!==null) $out.=' '.$key.'="'.cms_h($value).'"';
    }
    foreach($flags as $key=>$on) {
        if (!in_array($key,['required','multiple','checked'],true)) throw new LogicException('Unknown field flag.');
        if ($on) $out.=' '.$key;
    }
    return $out;
}
function cms_field_control(string $name,array $field,string $value=''): string {
    $kind=$field['type'];$h='cms_h';$identity=['name'=>$name,'id'=>$field['id']??null];
    $attr=cms_field_attrs($identity);$required=!empty($field['required']);
    if ($kind==='checkbox') return '<input type="hidden"'.cms_field_attrs(['name'=>$name,'value'=>'0']).'><input type="checkbox"'.$attr.' value="1"'.cms_field_attrs([],['checked'=>!empty($value)]).'>';
    if (in_array($kind,['choice','choices','select','boolean'],true)) {
        $multiple=$kind==='choices';$options=$field['options']??($kind==='boolean'?['1'=>cms_t('yes'),'0'=>cms_t('no')]:[]);
        $selected=($multiple||$kind==='choice')?cms_content_choice_ids($kind,$value):[$value];
        if ($multiple) $identity['name']=$name.'[]';
        $out=($multiple?'<input type="hidden"'.cms_field_attrs(['name'=>$identity['name'],'value'=>'']).'>':'').'<select'.cms_field_attrs($identity,['required'=>$required,'multiple'=>$multiple]).'>';
        if (!$multiple&&($field['empty']??'—')!==false) $out.='<option value="">'.$h($field['empty']??'—').'</option>';
        foreach($options as $key=>$label) $out.='<option value="'.$h($key).'"'.(in_array((string)$key,$selected,true)?' selected':'').'>'.$h($label).'</option>';
        return $out.'</select>';
    }
    $max=$field['max_chars']??null;
    // Browsers count UTF-16 units, while the declared policy counts Unicode code points.
    $limit=is_int($max)&&$max>=0&&$max<=intdiv(PHP_INT_MAX,2)?$max*2:null;
    $extras=cms_field_attrs(['maxlength'=>$limit,'placeholder'=>$field['placeholder']??null]);
    $flags=cms_field_attrs([],['required'=>$required]);
    if ($kind==='textarea') return '<textarea'.$attr.cms_field_attrs(['class'=>$field['class']??null,'rows'=>$field['rows']??null,'cols'=>$field['cols']??null]).$flags.$extras.'>'.$h($value).'</textarea>';
    $type=match($kind) {'text','number'=>'text','integer'=>'number','phone'=>'tel','date','url','email'=>$kind,default=>throw new LogicException('Unknown field control.')};
    return '<input'.$attr.cms_field_attrs(['type'=>$type,'value'=>$value]).$flags.$extras.cms_field_attrs([
        'inputmode'=>$kind==='number'?'decimal':null,'autocomplete'=>$field['autocomplete']??null,
        'min'=>$kind==='integer'?($field['min']??null):null,'max'=>$kind==='integer'?($field['max']??null):null]).'>';
}
// Shared upload control: the surrounding authorized form owns destination and CSRF.
function cms_file_input(array $spec): string {
    $marker=match($spec['mode']??'plain') {'plain'=>'','core'=>' data-core-upload','local'=>' data-local',default=>throw new InvalidArgumentException('Unknown file input mode.')};
    return '<input type="file"'.cms_field_attrs(['name'=>$spec['name']??null,'id'=>$spec['id']??null,'accept'=>$spec['accept']??null,'aria-label'=>$spec['label']??null],['required'=>!empty($spec['required']),'multiple'=>!empty($spec['multiple'])]).$marker.'>';
}
function cms_material_control(array $field,string $key,string $value,string $locale,array $display=[]): string {
    $kind=$field['field_type'];$control=['type'=>$kind]+$display;
    if ($kind==='text'&&strpbrk($value,"\r\n")!==false) $control['type']='textarea';
    if (cms_content_choice_type($kind)) {
        $control['options']=[];
        foreach($field['options'] as $id=>$option) $control['options'][$id]=cms_text_version($option['title'],$option['title_i18n'],$locale,4096);
    } elseif ($kind==='boolean') $control['options']=$display['options']??['1'=>cms_t('yes'),'0'=>cms_t('no')];
    return cms_field_control('values['.$key.']',$control,$value);
}

// Fixed, server-owned form metadata. This only renders fields; it does not
// grant authority or replace the controller's CSRF/revision checks.
function cms_field_hidden(array $fields): string {
    $html='';foreach($fields as $name=>$value) {
        if (!is_string($name)||(!is_scalar($value)&&$value!==null)) throw new LogicException('Invalid hidden field.');
        $html.='<input type="hidden"'.cms_field_attrs(['name'=>$name,'value'=>(string)$value]).'>';
    }
    return $html;
}
function cms_field_select(string $name,array $options,string $value='',string|false $empty=false,bool $required=false): string {
    return cms_field_control($name,['type'=>'select','options'=>$options,'empty'=>$empty,'required'=>$required],$value);
}

// The moderation control uses the same states in the owner and scoped editors.
function cms_content_moderation_controls(array $row,bool $label=true): string {
    $state=$row['state']==='archived'?'hidden':$row['state'];
    $options=[];foreach(['pending','published','hidden'] as $key) $options[$key]=cms_t('content_'.$key);
    $select=cms_field_select('state',$options,$state);
    $out=$label?'<label>'.cms_h(cms_t('status')).$select.'</label>':str_replace('<select ','<select aria-label="'.cms_h(cms_t('status')).'" ',$select);
    if ($row['kind']==='entry') $out.='<label><input type="checkbox" name="discussion_closed"'.($row['discussion_closed']?' checked':'').'>'.cms_h(cms_t('content_closed')).'</label>';
    return $out;
}

// Render a trusted projection of the common system fields, not another form schema.
function cms_content_input_controls(array $fields,array $values=[],array $placeholders=[]): string {
    $out='';
    foreach($fields as $key=>$field) {
        if (isset($placeholders[$key])) $field['placeholder']=$placeholders[$key];
        $out.='<label>'.cms_h(cms_t($field['label']).($field['suffix']??'')).cms_field_control($key,$field,$values[$key]??'').'</label>';
    }
    return $out;
}

// The same author form projection is used for opening and replying.
function cms_content_author_controls(array $fields,string $locale,bool $required): string {
    $out='';foreach($fields as $key=>$f) {
        $must=$required&&!empty($f['required']);
        $kind=$f['field_type'];$name='values['.$key.']';
        $spec=cms_presentation_material_types()[$kind]??throw new LogicException('Unknown material control.');
        $hint=$spec[4];$options=['required'=>$must];
        if ($spec[2]!=='') $options['placeholder']=$spec[2];
        $control=$hint!==null?cms_field_control($name,['type'=>$spec[1],'rows'=>3]+$options):
            cms_material_control($f,$key,'',$locale,$options);
        $out.='<label>'.cms_h($f['title']).($must?' *':'').$control.($hint!==null?'<small>'.cms_h(cms_t($hint,$locale)).'</small>':'').'</label>';
        if ($hint!==null) $out.='<details hidden data-author-picker="'.cms_h($key).'" data-multiple="'.($kind==='references'?'1':'0').'" data-error="'.cms_h(cms_t('request_rejected',$locale)).'" data-empty="'.cms_h(cms_t('empty',$locale)).'">'
            .'<summary>'.cms_h(cms_t('component_value_open',$locale)).' · '.cms_h($f['title']).'</summary>'
            .'<label>'.cms_h(cms_t('search',$locale)).'<input type="search" data-author-query></label>'
            .'<button type="button" data-author-search>'.cms_h(cms_t('search',$locale)).'</button>'
            .'<select data-author-results size="5" aria-label="'.cms_h($f['title']).'"></select>'
            .'<button type="button" data-author-choose disabled>'.cms_h(cms_t('add',$locale)).'</button>'
            .'<button type="button" data-author-next disabled>'.cms_h(cms_t('next',$locale)).'</button><output data-author-status aria-live="polite"></output></details>';
    }
    return $out;
}
function cms_content_input_mode_control(string $name,string $label,int $mode): string {
    return '<label>'.cms_h($label).cms_field_select($name,[0=>cms_t('content_input_hidden'),1=>cms_t('content_input_optional'),2=>cms_t('content_required')],(string)$mode).'</label>';
}
function cms_content_system_profile_controls(int $profile): string {
    $out='';$modes=cms_content_input_modes($profile);
    foreach(cms_content_system_fields() as $key=>$field)
        $out.=cms_content_input_mode_control('author_profile['.$key.']',cms_t($field['label']),$modes[$key]);
    return $out;
}
function cms_content_additional_profile_controls(array $fields): string {
    $out=cms_field_hidden(['input_fields_complete'=>'1']);
    foreach(cms_content_input_editable_fields($fields) as $key=>$f) {
        $label=cms_text_version($f['title'],$f['title_i18n']??'{}',cms_locale(),4096);
        $prefix='input_fields['.$key.']';
        $out.='<fieldset><legend>'.cms_h($label.' ('.$key.')').'</legend>'
            .'<label>'.cms_h(cms_t('content_author_input')).cms_field_select($prefix.'[author_input]',
                [0=>cms_t('content_input_hidden'),1=>cms_t('yes')],(string)$f['author_input']).'</label>'
            .cms_content_input_mode_control($prefix.'[reply_input]',cms_t('content_replies').' · '.cms_t('content_author_input'),(int)$f['reply_input'])
            .'</fieldset>';
    }
    return $out;
}
function cms_content_reply_input_control(int $mode=0): string {
    return cms_content_input_mode_control('reply_input',cms_t('content_replies').' · '.cms_t('content_author_input'),$mode);
}

function cms_field_translations(array $languages,array $values,?bool $ai=null,bool $selectedSource=false): string {
    $out='';foreach($languages as $lang=>$name)
        $out.='<label>'.cms_h($name).'<input name="translations['.cms_h($lang).']" value="'.cms_h($values[$lang]??'').'"></label>';
    if ($ai===null) return $out;
    $options='';$source=cms_locale();
    foreach($languages as $lang=>$name) $options.='<option value="'.cms_h($lang).'"'.($lang===$source?' selected':'').'>'.cms_h($name).'</option>';
    return '<div data-label-translations'.($selectedSource?' data-translation-source="selected"':'').'>'.$out.'<label>'.cms_h(cms_t('translate_source_language')).'<select data-label-language>'.$options.'</select></label>'
        .'<label><input type="checkbox" data-label-overwrite> '.cms_h(cms_t('translate_overwrite')).'</label>'
        .'<button type="button" data-label-translate'.($ai?'':' disabled').'>'.cms_h(cms_t('translate_ai')).'</button>'
        .'<output data-label-status data-ready="'.cms_h(cms_t('translate_review')).'" data-error="'.cms_h(cms_t('request_rejected')).'" aria-live="polite">'.($ai?'':cms_h(cms_t('ai_not_approved'))).'</output></div>';
}
function cms_field_flags(array $labels,array $values=[]): string {
    $out='';foreach($labels as $key=>$label)
        $out.='<label class="core-inline"><input type="checkbox" name="'.cms_h($key).'"'.(!empty($values[$key])?' checked':'').'>'.cms_h(cms_t($label)).'</label>';
    return $out;
}

// Restore only the controls explicitly owned by the selected typical profile.
// The usual authenticated, revision-checked save remains the sole writer.
function cms_typical_settings_controls(array $profiles,string $current,string $hint): string {
    if (!$profiles) return '';
    $options='';
    if (!isset($profiles[$current])) $options='<option value="">—</option>';
    foreach($profiles as $key=>$profile) {
        $values=json_encode($profile['values'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $options.='<option value="'.cms_h($key).'" data-values="'.cms_h($values).'"'.($key===$current?' selected':'').'>'.cms_h($profile['label']).'</option>';
    }
    return '<div class="core-inline" data-typical-settings><label>'.cms_h(cms_t('content_presets')).'<select data-typical-profile>'.$options.'</select></label>'
        .'<button type="button" data-typical-apply disabled>'.cms_h(cms_t('typical_restore')).'</button>'
        .'<small>'.cms_h(cms_t($hint)).'</small><output data-typical-status aria-live="polite" data-applied="'.cms_h(cms_t('typical_applied')).'"></output></div>';
}
