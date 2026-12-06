<?php
// Test-only private data root. Code and manifests are read from their actual
// source paths. Real browser/native write gates may create lock files, which
// must belong to this isolated root rather than the distribution under test.
function calculation_fixture_source(): string {
    if(PHP_SAPI!=='cli'||defined('DR')) throw new LogicException('Private CLI fixture root required.');
    $source=dirname(__DIR__);
    $parent=realpath(sys_get_temp_dir());
    if($parent===false) throw new RuntimeException('Fixture parent unavailable.');
    $root=$parent.'/cms-calculation-api-'.bin2hex(random_bytes(12));
    if(!mkdir($root,0700)) throw new RuntimeException('Cannot create private fixture root.');
    define('DR',$root);
    register_shutdown_function(static function()use($root,$source):void {
        require_once $source.'/system/content-backup.php';
        sps_backup_remove_tree($root);
    });
    if(!mkdir($root.'/data',0700)) throw new RuntimeException('Cannot create fixture data root.');
    return $source;
}
