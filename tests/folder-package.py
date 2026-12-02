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
    builder['build'](bundle)
    site = private / 'public'
    install = site / 'install'
    install.mkdir(parents=True)
    with zipfile.ZipFile(bundle) as archive:
        assert set(archive.namelist()) == {'.htaccess','index.php','folder.php','release.json','release.zip','template.php'}
        assert 'DirectoryIndex index.php' in archive.read('.htaccess').decode()
        archive.extractall(install)
    meta = json.loads((install / 'release.json').read_bytes())
    assert meta['target'] >= meta['base'] == 40
    assert hashlib.sha256((install / 'release.json').read_bytes()).hexdigest() in (install / 'index.php').read_text()
    with zipfile.ZipFile(install / 'release.zip') as archive:
        assert set(archive.namelist()) == set(meta['files'])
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
    # Verify an existing schema-40 site and independent cleanup.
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
    $db=new PDO('sqlite:'.$file);$db->exec('PRAGMA user_version=40');$db=null;chmod($file,0600);
    $_SERVER['REQUEST_METHOD']='POST';$_POST['folder']='check';$_SESSION=['csrf'=>'test'];
    ob_start();folder_owner($site);$html=ob_get_clean();
    if (!str_contains($html,'SQLite 40 → '.$meta['target'])||str_contains($html,'name="password"'))
        throw new Exception('Current baseline preflight failed');
    foreach([38,39] as $old) {
        $db=new PDO('sqlite:'.$file);$db->exec('PRAGMA user_version='.$old);$db=null;
        ob_start();folder_owner($site);$html=ob_get_clean();
        if (http_response_code()!==422||str_contains($html,'name="password"')) throw new Exception('Old schema accepted');
    }
    $db=new PDO('sqlite:'.$file);$db->exec('PRAGMA user_version=40');$db=null;
    $dir=$site.'/data/private/folder-deployment';mkdir($dir,0700);
    folder_record($dir,'folder-job',['phase'=>'done','package'=>SPS_FOLDER_PACKAGE]);
    folder_record($dir,'update',['phase'=>'accepted']);
    $_POST['folder']='cleanup';
    touch($site.'/install/foreign.txt');
    ob_start();folder_completed($dir);ob_end_clean();
    if (!is_file($site.'/install/index.php')||!is_file($site.'/install/foreign.txt')) throw new Exception('Lost foreign file');
    unlink($site.'/install/foreign.txt');
    ob_start();folder_completed($dir);$html=ob_get_clean();
    if (is_dir($site.'/install')||!str_contains($html,'очищена')||!is_file($file))
        throw new Exception('Cleanup did not preserve the site');
    """
    subprocess.run(['php','-r',existing,str(site)],check=True)
print('PASS: removable package, direct schema, unchanged user files, conflict, idempotent install and rollback.')
