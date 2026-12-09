#!/usr/bin/env python3
"""Build a verified, uninitialized clean CMS test installation; never touch a live site."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import runpy
import shutil
import stat
import subprocess
import sys
import tempfile
import zipfile

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[2]
PACKAGE = runpy.run_path(str(ROOT / 'system/cli/package-site.py'))
ASSETS = 'vendor/spatial-renderers/assets/'
PROVIDER = 'vendor/astronomy-php/library/'
RECEIPT = 'clean-install.json'
# The current distribution may include seed configuration, never a site DB.
SEED = {'data/.htaccess', 'data/layout.json', 'data/config/site-files/robots.txt',
        'data/logs/notifications.dat'}


def require(ok, message):
    if not ok:
        raise ValueError(message)


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def git(*args):
    return subprocess.check_output(['git', '-C', str(ROOT), *args], text=True).strip()


def inventory(sha):
    require(re.fullmatch('[a-f0-9]{40}', sha) and git('rev-parse', 'HEAD') == sha,
            'Use an exact detached or checked-out source SHA')
    require(not git('status', '--porcelain', '--untracked-files=all'), 'Source checkout is not clean')
    PACKAGE['verify_tree'](ROOT, check_install=True)
    records = PACKAGE['manifest_records']((ROOT / PACKAGE['MANIFEST']).read_bytes())
    selected = PACKAGE['install_records'](records)
    for name, (size, _) in selected.items():
        if name.startswith('data/'):
            require(name in SEED or (name.endswith('/.gitkeep') and size == 0),
                    'Non-seed data in source: ' + name)
            if name == 'data/logs/notifications.dat':
                require(size == 0, 'Nonempty notification history')
        require(not name.startswith((ASSETS, PROVIDER)), 'Already staged candidate bytes in clean source')
    return selected


def regular_members(root):
    require(root.resolve(strict=True) == root and root.is_dir(), 'Unsafe directory: ' + str(root))
    result = {}
    for p in root.rglob('*'):
        mode = p.lstat().st_mode
        require(not stat.S_ISLNK(mode) and (stat.S_ISDIR(mode) or stat.S_ISREG(mode)),
                'Unsafe member: ' + str(p))
        if stat.S_ISREG(mode):
            result[p.relative_to(root).as_posix()] = p
    return result


def check_blob(path, row):
    with path.open('rb') as stream:
        PACKAGE['check_bytes'](stream, *row, path.name)


def source_zip(path, selected):
    with zipfile.ZipFile(path, 'x', compression=zipfile.ZIP_DEFLATED) as archive:
        for name in sorted(selected):
            info = zipfile.ZipInfo(name, (1980, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            archive.writestr(info, (ROOT / name).read_bytes())
    # verify_install expects the full source inventory or an already selected map.
    PACKAGE['verify_install'](path, selected)


def renderer_rows(site, build, php):
    root = site / ASSETS.rstrip('/')
    raw = json.loads((root / 'receipt.json').read_bytes())
    require(raw['format'] == 1 and raw['build'] == build, 'Renderer receipt build')
    members = regular_members(root)
    expected = {'receipt.json', '.htaccess'}
    for row in raw['files']:
        name = row['path']
        require(PACKAGE['safe'](name) and name not in expected and name in members,
                'Unexpected staged renderer member')
        p = members[name]
        require(p.stat().st_size == row['bytes'] and digest(p) == row['sha256'],
                'Staged renderer digest: ' + name)
        expected.add(name)
    require(set(members) == expected, 'Unexpected files in staged renderer directory')
    # The module independently validates its runtime pins and required files.
    env = dict(__import__('os').environ, CMS_VISUALIZER_CANDIDATE=build)
    subprocess.run([php, '-r', 'define("BUILD_ID",$argv[1]);require $argv[2];'
                    'exit(veda_renderer_ready($argv[3])?0:1);', build,
                    str(ROOT/'modules/veda/renderer.php'), str(site)], env=env, check=True)
    return {ASSETS+n: digest(p) for n, p in sorted(members.items())}


def provider_rows(site):
    root = site / PROVIDER.rstrip('/')
    pin = json.loads((ROOT/'system/core/service-blocks/astronomy/provider-pin.json').read_bytes())
    members = regular_members(root)
    expected = {r['path']: (r['bytes'], r['git_blob_sha1']) for r in pin['files']}
    require(len(expected) == len(pin['files']) and members.keys() == expected.keys(),
            'Provider source membership differs from exact pin')
    for name, row in expected.items():
        check_blob(members[name], row)
    return {PROVIDER+n: digest(p) for n, p in sorted(members.items())}


def verify(directory, sha, selected, php):
    members = regular_members(directory)
    receipt = json.loads(members[RECEIPT].read_bytes())
    require(set(receipt) == {'format','source_sha','version','build','status','install_zip_sha256',
                             'install_files','renderers','provider','extensions'} and
            receipt['format'] == 1 and receipt['source_sha'] == sha and
            receipt['status'] == 'prepared-not-qualified', 'Invalid clean candidate receipt')
    version, number = PACKAGE['IDENTITY']['release_identity']((ROOT/'VERSION').read_bytes())
    build = str(number)
    require(receipt['version'] == version and receipt['build'] == build and
            receipt['install_files'] == len(selected) and
            type(receipt['renderers']) is bool and type(receipt['provider']) is bool,
            'Candidate identity differs')
    archive = directory / 'install.zip'
    require(digest(archive) == receipt['install_zip_sha256'], 'Installation ZIP changed')
    PACKAGE['verify_install'](archive, selected)
    site = directory / 'site'
    actual = regular_members(site)
    for name, row in selected.items():
        require(name in actual, 'Missing installation member: ' + name)
        check_blob(actual[name], row)
    extensions = {}
    if receipt['renderers']:
        extensions.update(renderer_rows(site, build, php))
    if receipt['provider']:
        extensions.update(provider_rows(site))
    require(extensions == receipt['extensions'], 'Prepared extension receipt differs')
    require(set(actual) == set(selected) | set(extensions), 'Unexpected installation files (including old site data)')
    require(set(members) == {RECEIPT, 'install.zip'} | {'site/'+name for name in actual},
            'Unexpected files outside prepared site')
    return receipt


def prepare(destination, sha, selected, php, renderers, provider):
    require(not destination.exists() and not destination.is_symlink(),
            'Destination must be new')
    version, number = PACKAGE['IDENTITY']['release_identity']((ROOT/'VERSION').read_bytes())
    build = str(number)
    with tempfile.TemporaryDirectory(prefix='.cms-clean-', dir=destination.parent) as temp:
        work = Path(temp).resolve()
        out = work/'candidate'
        out.mkdir(mode=0o700)
        site = out/'site'
        site.mkdir()
        archive = out/'install.zip'
        source_zip(archive, selected)
        with zipfile.ZipFile(archive) as z:
            # The exact verified inventory contains only canonical regular paths.
            for name in sorted(selected):
                path = site/name
                path.parent.mkdir(parents=True, exist_ok=True)
                with z.open(name) as src, path.open('xb') as dst:
                    shutil.copyfileobj(src, dst)
        extensions = {}
        if renderers:
            verified = work/'verified-vendors'
            subprocess.run([sys.executable,'-B',str(ROOT/'docs/tools/import-veda-vendors.py'),
                            '--output',str(verified)], check=True)
            subprocess.run([php,str(ROOT/'docs/tools/stage-browser-set.php'),
                            'spatial-renderers',str(verified),str(site),build], check=True)
            extensions.update(renderer_rows(site, build, php))
        if provider is not None:
            target = site / PROVIDER.rstrip('/')
            target.parent.mkdir(parents=True)
            subprocess.run([sys.executable,'-B',str(ROOT/'docs/tools/prepare-astro-provider.py'),
                            str(provider),str(target)], check=True)
            extensions.update(provider_rows(site))
        receipt = {'format':1,'source_sha':sha,'version':version,'build':build,
                   'status':'prepared-not-qualified','install_zip_sha256':digest(archive),
                   'install_files':len(selected),'renderers':renderers,'provider':provider is not None,
                   'extensions':extensions}
        (out/RECEIPT).write_text(json.dumps(receipt,sort_keys=True,indent=2)+'\n',encoding='utf-8')
        verify(out, sha, selected, php)
        require(not destination.exists() and not destination.is_symlink(), 'Destination appeared')
        out.rename(destination)
    return receipt


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sha',required=True)
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument('--output',type=Path)
    mode.add_argument('--check',type=Path)
    parser.add_argument('--renderers',action='store_true',help='Stage verified renderer assets separately')
    parser.add_argument('--provider-source',type=Path,help='Exact independently reviewed upstream checkout, test only')
    parser.add_argument('--php',default='php')
    args = parser.parse_args()
    require(args.output is not None or not (args.renderers or args.provider_source),
            'Extension options are only for preparation')
    selected = inventory(args.sha)
    dest = (args.output or args.check).absolute()
    require(dest.parent.resolve(strict=True) == dest.parent and not dest.is_relative_to(ROOT),
            'Use a canonical location outside the source checkout')
    if args.output:
        receipt = prepare(dest,args.sha,selected,args.php,args.renderers,args.provider_source)
    else:
        receipt = verify(dest,args.sha,selected,args.php)
    print('CLEAN_INSTALL_PREPARED=PASS build='+receipt['build']+
          ' files='+str(receipt['install_files'])+'; no site initialization, switch or release admission')
    print('CANDIDATE='+str(dest))


if __name__ == '__main__':
    main()
