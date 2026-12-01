<?php
// Finish a browser job interrupted after its files were deployed by managed-code-update.py.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
try {
    [$script,$site,$package,$payload,$wizard]=$argv;
    if (realpath($site)!==$site) throw new RuntimeException('Invalid site directory.');
    foreach (['release.json'=>$package,'release.zip'=>$payload,'folder.php'=>$wizard] as $name=>$sha) {
        $path=$site.'/install/'.$name;
        if (realpath($path)!==$path||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!hash_equals($sha,hash_file('sha256',$path)))
            throw new RuntimeException('Package verification failed: '.$name);
    }
    define('DR',$site);
    define('SPS_FOLDER_PACKAGE',$package);
    require $site.'/install/folder.php';
    $meta=folder_files();
    if ($meta['zip']!==$payload) throw new RuntimeException('Unexpected payload.');
    $dir=folder_dir($site);
    if (!$dir) throw new RuntimeException('Missing deployment record.');
    $control=folder_lock($dir,'control');
    $traffic=folder_lock($dir,'traffic');
    $job=folder_read($dir,'folder-job');
    $update=folder_read($dir,'update');
    if (($job['package']??null)!==$package||is_file($dir.'/update-request.json'))
        throw new RuntimeException('Another deployment is pending.');
    if ($job['phase']==='done'&&$update['phase']==='accepted') {echo "Already complete.\n";exit;}
    if ($job['phase']!=='database'||(!($update['phase']==='trial'&&$update['ticket']===$job['id'])&&$update['phase']!=='accepted'))
        throw new RuntimeException('Unexpected deployment phase. No change made.');
    foreach ($job['changes'] as $name=>$change) {
        if (($meta['files'][$name]??null)!==$change['new']||folder_hash(folder_path($site,$name))!==$change['new'])
            throw new RuntimeException('Deployed file differs: '.$name);
    }
    // Both locks are held. Only this CLI process may read the database through the offline fence.
    putenv('SKYBRIDGE_MAINTENANCE_DIR=');
    require $site.'/system/core/db-update.php';
    $plan=cms_db_update_preflight();
    if ($plan['changed']||$plan['from']!==$meta['target']||$plan['target']!==$meta['target'])
        throw new RuntimeException('Database or module migration still pending.');
    folder_open_site($dir,$job,true,$meta);
    echo "Verified. Database and modules are current. Browser update complete.\n";
} catch (Throwable $e) {fwrite(STDERR,$e->getMessage()."\n");exit(1);}
