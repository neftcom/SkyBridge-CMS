<?php
require_once __DIR__.'/package-values.php';
require_once __DIR__.'/module-groups.php';
// A common remote catalogue is discovery metadata, never installation authority.
function cms_package_catalog_kind(string $kind): string {
    if (!in_array($kind,['blocks','modules','templates','vendor'],true)) throw new InvalidArgumentException('Unknown package catalogue.');
    return $kind;
}
function cms_package_catalog_parse(string $kind,string $raw): array {
    cms_package_catalog_kind($kind);
    if (strlen($raw)>1048576) throw new InvalidArgumentException('Package catalogue too large.');
    $data=json_decode($raw,false,32,JSON_THROW_ON_ERROR);
    if (!$data instanceof stdClass||($data->format??null)!==1||($data->kind??null)!==$kind||!is_array($data->packages??null))
        throw new InvalidArgumentException('Invalid package catalogue.');
    $out=[];$files=[];$versions=[];$groups=[];
    foreach($data->packages as $item) {
        if (!$item instanceof stdClass) throw new InvalidArgumentException('Invalid package offer.');
        $row=get_object_vars($item);
        $id=$row['id']??null;$version=$row['version']??null;
        if (!cms_package_id($id)||!cms_package_version($version)||
            ($row['file']??null)!==$id.'-'.$version.'.zip'||
            !is_int($row['core_api']??null)||$row['core_api']<1||!is_int($row['bytes']??null)||$row['bytes']<1||
            !cms_package_digest($row['sha256']??null))
            throw new InvalidArgumentException('Invalid package identity or archive.');
        $fields=['id','title','description','purpose','version','core_api','file','bytes','sha256'];
        $labels=['title','description','purpose'];
        if ($kind==='modules') {
            $group=cms_module_group_key($row['group']??null);
            if (isset($groups[$id])&&$groups[$id]!==$group) throw new InvalidArgumentException('Conflicting module categories.');
            $groups[$id]=$group;$fields[]='group';
        }
        if ($kind==='vendor') {array_push($fields,'upstream_version','license');array_push($labels,'upstream_version','license');}
        foreach($labels as $key) if (!cms_package_text($row[$key]??null)) throw new InvalidArgumentException('Invalid package metadata.');
        $file=strtolower($row['file']);$key=$id.'@'.$version;
        if (isset($files[$file])||isset($versions[$key])) throw new InvalidArgumentException('Duplicate package offer.');
        $files[$file]=true;$versions[$key]=true;
        // Arbitrary remote URLs, paths and executable declarations are not exported.
        $out[]=array_intersect_key($row,array_fill_keys($fields,true));
    }
    if ($kind==='modules') {
        $order=array_flip(cms_module_group_ids());
        usort($out,static fn($a,$b)=>($order[$a['group']]<=>$order[$b['group']])?:strcmp($a['id'],$b['id'])?:version_compare($b['version'],$a['version']));
    }
    return $out;
}
function cms_package_catalog_read(string $kind,?callable $read=null): array {
    $path=cms_package_catalog_kind($kind).'/manifest.json';
    if ($read===null) {require_once dirname(__DIR__).'/admin-release.php';$read='sps_release_read';}
    return cms_package_catalog_parse($kind,$read($path,1048576));
}
function cms_package_catalog_model(string $kind,array $installed,int $api,bool $requested,?callable $read=null): array {
    cms_package_catalog_kind($kind);
    $model=['kind'=>$kind,'state'=>'idle','rows'=>[]];
    if (!$requested) return $model;
    try {
        $rows=cms_package_catalog_read($kind,$read);
        require_once dirname(__DIR__).'/admin-release.php';
        foreach($rows as &$row) {
            $row['installed']=is_string($installed[$row['id']]??null)?$installed[$row['id']]:'';
            $row['compatible']=$row['core_api']===$api;
            $row['url']=sps_release_source_url($kind.'/'.$row['file']);
        }
        unset($row);
        return ['kind'=>$kind,'state'=>'ready','rows'=>$rows];
    } catch(Throwable $e) {return ['kind'=>$kind,'state'=>'error','rows'=>[]];}
}
