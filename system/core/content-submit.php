<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/access.php';
require_once __DIR__.'/content-layout.php';

// The placement determines the type, group and fixed criteria. A contributor
// cannot supply an author, publication state, private field, file or other scope.
// Validate the stored submission definition without consuming the effective
// display policy: temporary prohibitions must not erase saved preferences.
function cms_content_submission_definition(PDO $db,array $c): ?array {
    $view=$c['view']??'list';
    if (($c['accept_entries']??0)!==1||!empty($c['entry'])||!is_string($view)||!isset(cms_presentation_catalog()['collections'][$view])) return null;
    $s=cms_content_selection($c);
    if ($s['type']==='') return null;
    $type=cms_content_type($db,$s['type']);
    if (!$type||!cms_content_group_defined($db,$s['set'],(bool)$type['catalog_required'])) return null;
    $fields=cms_content_active_fields($db,$s['type']);
    $fixed=[];$pending=(bool)$type['submit_moderated'];
    $conditions=[];
    foreach($s['conditions'] as $condition) {
        try {$condition=cms_content_condition_normalize(cms_content_condition_local($condition,$fields),$fields);}
        catch(InvalidArgumentException $e) {return null;}
        $conditions[]=$condition;$key=$condition['field'];
        if ($condition['op']==='=') {
            if ($fields[$key]['field_type']==='choices') {
                $ids=cms_content_choice_ids('choices',$fixed[$key]??'');
                if (!in_array($condition['value'],$ids,true)) $ids[]=$condition['value'];
                $fixed[$key]=implode("\n",$ids);
            } else {
                if (isset($fixed[$key])&&$fixed[$key]!==$condition['value']) return null;
                $fixed[$key]=$condition['value'];
            }
        }
    }
    $form=array_diff_key(cms_content_author_fields($fields),$fixed);
    foreach(array_diff_key($fields,$fixed,$form) as $f) if ((int)$f['required']) $pending=true;
    foreach($conditions as $c) {
        $key=$c['field'];
        if (isset($fixed[$key])) {
            if (!cms_content_condition_match($c,$fields[$key]['field_type'],$fixed[$key])) return null;
        } elseif (!isset($form[$key])) return null;
    }
    $system=cms_content_input_fields((int)$type['author_profile']);
    return ['type'=>$type,'selection'=>$s,'fields'=>$form,'system'=>$system,'all_fields'=>$fields,'fixed'=>$fixed,'pending'=>$pending,'conditions'=>$conditions];
}
function cms_content_submission_model(PDO $db,array $c,?array $policy=null): ?array {
    if (!cms_content_author_action_available($c,'content_submit',$policy??cms_function_policy($db))) return null;
    $m=cms_content_submission_definition($db,$c);
    if (!$m||!(int)$m['type']['enabled']||!(int)$m['type']['allow_create']||
        !cms_content_group_available($db,$m['selection']['set'],(bool)$m['type']['catalog_required'])) return null;
    return $m;
}
// Do not accept an invalid newly enabled placement; disabling a type or
// hiding a group is temporary and must not overwrite the placement choice.
function cms_content_submission_change(PDO $db,array $before,array $after): void {
    if (($after['accept_entries']??0)===1&&($before['accept_entries']??0)!==1&&!cms_content_submission_definition($db,$after))
        throw new DomainException('Submission definition unavailable.');
}
function cms_content_submit_inside(PDO $db,array $c,int $actor,array $post,array $additionalSets=[]): array {
    if (!$db->inTransaction()) throw new LogicException('Submission transaction required.');
    $m=cms_content_submission_model($db,$c,cms_function_policy($db,true));
    if ($m) cms_content_access_require($db,$actor,$m['type']['type_key'],'submit');
    if (!$m||cms_content_revision($post['type_revision']??null,1)!==(int)$m['type']['revision'])
        throw new DomainException('Submission form changed.');
    if (($post['complete']??null)!=='1') throw new InvalidArgumentException('Incomplete submission.');
    $values=$m['fixed']+cms_content_author_validate_values($db,$m['fields'],$post['values']??[],!$m['pending']);
    foreach($m['conditions'] as $c) if (!cms_content_condition_match($c,$m['all_fields'][$c['field']]['field_type'],$values[$c['field']]??''))
        throw new InvalidArgumentException('Submitted values do not match this collection.');
    $locale=cms_language($post['ui_language']??null);
    $system=cms_content_author_record($m['system'],$post,cms_content_type_title($m['type'],$locale));
    $state=$m['pending']?'pending':'published';
    $id=cms_content_create($db,$m['type'],$system+[
        'locale'=>$locale,'state'=>$state,'publish_at'=>time(),'values'=>$values,
        'sets'=>$m['selection']['set']===''?[]:[$m['selection']['set'],...$additionalSets]
    ],$actor);
    return ['id'=>$id,'state'=>$state];
}

// A personal blog or gallery is a projection of the author's materials in
// one existing managed structure. It is not a new type, grant or storage.
function cms_content_personal_kind(PDO $db,array $block,?int $actor): ?string {
    if ($actor===null||$actor<1||($block['module_id']??null)!=='@content') return null;
    $c=$block['config'];
    if (in_array($c['view']??'',['component','form'],true)) return null;
    $row=cms_query($db,"SELECT preset,type_key,set_key FROM core_site_sections
        WHERE block_id=? AND page_uid=? AND preset IN ('blog','gallery')",
        [(int)$block['id'],$block['page_uid']])->fetch();
    if (!$row||$row['type_key']!==($c['type']??null)||$row['set_key']!==($c['set']??null)||
        !cms_content_access_allowed($db,$actor,$row['type_key'],'view')) return null;
    $type=cms_content_type($db,$row['type_key']);
    if (!$type||!(int)$type['enabled']||!cms_content_group_available($db,$row['set_key'],(bool)$type['catalog_required'])) return null;
    return $row['preset'];
}
