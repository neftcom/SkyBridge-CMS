#!/usr/bin/env python3
"""Verify the downloadable folder layout, conflict checks and repeatable file rollback."""
import hashlib
import json
from pathlib import Path
import runpy
import subprocess
import tempfile
import zipfile
from native_runtime import require_php_extension, require_native_sqlite

root = Path(__file__).resolve().parents[1]
builder = runpy.run_path(str(root / 'docs/tools/folder-package.py'))
with tempfile.TemporaryDirectory() as work:
    private = Path(work)
    bundle = private / 'update.zip'
    assert (root/'install/update/manifest.json').is_file() and (root/'templates/base-minimal/template.json').is_file()
    assert not (root/'update').exists() and not (root/'demo').exists()
    builder['build'](bundle)
    site = private / 'public'
    install = site / 'install'
    install.mkdir(parents=True)
    with zipfile.ZipFile(bundle) as archive:
        assert set(archive.namelist()) == {'.htaccess','index.php','folder.php','release.json','release.zip','template.php'}
        assert archive.read('folder.php') == builder['folder_launcher_source'](root)
        assert b'<title>SkyBridge CMS</title>' in archive.read('template.php')
        assert 'DirectoryIndex index.php' in archive.read('.htaccess').decode()
        archive.extractall(install)
    meta = json.loads((install / 'release.json').read_bytes())
    contract = json.loads((root/'system/core/schema-contract.json').read_text())
    assert meta['target'] == contract['target'] and meta['base'] == contract['base']
    assert contract['base'] == contract['target'], 'pre-release clean-install contract'
    assert hashlib.sha256((install / 'release.json').read_bytes()).hexdigest() in (install / 'index.php').read_text()
    with zipfile.ZipFile(install / 'release.zip') as archive:
        assert set(archive.namelist()) == set(meta['files'])
        assert 'update/manifest.json' in meta['files'] and 'update/.htaccess' in meta['files']
        assert not any(n.startswith(('system/core/migrations/','modules/ai-chat/migrations/')) for n in meta['files'])
        assert not any(n.startswith(('docs/','tests/','downloads/','install/')) for n in archive.namelist())
        assert not any(f'system/core/migrations/{v:06d}.sql' in meta['files'] for v in range(1,41))
        for name, digest in meta['files'].items():
            assert hashlib.sha256(archive.read(name)).hexdigest() == digest
    require_php_extension("zip")
    program = r"""
    [$script,$site,$private]=$argv;
    define('SPS_FOLDER_PACKAGE',hash_file('sha256',$site.'/install/release.json'));
    require $site.'/install/folder.php';
    $meta=folder_files();
    if (isset(folder_runtime_files($meta)['update/manifest.json'])) throw new Exception('Temporary migrations became live code');
    $previous=['VERSION'=>hash('sha256','previous'),'retired-file'=>hash('sha256','retired')];
    $sample=['files'=>['VERSION'=>$meta['files']['VERSION'],'data/config/custom.dat'=>hash('sha256','default')],'prior'=>[]];
    folder_write($site.'/VERSION','previous');folder_write($site.'/retired-file','retired');
    folder_write($site.'/data/config/custom.dat','local',0600);
    $plan=folder_plan($site,$sample,$previous);
    if (array_keys($plan)!==['VERSION','retired-file']) throw new Exception('Unexpected changes');
    foreach ($plan as $name=>$item) folder_write($private.'/'.hash('sha256',$name),file_get_contents($site.'/'.$name),0600);
    folder_overlay($site,$private,$plan);folder_overlay($site,$private,$plan);
    if (is_file($site.'/retired-file')||hash_file('sha256',$site.'/VERSION')!==$meta['files']['VERSION']) throw new Exception('Install');
    folder_overlay($site,$private,$plan,true);folder_overlay($site,$private,$plan,true);
    if (file_get_contents($site.'/VERSION')!=='previous'||file_get_contents($site.'/retired-file')!=='retired') throw new Exception('Rollback');
    folder_write($site.'/VERSION','locally modified');
    try {folder_plan($site,$sample,$previous);throw new Exception('Conflict accepted');} catch (DomainException $e) {}
    if (file_get_contents($site.'/data/config/custom.dat')!=='local') throw new Exception('Lost settings');
    """
    subprocess.run(['php','-r',program,str(site),str(private)],check=True)
    require_native_sqlite(root)
    # The removable master rejects versions below the consolidated baseline.
    # Verify an existing current-schema site and independent cleanup.
    existing = r"""
    [$script,$site]=$argv;
    define('SPS_FOLDER_PACKAGE',hash_file('sha256',$site.'/install/release.json'));
    require $site.'/install/folder.php';
    $meta=folder_files();
    function sps_admin_post() {}
    folder_write($site.'/system/core/db-update.php', '<?php
        function cms_db_require_version(PDO $db): void {}
        function cms_db_update_plan(PDO $db): array {
            if (!$db->inTransaction() || (int)$db->query("PRAGMA query_only")->fetchColumn()!==1)
                throw new Exception("Expected a read-only snapshot");
            return ["from"=>(int)$db->query("PRAGMA user_version")->fetchColumn()];
        }');
    mkdir($site.'/data/private/core',0700,true);
    $file=$site.'/data/private/core/site.sqlite3';
    $db=new PDO('sqlite:'.$file);$db->exec('PRAGMA user_version='.$meta['base']);$db=null;chmod($file,0600);
    $_SERVER['REQUEST_METHOD']='POST';$_POST['folder']='check';$_SESSION=['csrf'=>'test'];
    ob_start();folder_owner($site);$html=ob_get_clean();
    if (!str_contains($html,'SQLite '.$meta['base'].' → '.$meta['target'])||str_contains($html,'name="password"'))
        throw new Exception('Current baseline preflight failed');
    foreach(range(1,$meta['base']-1) as $old) {
        $db=new PDO('sqlite:'.$file);$db->exec('PRAGMA user_version='.$old);$db=null;
        ob_start();folder_owner($site);$html=ob_get_clean();
        if (http_response_code()!==422||str_contains($html,'name="password"')) throw new Exception('Old schema accepted');
    }
    $db=new PDO('sqlite:'.$file);$db->exec('PRAGMA user_version='.$meta['base']);$db=null;
    $dir=$site.'/data/private/folder-deployment';mkdir($dir,0700);
    $temp=$dir.'/fixture/target/update';mkdir($temp,0700,true);
    $z=new ZipArchive();if ($z->open($site.'/install/release.zip')!==true) throw new Exception('ZIP');
    // Accepted cleanup normally executes against deployed core files. Supply
    // the real runtime from this exact package, not an incomplete mock site.
    foreach ($meta['files'] as $name=>$digest) if (!str_starts_with($name,'update/')&&str_starts_with($name,'system/')&&$name!=='system/core/db-update.php') {
        $bytes=$z->getFromName($name);
        if (!is_string($bytes)||!hash_equals($digest,hash('sha256',$bytes))) throw new Exception('Runtime fixture integrity');
        folder_write($site.'/'.$name,$bytes);
    }
    foreach ($meta['files'] as $name=>$digest) if (str_starts_with($name,'update/')) {
        $dest=$dir.'/fixture/target/'.$name;
        if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);
        file_put_contents($dest,$z->getFromName($name));
    }
    $z->close();folder_remove_staged_update($dir.'/fixture',$meta);
    if (is_dir($temp)||is_dir($site.'/update')) throw new Exception('Temporary update directory retained');
    folder_write($dir.'/traffic.lock','',0600);
    folder_record($dir,'deployment',['site'=>$site]);
    folder_record($dir,'folder-job',['phase'=>'done','package'=>SPS_FOLDER_PACKAGE,
        'launchers'=>['folder.php'=>hash_file('sha256',$site.'/install/folder.php')]]);
    folder_record($dir,'update',['phase'=>'accepted']);
    if (!defined('DR')) define('DR',$site);
    require_once $site.'/system/site-maintenance.php';
    require_once $site.'/system/private-storage.php';
    require_once $site.'/system/storage-atomic.php';
    require_once $site.'/system/admin-release.php';
    $target=sps_install_cleanup_target($site);
    if (($target['kind']??null)!=='local') throw new Exception('No accepted cleanup target');
    touch($site.'/install/foreign.txt');
    try {sps_install_cleanup($site,$target['token']);throw new LogicException('Foreign file accepted');}
    catch (RuntimeException $expected) {}
    if (!is_file($site.'/install/index.php')||!is_file($site.'/install/foreign.txt')) throw new Exception('Lost foreign file');
    unlink($site.'/install/foreign.txt');
    $before=hash_file('sha256',$file);
    $_POST['folder']='cleanup';
    ob_start();folder_completed($dir);$html=ob_get_clean();
    if (is_dir($site.'/install')||is_dir($site.'/update')||http_response_code()!==303||!is_file($file)
        ||hash_file('sha256',$file)!==$before)
        throw new Exception('Accepted automatic cleanup did not preserve the site');
    """
    subprocess.run(['php','-r',existing,str(site)],check=True)
print('PASS: removable package, direct schema, unchanged user files, conflict, idempotent install and rollback.')
