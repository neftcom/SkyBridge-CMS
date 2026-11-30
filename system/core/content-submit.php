<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/access.php';

// The placement determines the type, group and fixed criteria. A contributor
// cannot supply an author, publication state, private field, file or other scope.
function cms_content_submission_model(PDO $db,array $c): ?array {
    if (($c['accept_entries']??0)!==1||!empty($c['entry'])||in_array($c['view']??'',['component','form'],true)) return null;
    $s=cms_content_selection($c);
    if ($s['type']==='') return null;
    $type=cms_content_type($db,$s['type']);
    if (!$type||!(int)$type['enabled']||!(int)$type['allow_create']) return null;
    if ($s['set']!==''&&!isset(cms_content_sets($db)[$s['set']])) return null;
    $fields=cms_content_active_fields($db,$s['type']);
    $fixed=[];$form=[];$pending=(bool)$type['submit_moderated'];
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
    foreach($fields as $key=>$f) {
        if (isset($fixed[$key])) continue;
        if ((int)$f['public']&&(int)$f['author_input']&&!cms_content_media_type($f['field_type'])&&!cms_content_reference_type($f['field_type'])) $form[$key]=$f;
        elseif ((int)$f['required']) $pending=true; // an editor must fill internal required data
    }
    foreach($conditions as $c) {
        $key=$c['field'];
        if (isset($fixed[$key])) {
            if (!cms_content_condition_match($c,$fields[$key]['field_type'],$fixed[$key])) return null;
        } elseif (!isset($form[$key])) return null;
    }
    $system=cms_content_input_fields((int)$type['author_fields']);
    return ['type'=>$type,'selection'=>$s,'fields'=>$form,'system'=>$system,'all_fields'=>$fields,'fixed'=>$fixed,'pending'=>$pending,'conditions'=>$conditions];
}
function cms_content_submit_inside(PDO $db,array $c,int $actor,array $post): array {
    if (!$db->inTransaction()) throw new LogicException('Submission transaction required.');
    $m=cms_content_submission_model($db,$c);
    if ($m) cms_content_access_require($db,$actor,$m['type']['type_key'],'submit');
    if (!$m||cms_content_revision($post['type_revision']??null,1)!==(int)$m['type']['revision'])
        throw new DomainException('Submission form changed.');
    $input=$post['values']??[];
    if (($post['complete']??null)!=='1'||!is_array($input)||array_diff_key($input,$m['fields'])||array_diff_key($m['fields'],$input))
        throw new InvalidArgumentException('Incomplete submission.');
    $values=$m['fixed'];
    foreach($m['fields'] as $key=>$f) $values[$key]=cms_content_field_value($f['field_type'],$input[$key]);
    foreach($m['conditions'] as $c) if (!cms_content_condition_match($c,$m['all_fields'][$c['field']]['field_type'],$values[$c['field']]))
        throw new InvalidArgumentException('Submitted values do not match this collection.');
    $system=cms_content_plain_input($m['system'],$post);$locale=cms_language($post['ui_language']??null);
    $body=isset($system['body'])?'<p>'.nl2br(htmlspecialchars($system['body'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),false).'</p>':'';
    $state=$m['pending']?'pending':'published';
    $id=cms_content_create($db,$m['type'],[
        'title'=>$system['title']??cms_content_type_title($m['type'],$locale),'body'=>$body,'summary'=>$system['summary']??'',
        'locale'=>$locale,'state'=>$state,'publish_at'=>time(),'values'=>$values,
        'sets'=>$m['selection']['set']===''?[]:[$m['selection']['set']]
    ],$actor);
    return ['id'=>$id,'state'=>$state];
}
