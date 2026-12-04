<?php
// Logical names, root-relative paths and opaque identifiers use one set of
// primitives. Profiles select syntax only; none of them confers access.
function cms_file_id128($value,bool $allowEmpty=false): string {
    if (!is_string($value)||(!($allowEmpty&&$value==='')&&!preg_match('/^[0-9a-f]{32}$/D',$value)))
        throw new InvalidArgumentException('Invalid resource identity.');
    return $value;
}
function cms_file_name_valid(string $name,string $profile='logical'): bool {
    if ($name===''||!preg_match('//u',$name)||preg_match('~[/\\\\\x00-\x1f\x7f]~',$name)||in_array($name,['.','..'],true)) return false;
    return match($profile) {
        'logical'=>trim($name)!=='',
        'media-public'=>$name[0]!=='.'&&!preg_match('~[:%?#<>"]~',$name),
        'media-admin'=>$name[0]!=='.'&&!preg_match('~[%?#<>"\x27&]~',$name)&&!preg_match('~\.lock$~iD',$name),
        default=>throw new LogicException('Unknown file name profile.')
    };
}
function cms_file_relative_valid(string $relative,string $profile,bool $allowRoot=false): bool {
    if ($relative==='') return $allowRoot;
    foreach(explode('/',$relative) as $name) if (!cms_file_name_valid($name,$profile)) return false;
    return true;
}
function cms_file_relative_to_root(string $root,$path,bool $allowRoot=false): string {
    if (!is_string($path)||!preg_match('//u',$path)||$root===''||str_ends_with($root,'/'))
        throw new InvalidArgumentException('Invalid resource path.');
    if ($path===$root&&$allowRoot) return '';
    if (!str_starts_with($path,$root.'/')||$path===$root.'/') throw new InvalidArgumentException('Resource outside root.');
    return substr($path,strlen($root)+1);
}
function cms_file_url_path(string $prefix,string $relative,string $profile,bool $allowRoot=false): string {
    if (!cms_file_relative_valid($relative,$profile,$allowRoot)) throw new InvalidArgumentException('Invalid relative file name.');
    return $prefix.implode('/',array_map('rawurlencode',explode('/',$relative)));
}
// URL consumers choose whether a view query or fragment is permitted. Decode
// exactly once; a literal percent in the decoded media identity is invalid.
function cms_file_url_relative($url,string $prefix,string $profile,bool $allowSuffix=false): string {
    if (!is_string($url)||!str_starts_with($url,$prefix)) throw new InvalidArgumentException('Invalid resource URL.');
    $path=substr($url,strlen($prefix));
    if ($allowSuffix) $path=substr($path,0,strcspn($path,'?#'));
    if (strpbrk($path,'?#')!==false||preg_match('/%(?![0-9a-f]{2})/i',$path)) throw new InvalidArgumentException('Invalid resource URL encoding.');
    $relative=rawurldecode($path);
    if (!cms_file_relative_valid($relative,$profile)) throw new InvalidArgumentException('Invalid relative file name.');
    return $relative;
}
