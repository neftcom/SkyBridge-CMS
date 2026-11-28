<?php
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/access.php';

// The placement determines the type, group and fixed criteria. A contributor
// cannot supply an author, publication state, private field, file or other scope.
function cms_content_submission_model(PDO $db,array $c): ?array {
    if (($c['accept_entries']??0)!==1) return null;
    $s=cms_content_selection($c);
    if ($s['type']==='') return null;
    $type=cms_content_type($db,$s['type']);
    if (!$type||!(int)$type['enabled']||!(int)$type['allow_create']) return null;
    if ($s['set']!==''&&!isset(cms_content_sets($db)[$s['set']])) return null;
    $fields=array_filter(cms_content_fields($db,$s['type']),static fn($f)=>!(int)$f['archived']);
    $fixed=[];$form=[];$pending=(bool)$type['submit_moderated'];
    foreach($s['filters'] as $key=>$value) {
        $f=$fields[$key]??null;
        if (!$f||!(int)$f['public']||!(int)$f['searchable']||cms_content_media_type($f['field_type'])) return null;
        $v=cms_content_field_value($f['field_type'],$value);
        if ($v==='') return null;
        $fixed[$key]=$v;
    }
    foreach($fields as $key=>$f) {
        if (isset($fixed[$key])) continue;
        if ((int)$f['public']&&(int)$f['author_input']&&!cms_content_media_type($f['field_type'])) $form[$key]=$f;
        elseif ((int)$f['required']) $pending=true; // an editor must fill internal required data
    }
    return ['type'=>$type,'selection'=>$s,'fields'=>$form,'all_fields'=>$fields,'fixed'=>$fixed,'pending'=>$pending];
}
function cms_content_submit_inside(PDO $db,array $c,int $actor,array $post): array {
    if (!$db->inTransaction()) throw new LogicException('Submission transaction required.');
    if (!cms_access_allowed($db,$actor,'content.interact')||!cms_access_allowed($db,$actor,'content.submit'))
        throw new DomainException('Submission not allowed.');
    $m=cms_content_submission_model($db,$c);
    if (!$m||cms_content_revision($post['type_revision']??null,1)!==(int)$m['type']['revision'])
        throw new DomainException('Submission form changed.');
    $input=$post['values']??[];
    if (($post['complete']??null)!=='1'||!is_array($input)||array_diff_key($input,$m['fields'])||array_diff_key($m['fields'],$input))
        throw new InvalidArgumentException('Incomplete submission.');
    $values=array_fill_keys(array_keys($m['all_fields']),'');
    foreach($m['fixed'] as $key=>$v) $values[$key]=$v;
    foreach($m['fields'] as $key=>$f) $values[$key]=cms_content_field_value($f['field_type'],$input[$key]);
    $text=cms_plain_text($post['body']??null,65536);
    $body='<p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),false).'</p>';
    $state=$m['pending']?'pending':'published';
    $id=cms_content_save($db,[
        'type_key'=>$m['type']['type_key'],'type_revision'=>(int)$m['type']['revision'],'entry_id'=>'','revision'=>0,
        'title'=>$post['title']??null,'body'=>$body,'summary'=>cms_plain_text($post['summary']??'',16384,true),
        'locale'=>cms_language($post['ui_language']??null),'state'=>$state,'publish_at'=>time(),'values'=>$values,
        'sets'=>$m['selection']['set']===''?[]:[$m['selection']['set']]
    ],$actor);
    return ['id'=>$id,'state'=>$state];
}
