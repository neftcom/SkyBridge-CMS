#!/usr/bin/env python3
"""Candidate archive manifest, exact inventories and ownership boundaries.

No network, filesystem switch, SQL execution or installation authority.
The later native executor must still validate each component contract.
"""
import hashlib
import json
from pathlib import Path
import re
import runpy
import unicodedata

P = runpy.run_path(str(Path(__file__).with_name('update-agent-package-contract.py')))
C = P['C']
need = C['require']
FORMAT = 'skybridge.cms.package-manifest/1'
PLAN_FORMAT = 'skybridge.cms.package-database-plan/1'
CORE_ROOT_FILES = {'.htaccess','LICENSE-MIT.txt','NOTICE.md','VERSION','account.php',
                   'block-action.php','error.php','index.php','workspace-file.php'}
CORE_TEMPLATE_FILES = {'ban.php','ipban.php','refer.php','template_not_found.php','themes.json'}
PRIVILEGED = {'update-agent.py','update-agent-contract.py','update-agent-executor.py',
              'update-agent-db.php','update-agent-trust.py','update-agent-supervisor.py',
              'update-agent-package-contract.py','update-agent-package-manifest.py',
              'update-agent-package-stage.py','update-agent-package-core.py',
              'update-agent-package-native.py','update-agent-package-data.py',
              'update-agent-package-pg-gate.py','update-agent-package-pg-transaction.py',
              'update-agent-package-pg-maintenance.py','update-agent-package-pg-identity.py',
              'update-agent-package-rehearsal.py','update-agent-package-switch.py',
              'update-agent-package-transaction.py','update-agent-package-handoff.py',
              'update-agent-package-privileged.py','update-agent-package-isolation.py',
              'update-agent-package-module.py','update-agent-package-module-data.py',
              'update-agent-package-vendor.py','update-agent-package-composition.py',
              'update-agent-package-dispatch.py','update-agent-package-operation.py',
              'update-agent-package-application.py','update-agent-package-module-rehearsal.py',
              'update-agent-package-module-switch.py','update-agent-package-vendor-rehearsal.py',
              'update-agent-package-composition-rehearsal.py','update-agent-package-view.py',
              'update-agent-package-service.py','update-agent-package-deployment.py',
              'update-agent-package-daemon.py'}
DB_NAMES = re.compile(r'\.(?:sql|sqlite|sqlite3|db|db3)(?:\.(?:gz|zip))?$', re.I)


def canonical(value):
    return json.dumps(value,ensure_ascii=False,sort_keys=True,separators=(',',':'),allow_nan=False).encode()


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def member_path(name):
    need(type(name) is str and 0 < len(name.encode('utf-8')) <= 1024 and
         name == unicodedata.normalize('NFC',name) and
         not any(c in name for c in ('\\',':')) and
         not any(unicodedata.category(c).startswith('C') for c in name),
         'Invalid package member path')
    parts = name.split('/')
    need(all(p not in ('','.','..') and len(p.encode('utf-8')) <= 255 and
             not p.endswith(('.', ' ')) and not p.startswith(' ') for p in parts),
         'Invalid path component')
    return parts


def collision_check(names):
    # Check every directory prefix too: A/x and a/y are ambiguous on a
    # case-insensitive filesystem, even if the full paths are distinct.
    seen = {}; leaves = set()
    for name in names:
        parts = member_path(name)
        need(name not in leaves,'Duplicate package path')
        leaves.add(name)
        for i in range(1,len(parts)+1):
            prefix = '/'.join(parts[:i]); key = prefix.casefold()
            need(key not in seen or seen[key] == prefix,'Case-colliding package path')
            seen[key] = prefix
    for name in leaves:
        parts = name.split('/')
        need(not any('/'.join(parts[:i]) in leaves for i in range(1,len(parts))),
             'File/directory package collision')


def db_material(path):
    parts = path.lower().split('/')
    return bool(DB_NAMES.search(path)) or any(p in ('migrations','migration','database','update') for p in parts)


def owned(offer, path):
    parts = member_path(path); family = offer['family']; ident = offer['id']
    low = [p.casefold() for p in parts]
    # No hidden executable or state path except the reviewed .htaccess
    # protection files in a permitted tree. Do not follow links.
    need(all(not p.startswith('.') or p == '.htaccess' for p in parts),
         'Hidden package member')
    if family.startswith('core-'):
        if len(parts) == 1:
            ok = path in CORE_ROOT_FILES
        elif parts[0] == 'system':
            ok = not (low[:3] == ['system','core','service-blocks'] or
                      (low[:2] == ['system','cli'] and low[-1] in PRIVILEGED))
        elif parts[0] == 'vid':
            ok = True
        elif parts[0] == 'templates':
            ok = ((len(parts)==2 and parts[1] in CORE_TEMPLATE_FILES) or
                  (len(parts)>2 and parts[1]=='admin' and low[2]!='modules'))
        else:
            ok = False
    elif family == 'module':
        ok = (len(parts)>2 and parts[:2]==['modules',ident]) or (
            len(parts)>4 and parts[0]=='templates' and P['ID'].fullmatch(parts[1]) and
            parts[2:4]==['modules',ident])
    elif family == 'vendor':
        ok = len(parts)>2 and parts[:2]==['vendor',ident]
    elif family == 'block':
        ok = len(parts)>4 and parts[:4]==['system','core','service-blocks',ident]
    elif family == 'template':
        # Module-owned presentation fragments need a reviewed exact ownership
        # registry; until that is supplied, reject their ambiguous namespace.
        ok = len(parts)>2 and parts[:2]==['templates',ident] and ident!='admin' and low[2]!='modules'
        need(not db_material(path),'Template contains database material')
    else:
        ok = False
    need(ok,'Package path outside reviewed ownership')
    return path


def file_entry(value, path_check):
    P['shape'](value,('path','bytes','sha256'),'Invalid file inventory row')
    path_check(value['path'])
    need(P['number'](value['bytes'],0,2**63-1) and P['digest'](value['sha256']),
         'Invalid file receipt')
    return value


def inventory(rows, path_check):
    need(type(rows) is list,'Invalid file inventory')
    result = {}
    for value in rows:
        row = file_entry(value,path_check)
        name = row['path']
        need(name not in result,'Duplicate file receipt')
        result[name] = row
    collision_check(result)
    need(list(result)==sorted(result),'Inventory must use canonical path order')
    return result


def inventory_digest(rows):
    return sha(canonical(list(rows.values())))


def changes(before,after):
    return {'add':sorted(after.keys()-before.keys()),
            'replace':sorted(p for p in before.keys() & after.keys() if before[p]!=after[p]),
            'delete':sorted(before.keys()-after.keys())}


def storage_changed(before,after,change):
    fixed = {'system/core/db.php','system/core/db-update.php',
             'system/core/db-migrations.php','system/cli/database-update.php',
             'system/core/schema-contract.json','system/core/module-defaults.json',
             'system/core/page-seed.json','system/core/vendor-registry.json'}
    return any(p in fixed or db_material(p) or
               re.fullmatch(r'system/core/(?:module-schema-|schema-)[^/]+',p)
               for key in ('add','replace','delete') for p in change[key])


def migration_path(path):
    parts = member_path(path)
    need(len(parts)==3 and parts[:2]==['database','migrations'] and
         re.fullmatch(r'[0-9]{6}(?:-[a-z0-9]+(?:-[a-z0-9]+)*)?\.sql',parts[2]),
         'Invalid staged migration input')
    return path


def parse_manifest(raw,offer):
    need(sha(raw)==offer['artifact']['manifest_sha256'],'Manifest digest differs')
    value = C['decode'](raw)
    P['shape'](value,('format','family','id','target','files','sources','database'),
               'Invalid archive manifest fields')
    need(value['format']==FORMAT and (value['family'],value['id'],value['target'])==
         (offer['family'],offer['id'],offer['target']),'Archive identity differs from signed offer')
    check = lambda p: owned(offer,p)
    after = inventory(value['files'],check)
    need(bool(after) and inventory_digest(after)==offer['target']['inventory_sha256'],
         'Target inventory differs from signed receipt')
    # Required presentation/registration entrypoints. Native package review
    # must subsequently inspect their actual contents and exact contracts.
    family,ident = offer['family'],offer['id']
    required = {'module':f'modules/{ident}/module.json','vendor':f'vendor/{ident}/vendor.json',
                'block':f'system/core/service-blocks/{ident}/service.php',
                'template':f'templates/{ident}/template.json'}
    if family.startswith('core-'):
        need({'VERSION','system/core/db.php','index.php','.htaccess'}<=set(after),'Incomplete core inventory')
    else:
        need(required[family] in after,'Missing component entrypoint')
    sources = value['sources']
    need(type(sources) is list and len(sources)==len(offer['sources']),
         'Missing signed source inventories')
    transitions = []
    for row,source in zip(sources,offer['sources']):
        P['shape'](row,('receipt','files','delete'),'Invalid source inventory')
        need(row['receipt']==source,'Source receipt differs')
        before = inventory(row['files'],check)
        need((source is None and not before) or
             (source is not None and inventory_digest(before)==source['inventory_sha256']),
             'Source inventory differs from signed receipt')
        delta = changes(before,after)
        need(row['delete']==delta['delete'],'Explicit deletion list differs')
        if offer['database']['effect']=='files-only':
            need(not storage_changed(before,after,delta),'Files-only transition changes database materials')
        transitions.append({'source':source,'before':before,'changes':delta})
    # Full core and components deliver the whole target inventory. Cumulative
    # core patches contain only net changed/new members, never deleted bytes.
    if family=='core-cumulative':
        delta=transitions[0]['changes']; shipped={p:after[p] for p in delta['add']+delta['replace']}
    else:
        shipped=after
    db=value['database']
    P['shape'](db,('effect','backend','plan','inputs'),'Invalid manifest database declaration')
    intent=offer['database']
    need((db['effect'],db['backend'])==(intent['effect'],intent['backend']),'Database declaration differs')
    inputs=inventory(db['inputs'],migration_path)
    if intent['effect']=='files-only':
        need(db['plan'] is None and not inputs,'Unexpected database work')
        plan=None
    else:
        plan=file_entry(db['plan'],lambda p:need(p=='database/plan.json','Invalid database plan path'))
        need(plan['sha256']==intent['plan_sha256'] and plan['bytes']>0,'Signed database plan differs')
        need(intent['effect']=='migration' or not inputs,'Configuration contains migration SQL')
    # The archive has exactly one manifest, the reviewed payload and (if
    # declared) private database input files. No extract-to-live member names.
    members={'payload/'+p:row for p,row in shipped.items()}
    if plan is not None: members[plan['path']]=plan
    members.update(inputs)
    collision_check(['manifest.json',*members])
    return {'target':after,'transitions':transitions,'members':members,
            'database_plan':plan,'database_inputs':inputs}


def parse_database_plan(raw,offer,review):
    need(sha(raw)==offer['database']['plan_sha256'],'Database plan digest differs')
    v=C['decode'](raw)
    P['shape'](v,('format','family','id','backend','effect','target','sources','inputs','native_plan'),
               'Invalid staged database plan')
    need(v['format']==PLAN_FORMAT and (v['family'],v['id'],v['backend'],v['effect'],v['target'],v['sources'])==
         (offer['family'],offer['id'],offer['database']['backend'],offer['database']['effect'],
          offer['target'],offer['sources']),'Database plan context differs')
    need(inventory(v['inputs'],migration_path)==review['database_inputs'] and type(v['native_plan']) is dict,
         'Database input inventory differs')
    # native_plan is opaque signed JSON for the existing native lifecycle.
    # No generic command/SQL dispatcher is created here. Actual native plan
    # admission and proof of no unexpected effects remain future gates.
    return v


def validate_payload_metadata(offer,review,read):
    # Full and cumulative transport must at least bind VERSION when shipped.
    # Component manifest schema/ownership admission is separately required.
    family,ident=offer['family'],offer['id']
    if family.startswith('core-') and 'payload/VERSION' in review['members']:
        version,build=C['release_identity'](read('payload/VERSION',256))
        need((version,build)==(offer['target']['version'],offer['target']['build']),'Target VERSION differs')
    if family.startswith('core-'):
        # The unchanged storage contract is checked by the signed inventories;
        # when the actual db.php is shipped verify its declared schema too.
        if 'payload/system/core/db.php' in review['members']:
            m=re.search(rb'const CMS_DB_SCHEMA=(\d+);',read('payload/system/core/db.php',1048576))
            need(m is not None and int(m[1])==offer['target']['schema'],'Target core schema differs')
        return
    if family=='block':
        return # Native block definition lives in the common catalogue.
    path={'module':f'modules/{ident}/module.json','vendor':f'vendor/{ident}/vendor.json',
          'template':f'templates/{ident}/template.json'}[family]
    m=C['decode'](read('payload/'+path,1048576))
    need(type(m) is dict and m.get('version')==offer['target']['version'],'Component version differs')
    if family!='template':
        need(m.get('id')==ident,'Component identity differs')
    if family=='module':
        need(m.get('api')==offer['target']['api'],'Module API differs')
        need(m.get('schema_version')==offer['target']['schema'] if m.get('storage')=='sql'
             else offer['target']['schema'] is None,'Module schema differs')
        # A signed module may contain only its own explicitly listed theme
        # files. Native manifest validation will check the remaining fields.
        declared=m.get('template_files',[])
        actual=sorted(p for p in review['target'] if p.startswith('templates/'))
        need(type(declared) is list and all(type(p) is str for p in declared) and
             sorted(declared)==actual,'Module template ownership differs')
    elif family=='vendor':
        need(m.get('core_api')==offer['target']['api'],'Vendor API differs')
    else:
        need(m.get('schema')=='sps.theme','Invalid template manifest identity')
        # setup is declarative only. No settings are read/applied here.
        need('setup' not in m or type(m['setup']) is dict,'Invalid template setup declaration')
