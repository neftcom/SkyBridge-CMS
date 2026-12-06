<?php
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/system/core/composition-profiles.php';
if(count($argv)<2||count($argv)>4||!in_array($argv[1],['list','review'],true)||
    ($argv[1]==='list'&&count($argv)!==2)||($argv[1]==='review'&&(!isset($argv[2])||(isset($argv[3])&&$argv[3]!=='--installed')))) {
    fwrite(STDERR,"Usage: php system/cli/composition-profile.php list | review PROFILE [--installed]\n");exit(64);
}
try {
    if($argv[1]==='list') {$out=cms_core_composition_profiles();$status=0;}
    else {
        $requested=null;
        if(($argv[3]??null)==='--installed') {
            define('DR',$root);
            require_once $root.'/system/storage/paths.php';
            require_once $root.'/system/classes/Module.dat';
            $requested=Module::requestedMany(array_keys(Module::registry()));
        }
        $out=cms_core_composition_review($argv[2],$requested);
        $status=$out['state']==='blocked'?2:0;
    }
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
    exit($status);
} catch(Throwable $e) {fwrite(STDERR,"Composition review failed: ".$e->getMessage().PHP_EOL);exit(2);}
