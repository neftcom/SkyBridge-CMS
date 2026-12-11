#!/usr/bin/env python3
"""Stage a pinned code-only visualizer update for the existing test-site owner UI."""
import argparse
import fcntl
import json
import os
from pathlib import Path
import pwd
import runpy
import shutil
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]
HOST = runpy.run_path(str(ROOT/'docs/tools/candidate-host.py'))
require, trusted, digest = (HOST[k] for k in ('require', 'trusted', 'DIGEST'))
RECIPE = ROOT/'docs/veda/test-update-release.json'
PREFIX = Path('/opt/skybridge-cms')
PHP = PREFIX/'php-8.4.28/bin/php'
FPM = PREFIX/'php-8.4.28/sbin/php-fpm'
CONF = Path('/etc/skybridge-cms/php-fpm.conf')
UNIT = 'skybridge-cms-php-fpm.service'
WEBUSER = 'skybridge-cms'


def git(*args):
    return subprocess.check_output(['git', '-C', ROOT, *args], text=True).strip()


def build_pair(work, recipe):
    old = work/'source'
    old.mkdir()
    with tempfile.TemporaryFile() as archive:
        subprocess.run(['git', '-C', ROOT, 'archive', recipe['baseline']], stdout=archive, check=True)
        archive.seek(0)
        subprocess.run(['tar', '-x', '-C', old], stdin=archive, check=True)
    require(not git('diff', '--name-only', recipe['source'], 'HEAD', '--', '.', ':(exclude)docs/**', ':(exclude)downloads/**',
                    ':(exclude)tests/**'), 'Operator and approved application source differ')
    files = []
    for source, name in ((old, 'baseline'), (ROOT, 'folder')):
        file = work/(name+'.zip')
        subprocess.run([sys.executable, '-I', '-B', source/'docs/tools/folder-package.py',
                        file, '--include-candidate-baseline'], check=True)
        file.chmod(0o600)
        files.append(file)
    return files


def check_live_members(site, changes, previous):
    for name in changes:
        live = site/name
        require(live.resolve()==live, 'Linked baseline path: '+name)
        if name in previous:
            require(live.is_file() and digest(live)==previous[name], 'Locally modified baseline: '+name)
        else:
            require(not os.path.lexists(live), 'New package file already exists: '+name)


def review(site, php, work, recipe):
    baseline, target = build_pair(work, recipe)
    contract = (site/'system/core/schema-contract.json').read_bytes()
    owner = HOST['M']['as_owner'](site/'data/private/core/site.sqlite3')
    require(HOST['M']['check_plan'](php, site, owner)==json.loads(contract)['target'],
            'The installed database has pending updates')
    identities, inventories = [], []
    for file in (baseline, target):
        inner = work/(file.stem+'-payload.zip')
        identities.append(HOST['extract_folder'](file, digest(file), inner, installed_contract=contract))
        with zipfile.ZipFile(inner) as archive:
            inventories.append(HOST['M']['members'](archive))
    before, after = identities
    require(before==HOST['current'](site) and before[1]==recipe['from_build'] and after[1]==recipe['build'],
            'Installed or prepared build differs from the approved transition')
    previous, following = HOST['M']['code_inventories'](*inventories)
    changes, _ = HOST['M']['code_roots'](previous, following)
    require(changes==set(recipe['files']), 'Unexpected files in the release transition')
    check_live_members(site, changes, previous)
    offer = HOST['offer_record'](dict(build=after[1], version=after[0],
        file=HOST['M']['folder_name'](after[1], after[0]), bytes=target.stat().st_size,
        sha256=digest(target), changes=recipe['changes'], status='candidate', source_commit=recipe['source']))
    return {'offer':offer, 'baseline':list(before), 'visualizer_test':{
        'operator':git('rev-parse','HEAD'), 'baseline_sha256':digest(baseline),
        'vendor_sha256':digest(ROOT/'docs/veda/vendor-git-lock.json')}}


def apply_reviewed(state, config, site, approval):
    offer, review_record = approval['offer'], approval['visualizer_test']
    baseline = trusted(state/'visualizer-baseline.zip', private=True)
    target = trusted(state/'visualizer-folder.zip', private=True)
    require(str(PHP)==config['php'] and UNIT==config['service'] and
            git('rev-parse','HEAD')==review_record['operator'] and
            digest(baseline)==review_record['baseline_sha256'] and digest(target)==offer['sha256'],
            'Operator, deployment or approved archives changed')
    work = Path(tempfile.mkdtemp(prefix='visualizer-run-', dir=state))
    env = dict(os.environ, LD_LIBRARY_PATH=str(PREFIX/'sqlite-3.54.1/lib'),
               PATH=str(PREFIX/'acceptance-tools/node-v22.22.0-linux-x64/bin')+':/usr/sbin:/usr/bin:/sbin:/bin',
               PYTHONDONTWRITEBYTECODE='1')
    with (work/'update.log').open('xb') as log:
        subprocess.run(['/bin/bash', ROOT/'docs/tools/managed-test-visualizer-update.sh',
            review_record['operator'], site, PHP, FPM, CONF, UNIT, WEBUSER, baseline,
            review_record['baseline_sha256'], review_record['vendor_sha256'], work,
            '--expected-folder-sha256', offer['sha256'], '--writers-paused'],
            cwd=ROOT, env=env, stdout=log, stderr=subprocess.STDOUT, check=True)
    require(HOST['current'](site)==(offer['version'],offer['build']), 'Installed version differs')


def check_prior_offer(state, prior, approval):
    if not prior or prior==approval:
        return
    phase=HOST['read'](state/'status.json')['phase']
    if phase=='accepted':
        return
    if (phase in ('available','prepared','failed') and 'visualizer_test' in prior and
            prior['offer']==approval['offer'] and prior['baseline']==approval['baseline'] and
            all(prior['visualizer_test'].get(k)==approval['visualizer_test'][k]
                for k in ('baseline_sha256','vendor_sha256'))):
        return
    previous=HOST['offer_record'](prior['offer'])
    installed=approval['baseline'][1]
    build_order=HOST['IDENTITY']['build_key']
    require(phase in ('available','prepared','failed') and build_order(previous['build'])<=build_order(installed)
            and tuple(prior['baseline'])!=tuple(approval['baseline']),
            'Another candidate is already approved: '+str(previous['build'])+' ('+phase+')')
    HOST['save'](state/('superseded-'+previous['sha256']+'.json'),prior)
    print(f"Archived obsolete approval for {previous['build']}; installed build {installed}",flush=True)


def publish_approval(state,site,work,approval):
    with (state/'control.lock').open('a+b') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX|fcntl.LOCK_NB)
        require(not HOST['pending'](site) and HOST['current'](site)==tuple(approval['baseline']),
                'Deployment changed during review')
        prior=HOST['approval'](state)
        check_prior_offer(state,prior,approval)
        # Invalidate the prior selection before replacing files across filesystems.
        (state/'approval.json').unlink(missing_ok=True)
        for name in ('baseline', 'folder'):
            with tempfile.NamedTemporaryFile(dir=state,delete=False) as out, (work/(name+'.zip')).open('rb') as src:
                shutil.copyfileobj(src,out)
                out.flush()
                os.fsync(out.fileno())
            Path(out.name).replace(state/('visualizer-'+name+'.zip'))
        HOST['save'](state/'approval.json',approval)
        HOST['set_phase'](state,'prepared')


def stage(site):
    require(os.geteuid()==0,'Use the test host operator')
    os.umask(0o077)
    for path in (ROOT, *ROOT.parents):
        trusted(path, directory=True)
    require(not git('status','--porcelain','--untracked-files=all'), 'Operator checkout has local edits')
    site = HOST['safe_site'](site)
    trusted(site.parent, directory=True)
    for binary in (PHP, FPM, CONF):
        trusted(binary)
    user = pwd.getpwnam(WEBUSER)
    require((site/'data/private/core/site.sqlite3').stat().st_uid==user.pw_uid, 'Unexpected site account')
    recipe = json.loads(RECIPE.read_bytes())
    require(all(HOST['REV'].fullmatch(recipe[k]) for k in ('baseline','source')), 'Invalid source pins')
    os.environ['LD_LIBRARY_PATH']=str(PREFIX/'sqlite-3.54.1/lib')
    with tempfile.TemporaryDirectory(prefix='visualizer-offer-') as name:
        work=Path(name)
        approval=review(site, PHP, work, recipe)
        group=subprocess.check_output(['id','-gn',WEBUSER],text=True).strip()
        subprocess.run([sys.executable,'-I','-B',ROOT/'docs/tools/candidate-host-config.py','configure',
            '--site',site,'--php',PHP,'--service',UNIT,'--web-user',WEBUSER,'--web-group',group,
            '--no-external-writers','--relocate-operator'], check=True)
        state=HOST['state_path'](site)
        publish_approval(state,site,work,approval)
    # Verify the real socket and peer credentials using the site's PHP account.
    php_probe = """require $argv[1].'/system/admin-candidate-host.php';
$r=sps_candidate_host_request($argv[1], ['operation'=>'status']);
exit(($r['phase']??null)==='prepared' && ($r['offer']['build']??null)===(int)$argv[2]
    && ($r['visualizer_operator']??null)===$argv[3] ? 0 : 1);"""
    subprocess.run(['/usr/sbin/runuser','-u',WEBUSER,'--','env',
        'LD_LIBRARY_PATH='+str(PREFIX/'sqlite-3.54.1/lib'),PHP,'-r',php_probe,'--',site,
        str(approval['offer']['build']),approval['visualizer_test']['operator']],cwd=site,check=True)
    print('WEB_UPDATE_READY='+str(approval['offer']['build']), flush=True)
    print('https://'+site.name+'/vid/update.php', flush=True)


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--site',type=Path,required=True)
    parser.add_argument('--no-external-writers',required=True,action='store_true')
    args=parser.parse_args()
    stage(args.site)
