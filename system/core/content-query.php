<?php
require_once __DIR__.'/content-query-sources.php';
require_once __DIR__.'/content-query-locations.php';
require_once __DIR__.'/content.php';
require_once __DIR__.'/content-pages.php';
require_once __DIR__.'/query-page.php';

// A selection is data. Rendering mode and pagination never grant access.
// Each criterion uses fixed SQL and bound values.
function cms_content_selection(array $input): array {
    $type=$input['type']??'';$set=$input['set']??'';$sorting=cms_content_order_config($input);
    if ($type!=='') cms_content_key($type);
    if ($set!=='') cms_content_key($set);
    if (str_starts_with($sorting['order'],'field_')&&$type===''&&!str_starts_with($sorting['sort_field'],'@')) throw new InvalidArgumentException('Use a shared parameter for cross-type ordering.');
    if (array_key_exists('filters',$input)) throw new InvalidArgumentException('Use filter_text for content conditions.');
    $raw=$input['filter_text']??'';
    if (!is_string($raw)) throw new InvalidArgumentException('Invalid conditions.');
    $conditions=cms_content_conditions($raw);
    if ($type==='') foreach($conditions as $condition) if (!str_starts_with($condition['field'],'@'))
        throw new InvalidArgumentException('Use a shared parameter for a cross-type condition.');
    $entry=$input['entry']??'';
    if ($entry!=='') $entry=cms_content_id($entry);
    if (($input['view']??'')==='component'&&$entry==='') throw new InvalidArgumentException('Component requires an object.');
    return compact('type','set','conditions')+$sorting+($entry===''?[]:['entry'=>$entry]);
}
function cms_content_scope_definition(array $input): array {
    $s=cms_content_selection($input);unset($s['order'],$s['sort_field'],$s['pin']);
    return $s;
}
function cms_content_selection_scope(array $input): string {
    return hash('sha256',json_encode(cms_content_scope_definition($input),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
// A placement is not a type or a selection hash. Bind its live identity to
// the server-loaded configuration before adding runtime narrowing. The object
// is not a persisted field and cannot be supplied by JSON/API request data.
final class CmsContentPlacementScope {
    private function __construct(private int $id,private string $page,private int $revision,private string $scope) {}
    public static function fromRow(array $row): self {
        $config=$row['config']??null;$scope=$row['scope_key']??null;$page=$row['page_uid']??$row['uid']??null;
        if (!is_array($config)||array_key_exists('_placement',$config)||!is_string($scope)||
            !is_string($page)||!preg_match('/^[a-f0-9]{32}$/D',$page)||cms_content_selection_scope($config)!==$scope||
            ($row['module_id']??'@content')!=='@content') throw new InvalidArgumentException('Invalid placement selection.');
        return new self(cms_content_revision($row['id']??null,1),$page,cms_content_revision($row['revision']??null,1),$scope);
    }
    public function id(): int {return $this->id;}
    public function predicate(?int $actor=null,?PDO $db=null): array {
        require_once __DIR__.'/site-section-routes.php';
        // Recheck identity, publication and live route scope in the actual
        // material SELECT. A disabled/deleted/changed/moved block or closed
        // page cannot keep an earlier selection alive.
        [$scope,$scopeArgs]=cms_content_page_scope_predicate('p',$actor,$db);
        [$local,$localArgs]=cms_placement_access_read_predicate('place.id',$actor);
        $access=$actor===null?'p.access=1':'(p.access=1 OR (p.access=2 AND EXISTS('.cms_access_allowed_sql().')))';
        $accessArgs=$actor===null?[]:[$actor,time(),'page.restricted'];
        return ["EXISTS(SELECT 1 FROM core_page_blocks place JOIN core_pages p ON p.uid=place.page_uid
            WHERE place.id=? AND place.page_uid=? AND place.revision=? AND place.scope_key=?
            AND place.enabled=1 AND place.module_id='@content' AND p.published=1 AND $access
            AND ".cms_content_page_active_sql('p',$db)." AND ($scope) AND ($local))",
            [$this->id,$this->page,$this->revision,$this->scope,...$accessArgs,...$scopeArgs,...$localArgs]];
    }
    public function readable(PDO $db,?int $actor=null): bool {
        [$where,$args]=$this->predicate($actor,$db);
        return (bool)cms_query($db,'SELECT '.$where,$args)->fetchColumn();
    }
}
function cms_content_placed_selection(array $row): array {
    return $row['config']+['_placement'=>CmsContentPlacementScope::fromRow($row)];
}
function cms_content_selection_placement(array $input): ?CmsContentPlacementScope {
    if (!array_key_exists('_placement',$input)) return null;
    if (!$input['_placement'] instanceof CmsContentPlacementScope) throw new InvalidArgumentException('Invalid placement context.');
    return $input['_placement'];
}

// All runtime narrowing belongs to the same predicate input. A compiled
// source is reusable only with identical input and the same actor.
function cms_content_predicate_input(array $input): array {
    return cms_content_scope_definition($input)+['author_only'=>!empty($input['author_only']),
        'browse_category'=>$input['browse_category']??'','forum_node'=>$input['forum_node']??null,
        'placement'=>cms_content_selection_placement($input)];
}
function cms_content_predicate(PDO $db,array $selection,bool $public=true,?string $id=null,?int $actor=null,bool $moderating=false): array {
    if ($public&&($selection['view']??'')==='form') return ['1=0',[]];
    $s=cms_content_predicate_input($selection);$args=[];$where=['e.thread_id IS NULL'];
    if ($public) {
        $publication="(e.state='published' AND e.publish_at<=?)";$args[]=time();
        if ($moderating) $publication="(".$publication." OR e.state IN ('pending','archived'))";
        $where[]="t.enabled=1 AND ".$publication;
        $where[]=cms_content_page_public_gate($db,$actor);$where[]=cms_content_group_gate_sql();
        [$read,$readArgs]=cms_content_access_read_predicate('e.type_key',$actor);
        $where[]=$read;$args=[...$args,...$readArgs];
        if ($s['placement']!==null) {
            [$place,$placeArgs]=$s['placement']->predicate($actor,$db);$where[]=$place;array_push($args,...$placeArgs);
        }
    }
    if ($s['author_only']) {
        if (!$public||$actor===null||$actor<1) return ['1=0',[]];
        $where[]='e.author_id=?';$args[]=$actor;
    }
    if ($s['type']!=='') {$where[]='e.type_key=?';$args[]=$s['type'];}
    if ($s['set']!=='') {
        $where[]=cms_content_group_predicate($public);
        $args[]=$s['set'];
    }
    // Runtime category narrowing is independent of the stored placement scope.
    if ($s['browse_category']!=='') {
        $where[]=cms_content_group_predicate($public);$args[]=cms_content_key($s['browse_category']);
    }
    if ($s['forum_node']!==null) {
        $node=cms_content_key($s['forum_node']);
        $where[]='EXISTS(SELECT 1 FROM core_content_members m WHERE m.entry_id=e.entry_id AND m.set_key=?)';$args[]=$node;
        // A topic assigned to a descendant is not a direct topic of this node,
        // even when it also carries a parent catalog membership. This applies
        // to nested catalogs as well as companion topic-group memberships.
        $where[]="NOT EXISTS(WITH RECURSIVE descendants(set_key) AS (
            SELECT set_key FROM core_content_sets WHERE parent_key=?
            UNION SELECT g.set_key FROM core_content_sets g JOIN descendants d ON d.set_key=g.parent_key
            ) SELECT 1 FROM core_content_members m JOIN descendants d USING(set_key) WHERE m.entry_id=e.entry_id)";$args[]=$node;
    }
    if (isset($s['entry'])) {$where[]='e.entry_id=?';$args[]=$s['entry'];}
    if ($id!==null) {$where[]='e.entry_id=?';$args[]=cms_content_id($id);}
    if ($s['conditions']) {
        $fields=cms_content_filter_fields($db,$s['type'],$s['conditions'],$public);
        foreach($s['conditions'] as $c) {
            try {$c=cms_content_condition_normalize($c,$fields,$public);}
            catch(InvalidArgumentException $e) {return ['1=0',[]];}
            $key=$c['field'];$op=$c['op'];$value=$c['value'];
            $shared=str_starts_with($key,'@');$binding=$shared?substr($key,1):$key;
            $match=($shared?'f.parameter_key=?':'f.field_key=?').' AND f.archived=0'.($public?' AND f.public=1 AND f.searchable=1':'');
            if (cms_content_choice_type($fields[$key]['field_type'])) {
                $where[]='EXISTS (SELECT 1 FROM core_content_choice_values cv JOIN core_content_fields f USING(type_key,field_key)
                    WHERE cv.entry_id=e.entry_id AND cv.type_key=e.type_key AND '.$match.' AND cv.option_key=?)';
                $args[]=$binding;$args[]=$value;continue;
            }
            $condition=match($op) {
                '='=>'v.value=?',
                '~'=>cms_database_contains_sql($db,'v.value'),
                '>=','<=','>','<'=>'v.order_key IS NOT NULL AND v.order_key '.$op.' ?',
                default=>throw new LogicException('Invalid normalized operator.')
            };
            $where[]='EXISTS (SELECT 1 FROM core_content_values v JOIN core_content_fields f USING(type_key,field_key)
                WHERE v.entry_id=e.entry_id AND v.type_key=e.type_key AND '.$match.' AND '.$condition.')';
            $args[]=$binding;$args[]=in_array($op,['=','~'],true)?$value:cms_content_order_key($fields[$key]['field_type'],$value);
        }
    }
    return [$where?implode(' AND ',$where):'1=1',$args];
}
function cms_content_from(PDO $db,array $selection,bool $public=true,?string $id=null,?string $locale=null,?int $actor=null): array {
    return cms_content_union_from($db,[$selection],$public,$id,$locale,$actor);
}
function cms_content_union_from(PDO $db,array $selections,bool $public=true,?string $id=null,?string $locale=null,?int $actor=null,bool $moderating=false,?array $entryIds=null): array {
    [$where,$args]=cms_content_union_predicate($db,$selections,$public,$id,$actor,$moderating);
    return cms_content_predicate_entries_from($where,$args,$locale,$entryIds);
}
// Compile authorization and conditions once in the current snapshot.
// Count and localized row projections share these exact SQL and binds.
function cms_content_union_predicate(PDO $db,array $selections,bool $public=true,?string $id=null,?int $actor=null,bool $moderating=false): array {
    $parts=[];$args=[];
    foreach($selections as $selection) {
        [$where,$bind]=cms_content_predicate($db,$selection,$public,$id,$actor,$moderating);
        $parts[]='('.$where.')';array_push($args,...$bind);
    }
    return [$parts?'('.implode(' OR ',$parts).')':'1=0',$args];
}
// Reuse the same bounded ID-driven join with an already compiled public
// predicate. Callers must compile in the same live read snapshot.
function cms_content_predicate_entries_from(string $where,array $args,?string $locale,?array $entryIds): array {
    $entries='core_content_entries e';$entryArgs=[];
    if ($entryIds===[]) $where='1=0 AND ('.$where.')';
    if ($entryIds) {
        // Drive the join from the small page of IDs, including on very large public sections.
        $values=cms_database_values(count($entryIds),['string']);
        $entries='(VALUES '.$values.') wanted CROSS JOIN core_content_entries e';
        $where='('.$where.') AND e.entry_id=wanted.column1';
        $entryArgs=$entryIds;
    }
    return cms_content_query_from($entries,$entryArgs,$where,$args,$locale);
}
// All ordinary and provenance-aware source reads use the same joins.
function cms_content_query_from(string $entries,array $entryArgs,string $where,array $args,?string $locale): array {
    $join=$locale===null?'':' LEFT JOIN core_content_translations tr ON tr.entry_id=e.entry_id AND tr.locale=?';
    if ($locale!==null) array_unshift($args,cms_language($locale));
    return [' FROM '.$entries.' JOIN core_content_types t ON t.type_key=e.type_key'.$join.' WHERE '.$where,[...$entryArgs,...$args]];
}
