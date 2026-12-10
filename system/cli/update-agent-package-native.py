#!/usr/bin/env python3
"""UPDATE-WEB-03: admit signed core SQL to the existing native lifecycle.

No SQL execution, live DB access, service control or installation authority.
Only the trusted host may subsequently run the native CLI on a disposable
complete site and a coherent database snapshot under its maintenance fence.
"""
import os
from pathlib import Path
import runpy
import shutil

K = runpy.run_path(str(Path(__file__).with_name('update-agent-package-core.py')))
S, M, P, C, need = K['S'], K['M'], K['P'], K['C'], K['need']
FORMAT = 'skybridge.cms.native-core-migrations/1'


def schema_chain(contract, target, sources):
    P['shape'](contract, ('format','base','target','steps','objects'),
               'Invalid target native schema contract')
    base = contract['base']
    need(type(contract['format']) is int and contract['format'] == 1 and
         P['number'](base) and type(contract['target']) is int and
         contract['target'] == target and base <= target and
         type(contract['steps']) is dict and type(contract['objects']) is dict,
         'Invalid target native schema declaration')
    steps = contract['steps']
    need(len(steps) == target-base and
         all(base <= s <= target for s in sources), 'Unsupported native schema baseline')
    # The count check precedes the range: a tiny malformed manifest cannot
    # force allocation proportional to an attacker-controlled schema number.
    for version in range(base+1,target+1):
        need(P['digest'](steps.get(str(version))), 'Missing native migration digest')
    return steps


def core_inputs(offer, review, installed, contract, native):
    """Match the signed union of SQL inputs and select the installed chain."""
    need(offer['family'] in ('core-full','core-cumulative') and
         installed in offer['sources'], 'No exact native core source')
    target = offer['target']['schema']
    sources = [s['schema'] for s in offer['sources']]
    steps = schema_chain(contract,target,sources)
    effect = offer['database']['effect']
    need(effect in ('files-only','migration'), 'Core configuration needs separate native review')
    first = min(sources)
    union = {str(v):steps[str(v)] for v in range(first+1,target+1)}
    if effect == 'files-only':
        need(not union and native is None and not review['database_inputs'],
             'Files-only package has native migration work')
        return {}
    need(offer['database']['backend']=='sqlite' and bool(union),
         'No supported forward SQLite core migration')
    P['shape'](native,('format','steps'),'Invalid signed native core plan')
    need(native['format']==FORMAT and native['steps']==union,
         'Signed native core chain differs from target contract')
    expected = {f'database/migrations/{int(v):06d}.sql':h for v,h in union.items()}
    inputs = review['database_inputs']
    need(set(inputs)==set(expected) and
         all(inputs[p]['sha256']==h and inputs[p]['bytes']>0 for p,h in expected.items()),
         'SQL inventory differs from native core chain')
    return {str(v):union[str(v)] for v in range(installed['schema']+1,target+1)}


def prepare_native_core(root, stage_id, site, role, installed, backend, der, openssl, limits=None):
    """Create native update/manifest.json only from signed, verified inputs.

    Start with a new core preparation; do not accept a caller-supplied review
    receipt as authority. The selected native directory is never inside the
    live site. Independent component roots still need preserved composition.
    """
    need(backend=='sqlite','Native PostgreSQL update not qualified')
    limits = S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    work, plan = K['prepare_core'](root,stage_id,site,role,installed,backend,der,openssl,limits)
    try:
        private = {'uid':os.geteuid(),'gid':work.stat().st_gid}
        raw = K['metadata'](work,'offer.json',private,P['OFFER_LIMIT'])
        sig = K['metadata'](work,'offer.sig',private,64)
        offer = P['verify_offer'](raw,sig,der,openssl)
        manifest = K['metadata'](work,'manifest.json',private,limits['manifest_bytes'])
        review = M['parse_manifest'](manifest,offer)
        K['verify_tree'](work/'target',private,review['target'],True)
        path = 'system/core/schema-contract.json'
        need(path in review['target'],'Missing signed native schema contract')
        contract = C['decode'](K['transfer'](work/'target',path,private,review['target'][path],
                                             private=True,limit=limits['manifest_bytes']))
        native = None
        if review['database_plan'] is not None:
            data = K['transfer'](work,'database/plan.json',private,review['database_plan'],
                                 private=True,limit=limits['manifest_bytes'])
            native = M['parse_database_plan'](data,offer,review)['native_plan']
        selected = core_inputs(offer,review,installed,contract,native)
        if selected:
            update = work/'update'; update.mkdir(mode=0o700)
            files = {}
            total = sum(review['database_inputs'][f'database/migrations/{int(v):06d}.sql']['bytes']
                        for v in selected)
            need(plan['target_bytes']+total<=limits['expanded_bytes'] and
                 shutil.disk_usage(work).free>=total+limits['reserve_bytes'],
                 'Native migration preparation budget exceeded')
            for version,digest in selected.items():
                filename = f'{int(version):06d}.sql'
                source = 'database/migrations/'+filename
                name = 'core/'+filename
                K['transfer'](work,source,private,review['database_inputs'][source],
                              private=True,dest=update/name,dest_root=update)
                files[name]=digest
            S['write_private'](update/'manifest.json',M['canonical']({'format':1,'files':files})+b'\n')
            S['fsync_dir'](update/'core'); S['fsync_dir'](update)
        evidence = {'format':'skybridge.cms.native-core-inputs/1',
                    'state':'NATIVE_INPUTS_PREPARED_NOT_REHEARSED',
                    'core_operation':plan['operation'],'package_operation':stage_id,
                    'offer_sha256':plan['offer_sha256'],'manifest_sha256':plan['manifest_sha256'],
                    'source':installed,'target':offer['target'],'backend':backend,
                    'effect':offer['database']['effect'],'core_steps':selected,
                    'native_rehearsal_required':True,'apply_authorized':False}
        S['write_private'](work/'native-inputs.json',M['canonical'](evidence)+b'\n')
        S['fsync_dir'](work); S['fsync_dir'](Path(root))
        return work,evidence
    except BaseException:
        shutil.rmtree(work); S['fsync_dir'](Path(root))
        raise


def php_map(value):
    # PHP encodes an empty associative array as []; accept no nonempty list.
    if value == []:
        return {}
    need(type(value) is dict,'Invalid native map')
    return value


def check_native_plan(plan, source, target, core):
    P['shape'](plan,('from','target','core','modules','core_blocks','changed','id'),
               'Invalid native lifecycle plan')
    need(type(plan['from']) is int and type(plan['target']) is int and
         (plan['from'],plan['target'])==(source,target) and
         php_map(plan['core'])==core and plan['changed'] is bool(core) and
         P['digest'](plan['id']), 'Native core plan differs from admitted inputs')
    modules = php_map(plan['modules'])
    for row in modules.values():
        need(type(row) is dict and P['number'](row.get('from')) and
             type(row.get('target')) is int and row['from']==row['target'] and
             not php_map(row.get('steps')), 'Independent module migration not admitted')
    blocks = php_map(plan['core_blocks'])
    return modules,blocks


def compare_native_plans(evidence, baseline, candidate, after=None):
    """Check trusted CLI observations, not a substitute for actually running it.

    Baseline is the installed current plan, candidate is the native plan
    on a coherent isolated copy, and after is the post-migration plan.
    The host must also run native check, verify the copy and fence writers.
    No assertion here grants apply authority or qualifies a live site.
    """
    source,target=evidence['source']['schema'],evidence['target']['schema']
    core=evidence['core_steps']
    need(evidence['backend']=='sqlite' and evidence['apply_authorized'] is False,
         'Invalid isolated native evidence')
    original=check_native_plan(baseline,source,source,{})
    need(check_native_plan(candidate,source,target,core)==original,
         'Independent installed composition differs')
    if after is not None:
        need(check_native_plan(after,target,target,{})==original,
             'Native post-migration composition differs')
    return candidate['id']
