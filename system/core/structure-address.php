<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/hosts.php';
require_once dirname(__DIR__).'/page-routes.php';

// Parse the public address independently of the internal page identity.
// Paths are virtual, never filesystem names.
function cms_structure_address_parse($value,string $primary): array {
    $primary=cms_origin_normalize($primary);
    if (!str_starts_with($primary,'https://')||!is_string($value))
        throw new InvalidArgumentException('HTTPS address required.');
    $value=trim($value,' ');
    if ($value===''||preg_match('~[\x00-\x20\x7f\\\\%?#@]~',$value)||str_starts_with($value,'//'))
        throw new InvalidArgumentException('Invalid structure address.');
    if (str_starts_with($value,'/')) {
        $origin=$primary;$path=$value;
    } else {
        if (!str_contains($value,'://')) $value='https://'.$value;
        $parts=parse_url($value);
        if (!$parts||strtolower($parts['scheme']??'')!=='https'||!isset($parts['host'])||
            isset($parts['user'])||isset($parts['pass']))
            throw new InvalidArgumentException('Invalid HTTPS address.');
        $origin=cms_host_origin($parts['host'].(isset($parts['port'])?':'.$parts['port']:'')); 
        if ($origin!==$primary&&!str_contains($parts['host'],'.')) throw new InvalidArgumentException('Use a fully qualified domain or a path starting with /.');
        $path=$parts['path']??'/';
    }
    if (str_contains($path,'//')) throw new InvalidArgumentException('Empty path segment.');
    $path=rtrim($path,'/');if ($path==='') $path='/';
    $segments=$path==='/'?[]:explode('/',substr($path,1));
    foreach($segments as $i=>$segment) {
        $page=$i===count($segments)-1&&preg_match('/\.html?$/D',$segment);
        $name=$page?preg_replace('/\.html?$/D','',$segment):$segment;
        if (!sps_page_slug_valid($name)||strtolower($name)!==$name||sps_page_reserved_address($name))
            throw new InvalidArgumentException('Invalid or reserved path segment.');
    }
    return ['origin'=>$origin,'path'=>$path,'url'=>$origin.$path,
        'kind'=>$path==='/'?'root':(preg_match('/\.html?$/D',$path)?'page':'directory')];
}
