<?php
// Shared material API. A caller supplies only identity, revision and page
// window. The actual selection and rights always come from the live placement.
require_once __DIR__.'/content-query.php';
require_once __DIR__.'/site-section-routes.php';
require_once __DIR__.'/content-layout.php';
require_once __DIR__.'/output-format.php';
require_once __DIR__.'/plain-text.php';

function cms_content_api_placement_rows(PDO $db,int $actor,?int $block=null): iterable {
    if (!$db->inTransaction()||$actor<1) throw new LogicException('Account placement snapshot required.');
    $host=cms_site_section_host_key();
    $allowed=cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    [$pageScope,$pageArgs]=cms_content_page_scope_predicate('p',$actor);
    [$local,$localArgs]=cms_placement_access_read_predicate('b.id',$actor);
    [$type,$typeArgs]=cms_content_access_read_predicate('e.type_key',$actor);
    // Use the canonical route, ACL and group predicates. An alias cannot
    // discover another origin's managed or primary-only placements.
    $json="CASE WHEN json_valid(b.config_json) THEN b.config_json ELSE '{}' END";
    $typeKey="json_extract($json,'$.type')";$setKey="json_extract($json,'$.set')";
    $sql="SELECT b.id,b.revision,b.page_uid,b.scope_key,b.config_json,p.slug,p.title AS page_title,s.host_origin,s.route_path
        FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        LEFT JOIN core_site_sections s ON s.page_uid=p.uid
        LEFT JOIN core_content_types e ON e.type_key=$typeKey
        WHERE b.module_id='@content' AND b.enabled=1 AND p.published=1 AND p.access IN ($allowed) AND p.module='no/module'
        AND ".cms_site_section_visible_sql(false)." AND ($pageScope) AND ($local)
        AND ($typeKey='' OR (e.enabled=1 AND ($type)))
        AND ($setKey='' OR EXISTS(WITH RECURSIVE ".cms_content_public_sets_sql()." SELECT 1 FROM visible_groups WHERE set_key=$setKey))";
    $args=[$host,...$pageArgs,...$localArgs,...$typeArgs];
    if ($host!=='') $sql.=' AND s.page_uid IS NOT NULL';
    if ($block!==null) {$sql.=' AND b.id=?';$args[]=$block;}
    $sql.=' ORDER BY p.position,b.position,b.id';
    foreach(cms_query($db,$sql,$args) as $row) {
        try {
            $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
            if (!is_array($c)||!isset(cms_presentation_catalog()['collections'][$c['view']??''])||
                !is_string($c['type']??null)||!is_string($c['set']??null)||
                (isset($c['title'])&&!is_string($c['title']))) continue;
            $row['config']=$c;
            // Validate the persisted hash and revision exactly as rendering does.
            $row['selection']=cms_content_placed_selection($row);
            $row['layout']=cms_content_layout_config($c);
            yield $row;
        } catch(InvalidArgumentException|JsonException) {continue;}
    }
}
function cms_content_api_window(array $input): void {
    if (!is_int($input['number']??null)||$input['number']<1||!is_int($input['size']??null)||$input['size']<1||$input['size']>200)
        throw new InvalidArgumentException('Invalid material page window (1–200 items).');
}
function cms_content_api_catalog(PDO $db,int $actor,array $inputs,string $locale): array {
    foreach($inputs as $input) cms_content_api_window($input);
    $locale=cms_language($locale);
    $rows=static function() use($db,$actor,$locale): iterable {
        foreach(cms_content_api_placement_rows($db,$actor) as $row) {
            $id=(int)$row['id'];$c=$row['config'];
            yield ['block_id'=>$id,'revision'=>(int)$row['revision'],'title'=>cms_html_plain_text((string)($c['title']??$row['page_title'])),
                'type'=>$c['type'],'view'=>$c['view'],
                'href'=>cms_content_location_href($row+['block'=>null],'',$locale).'#block-'.$id];
        }
    };
    return cms_iterable_pages($rows(),$inputs);
}
function cms_content_api_read(PDO $db,int $actor,array $input,string $locale): array {
    cms_content_api_window($input);$locale=cms_language($locale);
    $block=cms_content_revision($input['block_id'],1);$revision=cms_content_revision($input['revision'],1);
    $entry=isset($input['entry_id'])?cms_content_id($input['entry_id']):null;
    if (isset($input['entry_revision'])&&$entry===null) throw new InvalidArgumentException('Material revision requires an identity.');
    $expected=isset($input['entry_revision'])?cms_content_revision($input['entry_revision'],1):null;
    $empty=['available'=>false,'items'=>[],'total'=>0,'number'=>1,'pages'=>1];
    $row=null;foreach(cms_content_api_placement_rows($db,$actor,$block) as $r) {$row=$r;break;}
    // A missing, changed or inaccessible placement is indistinguishable.
    if ($row===null||(int)$row['revision']!==$revision) return $empty;
    $c=$row['config'];$layout=$row['layout'];$policy=cms_function_policy($db,true);
    $slice=cms_content_page($db,$row['selection'],$input['number'],$input['size'],true,$entry,$locale,$actor,null,false,$policy);
    if ($entry!==null&&(!$slice['items']||($expected!==null&&(int)$slice['items'][0]['revision']!==$expected))) return $empty;
    $detail=$entry!==null;$fields=[];
    if ($detail||!empty($c['show_fields']))
        $fields=cms_content_display_fields_many($db,$slice['items'],$locale,$actor,$detail?$layout['detail_fields']:$layout['preview_fields'],true);
    $summary=cms_content_layout_flag($layout,'show_summary',true,$policy);$items=[];
    foreach($slice['items'] as $item) {
        $values=[];
        foreach($fields[$item['type_key']][$item['entry_id']]??[] as $key=>$f) {
            // Binary paths and media references require their own authorized
            // projection; do not expose a path simply because a field is visible.
            if (cms_content_media_type($f['field_type'])) continue;
            $values[]=['key'=>$key,'title'=>(string)$f['title'],'kind'=>$f['field_type'],'value'=>cms_plain_text((string)$f['value'],PHP_INT_MAX,true)];
        }
        $items[]=['entry_id'=>$item['entry_id'],'revision'=>(int)$item['revision'],'type'=>$item['type_key'],
            'title'=>$item['title'],'title_locale'=>$item['title_locale'],
            'summary'=>$summary?cms_html_plain_text($item['summary']):'','summary_locale'=>$summary?$item['summary_locale']:'',
            'body'=>$detail?cms_html_plain_text($item['body']):'','body_locale'=>$detail?$item['body_locale']:'',
            'fields'=>$values,'href'=>cms_content_location_href($row+['block'=>$block],$item['entry_id'],$locale)];
    }
    return ['available'=>true,'items'=>$items,'total'=>$slice['total'],'number'=>$slice['number'],'pages'=>$slice['pages']];
}
