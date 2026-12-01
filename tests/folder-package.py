#!/usr/bin/env python3
"""Verify the downloadable folder layout, conflict checks and repeatable file rollback."""
import hashlib
import json
from pathlib import Path
import runpy
import subprocess
import tempfile
import zipfile

root = Path(__file__).resolve().parents[1]
builder = runpy.run_path(str(root / 'docs/tools/folder-package.py'))
with tempfile.TemporaryDirectory() as work:
    private = Path(work)
    bundle = private / 'update.zip'
    builder['build'](bundle, development=True)
    site = private / 'public'
    install = site / 'install'
    install.mkdir(parents=True)
    with zipfile.ZipFile(bundle) as archive:
        assert set(archive.namelist()) == {'.htaccess','index.php','folder.php','release.json','release.zip'}
        assert 'DirectoryIndex index.php' in archive.read('.htaccess').decode()
        archive.extractall(install)
    meta = json.loads((install / 'release.json').read_bytes())
    assert meta['target'] >= meta['base'] == 38
    assert hashlib.sha256((install / 'release.json').read_bytes()).hexdigest() in (install / 'index.php').read_text()
    with zipfile.ZipFile(install / 'release.zip') as archive:
        assert set(archive.namelist()) == set(meta['files'])
        assert not any(n.startswith(('docs/','tests/','install/')) for n in archive.namelist())
        assert not any(f'system/core/migrations/{v:06d}.sql' in meta['files'] for v in range(27,39))
        for name, digest in meta['files'].items():
            assert hashlib.sha256(archive.read(name)).hexdigest() == digest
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
print('PASS: removable package, direct schema, unchanged user files, conflict, idempotent install and rollback.')
