<?php
// The installed engine has one identity file: VERSION, then the UTC build.
// No fallback to a second file or to a guessed version.
// Two-digit sequences belong to published/archived packages; new builds use
// three digits. Never compare the raw integers across the two widths.
function cms_build_key(int|string $build): array {
    $raw=(string)$build;
    if (!preg_match('/\A([1-9][0-9]{7})([0-9]{2,3})\z/D',$raw,$m)||
        !checkdate((int)substr($m[1],4,2),(int)substr($m[1],6,2),(int)substr($m[1],0,4))||(int)$m[2]===0)
        throw new RuntimeException('Invalid build calendar or sequence.');
    return [(int)$m[1],(int)$m[2]];
}
function cms_build_compare(int|string $left,int|string $right): int {
    return cms_build_key($left)<=>cms_build_key($right);
}
function cms_release_identity_parse(string $raw): array {
    if (strlen($raw)>256||!preg_match('/\A([0-9]+\.[0-9]+[ab]?\.[0-9]+(?:-dev)?)\r?\n([1-9][0-9]{9,10})(?:\r?\n)?\z/D',$raw,$m))
        throw new RuntimeException('Invalid application identity.');
    $build=$m[2];
    cms_build_key($build);
    return ['version'=>$m[1],'build'=>(int)$build];
}
function cms_release_identity(?string $root=null): array {
    $root??=dirname(__DIR__,2);
    $file=$root.'/VERSION';
    if (!is_file($file)||!is_readable($file)||realpath($file)!==$file)
        throw new RuntimeException('Application identity unavailable.');
    $raw=file_get_contents($file,false,null,0,257);
    if (!is_string($raw)) throw new RuntimeException('Application identity unavailable.');
    return cms_release_identity_parse($raw);
}
