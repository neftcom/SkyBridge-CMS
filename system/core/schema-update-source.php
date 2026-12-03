<?php
// SQL source is a verified temporary bundle. The persistent code contains
// receipt digests and schema inventories, not a dependency on old SQL files.
function cms_update_digest($value): bool {return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;}
function cms_update_member_valid(string $member): bool {
    return preg_match('~^(?:core|modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*)/[0-9]{6}\.sql$~D',$member)===1;
}
function cms_update_select_root(string $root): void {
    if (PHP_SAPI!=='cli'||$root===''||$root[0]!=='/'||realpath($root)!==$root||!is_dir($root)||
        basename($root)!=='update') throw new DomainException('Invalid offline update source.');
    if (defined('CMS_UPDATE_SOURCE')) throw new LogicException('Migration source already selected.');
    define('CMS_UPDATE_SOURCE',$root);
}
function cms_update_root(): string {
    if (defined('CMS_UPDATE_SOURCE')) return CMS_UPDATE_SOURCE;
    // The verified removable installer runs target code in its private
    // staging tree. Released agents also supply an explicit CLI update root.
    if (defined('SPS_FOLDER_LIVE_SITE')) return dirname(__DIR__,2).'/update';
    return dirname(__DIR__,2).'/install/update';
}
function cms_update_manifest(string $root): array {
    $path=$root.'/manifest.json';
    if (realpath($root)!==$root||!is_dir($root)||!is_file($path)||realpath($path)!==$path)
        throw new RuntimeException('Verified temporary update package required.');
    $raw=file_get_contents($path);$m=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if (!is_array($m)||($m['format']??null)!==1||!is_array($m['files']??null)||array_diff(array_keys($m),['format','files']))
        throw new RuntimeException('Invalid update manifest.');
    foreach($m['files'] as $name=>$sha)
        if (!is_string($name)||!cms_update_member_valid($name)||!cms_update_digest($sha)) throw new RuntimeException('Invalid update member.');
    return $m['files'];
}
function cms_update_sql(string $member,string $expected): string {
    if (!cms_update_member_valid($member)||!cms_update_digest($expected)) throw new DomainException('Unregistered migration.');
    $root=cms_update_root();$files=cms_update_manifest($root);$path=$root.'/'.$member;
    if (($files[$member]??null)!==$expected||!is_file($path)||realpath($path)!==$path||!is_readable($path))
        throw new RuntimeException('Migration source does not match the reviewed contract.');
    $sql=file_get_contents($path);
    if (!is_string($sql)||trim($sql)===''||!hash_equals($expected,hash('sha256',$sql)))
        throw new RuntimeException('Migration digest mismatch.');
    return $sql;
}
