<?php
// Only the kernel discovers and executes diagnostic providers. Modules do
// not name or call another module; a source publishes its own typed reads.
function cms_diag_exports_validate(array $package,$exports): array {
    if (!is_array($exports)||!array_is_list($exports)||!$exports||array_filter($exports,static fn($name)=>!is_string($name))||
        count(array_unique($exports))!==count($exports)||!in_array('diagnostics',$package['uses']??[],true))
        throw new InvalidArgumentException('Invalid diagnostic source declaration.');
    $formats=[['origin'=>'string'],['origin'=>'string','number'=>'positive','size'=>'positive']];
    foreach($exports as $name) {
        $def=$package['provides_operations'][$name]??null;
        if (!$def||$def['access']!=='owner'||$def['effect']!=='read'||!in_array($def['fields'],$formats,true)||
            array_diff(array_keys($def['fields']),$def['required'])||($def['result']['origin']??null)!=='string')
            throw new InvalidArgumentException('Diagnostic export requires a typed owner read for a site origin.');
        if (isset($def['fields']['number'])&&(!is_array($def['result']['items']??null)||array_keys($def['result']['items'])!==['$list']||
            ($def['result']['number']??null)!=='positive'||($def['result']['pages']??null)!=='positive'||($def['result']['total']??null)!=='integer'))
            throw new InvalidArgumentException('Invalid paginated observation contract.');
        // No opaque data bags or obviously secret/raw fields. The provider is
        // still trusted PHP and must honor the documented data boundary.
        cms_diag_export_fields($def['result']);
    }
    return $exports;
}
function cms_diag_export_fields(array $fields): void {
    foreach($fields as $key=>$type) {
        if ($key!=='$list'&&preg_match('/(?:^|_)(?:password|secret|credential|credentials|token|key|cookie|authorization|raw|body|headers|log)(?:_|$)/i',$key))
            throw new InvalidArgumentException('Diagnostic source may not export secrets or raw data.');
        if (is_array($type)) cms_diag_export_fields($type);
        elseif (!in_array($type,['string','integer','positive','flag','boolean','nullable_string','nullable_integer','nullable_boolean'],true)) throw new InvalidArgumentException('Invalid diagnostic field type.');
    }
}
function cms_diag_source_catalogue(array $packages): array {
    $out=[];foreach($packages as $id=>$p) foreach($p['diagnostic_exports']??[] as $name) {
        $d=$p['provides_operations'][$name];$out['module.'.$id.'.'.$name]=['source'=>$id,'name'=>$name,'version'=>$d['version'],'paged'=>isset($d['fields']['number'])];
    }
    ksort($out,SORT_STRING);return $out;
}
// Current source observations are a live read of existing evidence, not a
// second copy of journals or another network operation. The query timestamp
// is not an observation timestamp. Each provider keeps the latter itself.
function cms_diag_module_observations(PDO $db,string $origin,int $number,int $size): array {
    require_once dirname(__DIR__).'/api.php';
    require_once dirname(__DIR__).'/hosts.php';
    if ($number<1||$size<1||$size>200||!cms_module_owner_session($db)) throw new DomainException('Owner diagnostic context required.');
    $read=static function(PDO $db) use($origin,$number,$size): array {
        if (!isset(cms_active_site_hosts($db)[$origin])) throw new DomainException('Diagnostic origin unavailable.');
        $catalog=cms_diag_source_catalogue(cms_module_discovery()['packages']);$groups=[];$out=[];
        $ids=array_values(array_unique(array_column($catalog,'source')));
        $ready=Module::enabledMany($ids);$requested=Module::requestedMany($ids);
        foreach($catalog as $operation=>$d) {
            $active=$ready[$d['source']]??false;
            $out[$operation]=$d+['state'=>($requested[$d['source']]??null)===false?'disabled':'unavailable','data'=>null];
            if ($active) $groups[$operation]=[$d['paged']?['origin'=>$origin,'number'=>$number,'size'=>$size]:['origin'=>$origin]];
        }
        if ($groups) {
            $plan=cms_core_api_read_plan($groups,CmsCoreApiContext::owner($db));
            foreach($plan['results'] as $name=>$rows) {
                $data=$rows[0];$d=$out[$name];
                if (($data['origin']??null)!==$origin) continue;
                if ($d['paged']&&($data['total']<0||$data['number']>$data['pages']||count($data['items'])>$size)) continue;
                $out[$name]['state']='ok';$out[$name]['data']=$data;
            }
        }
        return ['origin'=>$origin,'read_at'=>time(),'requested_page'=>$number,'page_size'=>$size,'sources'=>array_values($out)];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
