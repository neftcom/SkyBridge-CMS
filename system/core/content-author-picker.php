<?php
require_once __DIR__.'/content-submit.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/theme-contract.php';
require_once __DIR__.'/block-actor.php';
require_once __DIR__.'/file-references.php';
require_once dirname(__DIR__).'/public-search.php';

// A lookup uses the same placement and field projection as the write action.
function cms_content_author_picker_field(PDO $db,array $c,int $actor,array $post): array {
    $act=$post['act']??null;$mode=$c['view']??'';$layout=cms_content_layout_config($c);
    if (!isset(cms_theme_collection_contracts()[$mode])) throw new DomainException('Placement unavailable.');
    if ($act==='content_submit'&&cms_content_output_enabled($layout,$mode,'submission')) {
        $m=cms_content_submission_model($db,$c);
        if (!$m) throw new DomainException('Submission unavailable.');
        $type=$m['type'];$fields=$m['fields'];
        cms_content_access_require($db,$actor,$type['type_key'],'submit');
    } elseif ($act==='content_comment'&&cms_content_output_enabled($layout,$mode,'discussion')) {
        $id=cms_content_id($post['entry_id']??null);
        $entry=cms_content_public_entry($db,$c,$id,$actor);
        if (!$entry||!(int)$entry['comments']||(int)$entry['discussion_closed']) throw new DomainException('Discussion unavailable.');
        $type=cms_content_type($db,$entry['type_key']);
        cms_content_access_require($db,$actor,$entry['type_key'],'comment');
        $fields=cms_content_reply_fields($db,$entry['type_key']);
    } else throw new DomainException('Author picker unavailable.');
    if ((int)$type['revision']!==cms_content_revision($post['type_revision']??null,1)) throw new DomainException('Form changed.');
    $field=$fields[cms_content_key($post['field']??null)]??null;
    if (!$field||(!cms_content_media_type($field['field_type'])&&!cms_content_reference_type($field['field_type'])))
        throw new DomainException('Field unavailable.');
    return $field;
}
function cms_content_author_picker_cursor(string $kind,$after): string {
    if ($after==='') return '';
    if (cms_content_reference_type($kind)) return cms_content_id($after);
    if (cms_content_media_type($kind)&&cms_media_reference_key($after)===$after) return $after;
    throw new InvalidArgumentException('Invalid picker cursor.');
}
// Limit the displayed page, not the catalogue. Continuation never exposes an
// identifier from a rejected row. Search only the labels of approved objects.
function cms_content_author_picker_match(array $row,string $needle): bool {
    return $needle===''||str_contains(sps_search_fold($row['label']),$needle)||str_contains(sps_search_fold($row['value']),$needle);
}
function cms_content_author_picker_page(iterable $approved,string $query,int $size=24): array {
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    $needle=sps_search_fold($query);$items=[];$next=null;
    foreach($approved as $row) {
        if (!cms_content_author_picker_match($row,$needle)) continue;
        if (count($items)===$size) {$next=$items[array_key_last($items)]['value'];break;}
        $items[]=$row;
    }
    return compact('items','next');
}
function cms_content_author_picker_candidates(PDO $db,array $field,string $locale,string $after,string $query=''): iterable {
    $needle=sps_search_fold($query);$kind=$field['field_type'];
    if (cms_content_reference_type($kind)) {
        [$from,$args]=cms_content_from($db,['type'=>$field['target_type']??''],true,null,$locale,null);
        // The anonymous predicate alone is insufficient: require an actual
        // current public placement, exactly as the publication validator does.
        foreach(cms_query($db,"SELECT e.entry_id,coalesce(nullif(tr.title,''),e.title) AS title".$from.' AND e.entry_id>? ORDER BY e.entry_id',[...$args,$after]) as $row) {
            $candidate=['value'=>$row['entry_id'],'label'=>$row['title']];
            if (cms_content_author_picker_match($candidate,$needle)&&cms_content_public_location($db,$row['entry_id'])!==null) yield $candidate;
        }
        return;
    }
    if (!cms_content_media_type($kind)) throw new InvalidArgumentException('Invalid picker field.');
    // Batch the existing media visibility calculation. A claim is not a grant.
    do {
        $paths=cms_query($db,'SELECT DISTINCT path FROM core_media_references WHERE public=1 AND path>? ORDER BY path LIMIT 64',[$after])->fetchAll(PDO::FETCH_COLUMN);
        if (!$paths) break;
        $after=$paths[array_key_last($paths)];
        $valid=[];
        foreach($paths as $path) try {
            $relative=rawurldecode(substr($path,7));
            if (cms_media_reference_key($path)===$path&&cms_content_author_picker_match(['value'=>$path,'label'=>$relative],$needle)) $valid[$path]=$relative;
        } catch(InvalidArgumentException $e) {continue;}
        $marks=cms_media_marks(DR,array_values($valid),$db,false);
        foreach($valid as $path=>$relative) if (($marks[$path]??false)===true) {
            try {$value=cms_file_reference($path,$kind);} catch(InvalidArgumentException $e) {continue;}
            if ($value===$path) yield ['value'=>$value,'label'=>$relative];
        }
    } while(count($paths)===64);
}
function cms_content_author_picker(PDO $db,array $block,object $user,array $post): array {
    $act=$post['act']??null;$reply=$act==='content_comment';
    if ($block['module_id']!=='@content'||!in_array($act,['content_submit','content_comment'],true)||
        !cms_block_actor_current($db,$block,$user,$reply?'comment':'submit',$reply?cms_content_id($post['entry_id']??null):null)||
        cms_content_selection_scope($block['config'])!==$block['scope_key']) throw new DomainException('Placement changed.');
    $field=cms_content_author_picker_field($db,$block['config'],$user->id,$post);
    $after=cms_content_author_picker_cursor($field['field_type'],$post['after']??'');
    $query=cms_plain_text($post['query']??'',4096,true);$locale=cms_language($post['ui_language']??null);
    return cms_content_author_picker_page(cms_content_author_picker_candidates($db,$field,$locale,$after,$query),$query);
}
