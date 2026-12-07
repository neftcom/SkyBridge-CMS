<?php
// The installed engine has one identity file: VERSION, then the UTC build.
// No fallback to a second file or to a guessed version.
function cms_release_identity_parse(string $raw): array {
    if (strlen($raw)>256||!preg_match('/\A([0-9]+\.[0-9]+[ab]?\.[0-9]+(?:-dev)?)\r?\n([1-9][0-9]{9})(?:\r?\n)?\z/D',$raw,$m))
        throw new RuntimeException('Invalid application identity.');
    $build=$m[2];
    if (!checkdate((int)substr($build,4,2),(int)substr($build,6,2),(int)substr($build,0,4))||substr($build,8,2)==='00')
        throw new RuntimeException('Invalid build calendar or sequence.');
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
