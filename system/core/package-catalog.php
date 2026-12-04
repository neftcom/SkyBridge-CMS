<?php
// A common remote catalogue is discovery metadata, never installation authority.
function cms_package_catalog_kind(string $kind): string {
    if (!in_array($kind,['modules','vendor'],true)) throw new InvalidArgumentException('Unknown package catalogue.');
    return $kind;
}
function cms_package_catalog_text($value): bool {
    return is_string($value)&&trim($value)!==''&&preg_match('//u',$value)===1&&!preg_match('/[\x00-\x1f\x7f]/',$value);
}
function cms_package_catalog_parse(string $kind,string $raw): array {
    cms_package_catalog_kind($kind);
    if (strlen($raw)>1048576) throw new InvalidArgumentException('Package catalogue too large.');
    $data=json_decode($raw,false,32,JSON_THROW_ON_ERROR);
    if (!$data instanceof stdClass||($data->format??null)!==1||($data->kind??null)!==$kind||!is_array($data->packages??null))
        throw new InvalidArgumentException('Invalid package catalogue.');
    $out=[];$files=[];$versions=[];
    foreach($data->packages as $item) {
        if (!$item instanceof stdClass) throw new InvalidArgumentException('Invalid package offer.');
        $row=get_object_vars($item);
        $id=$row['id']??null;$version=$row['version']??null;
        if (!is_string($id)||!preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$id)||
            !is_string($version)||!preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D',$version)||
            ($row['file']??null)!==$id.'-'.$version.'.zip'||
            !is_int($row['core_api']??null)||$row['core_api']<1||!is_int($row['bytes']??null)||$row['bytes']<1||
            !is_string($row['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$row['sha256']))
            throw new InvalidArgumentException('Invalid package identity or archive.');
        $fields=['id','title','description','purpose','version','core_api','file','bytes','sha256'];
        $labels=['title','description','purpose'];
        if ($kind==='vendor') {array_push($fields,'upstream_version','license');array_push($labels,'upstream_version','license');}
        foreach($labels as $key) if (!cms_package_catalog_text($row[$key]??null)) throw new InvalidArgumentException('Invalid package metadata.');
        $file=strtolower($row['file']);$key=$id.'@'.$version;
        if (isset($files[$file])||isset($versions[$key])) throw new InvalidArgumentException('Duplicate package offer.');
        $files[$file]=true;$versions[$key]=true;
        // Arbitrary remote URLs, paths and executable declarations are not exported.
        $out[]=array_intersect_key($row,array_fill_keys($fields,true));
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
