#!/usr/bin/env python3
"""Protocol 2 host configuration, signed slot and independently enrolled receipts.

The root operator supplies the reviewed bundle's privileged hashes and
initial installation inventory. No enrollment from a web request or from
a live scan. The legacy baseline remains untouched and is not usable
for a subsequent v1 update after protocol 2 has changed the site.
"""
import os
from pathlib import Path
import runpy
import stat
import sys
import time

HERE=Path(__file__).resolve().parent
A=runpy.run_path(str(HERE/'update-agent.py'))
V=runpy.run_path(str(HERE/'update-agent-package-privileged.py'))
W=runpy.run_path(str(HERE/'update-agent-package-switch.py'))
I=runpy.run_path(str(HERE/'update-agent-package-isolation.py'))
C,E,T=A['C'],A['E'],A['T']
K,S,M,P,R,need=[W[n] for n in ('K','S','M','P','R','need')]
H=I['H']
FORMAT='skybridge.cms.package-host/2'
INSTALL='skybridge.cms.package-installation/1'
BASELINE='package-installation.json'
CACHE='package-catalogue-cache.json'
CATALOGUE='package-catalog.json'
RECORD_LIMIT=16*2**20
ADMISSION='skybridge.cms.component-admission/1'
COMPONENT_CAPABILITIES=('block-files','module','template-files','vendor-configuration','vendor-files')


def root_bytes(path,limit):
    path=C['absolute'](str(path));C['trusted_root'](path)
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        st=os.fstat(fd)
        need(stat.S_ISREG(st.st_mode) and st.st_nlink==1 and st.st_uid==0 and
             not st.st_mode&0o7022 and 0<st.st_size<=limit,'Unprotected operator input')
        with os.fdopen(os.dup(fd),'rb') as f: raw=f.read(limit+1)
        need(len(raw)==st.st_size and K['stamp'](os.fstat(fd))==K['stamp'](st) and
             K['stamp'](path.lstat())==K['stamp'](st),'Operator input changed')
        return raw
    finally:
        os.close(fd)


def component_admission_record(c,legacy,capabilities):
    """Describe an explicit operator decision, not a qualification result.

    Bind the opt-in to the exact separately signed slot, enrolled host
    identities, service profile and isolated runtime. No wildcard, package
    supplied authority, web input or PostgreSQL admission is supported.
    """
    need(type(capabilities) is list and bool(capabilities) and
         all(type(x) is str and x in COMPONENT_CAPABILITIES for x in capabilities) and
         len(set(capabilities))==len(capabilities),'Invalid component capabilities')
    p=legacy['profile']
    site,state=Path(p['site']),Path(p['state'])
    need(E['node'](site) is not None and E['node'](state) is not None,
         'Missing component admission host identity')
    return {'format':ADMISSION,'backend':'sqlite',
            'site_id':E['node'](site),'state_id':E['node'](state),
            'legacy_sha256':M['sha'](M['canonical'](legacy)),
            'bundle_build':c['bundle']['build'],'bundle_sha256':c['bundle']['sha256'],
            'manifest_sha256':M['sha'](root_bytes(c['manifest'],RECORD_LIMIT)),
            'runtime_sha256':M['sha'](M['canonical']({
                k:c[k] for k in ('runtime','runtime_rows','handoff','rehearsal_role','limits')})),
            'capabilities':sorted(capabilities)}


def component_capabilities(c,legacy):
    if 'component_admission' not in c:
        return frozenset()
    value=c['component_admission']
    need(type(value) is dict,'Invalid component admission decision')
    expected=component_admission_record(c,legacy,value.get('capabilities'))
    need(M['canonical'](value)==M['canonical'](expected),
         'Component admission is not bound to this exact slot and host')
    return frozenset(expected['capabilities'])


def config(path):
    need(os.geteuid()==0,'Root-owned protocol 2 deployment required')
    path=C['absolute'](str(path))
    C['trusted_root'](path,private=True)
    c=H['protected_json'](path,RECORD_LIMIT)
    fields=('format','legacy_config','bootstrap','slot','manifest','signature','bundle',
            'handoff','runtime','runtime_rows','rehearsal_role','limits')
    P['shape'](c,fields+('component_admission',) if 'component_admission' in c else fields,
               'Invalid protocol 2 host configuration')
    need(c['format']==FORMAT,'Unsupported protocol 2 configuration')
    legacy=A['config'](c['legacy_config']);p=legacy['profile']
    site,state=Path(p['site']),Path(p['state'])
    limits=S['budget'](c['limits'])
    H['root_directory'](state,0o700)
    paths={n:C['absolute'](c[n]) for n in ('legacy_config','bootstrap','slot','manifest','signature','handoff','runtime')}
    for n in ('bootstrap','manifest','signature'): C['trusted_root'](paths[n])
    for n in ('slot','runtime','handoff'): C['trusted_root'](paths[n],True)
    for x in (path,*paths.values()):
        H['separate'](site,x);H['separate'](state,x)
    for a,b in (('slot','runtime'),('slot','handoff'),('runtime','handoff'),('bootstrap','slot')):
        H['separate'](paths[a],paths[b])
    H['root_directory'](paths['handoff'],0o711)
    P['shape'](c['bundle'],('build','sha256','files'),'Missing independently reviewed slot bundle receipt')
    P['build'](c['bundle']['build'])
    need(P['digest'](c['bundle']['sha256']) and type(c['bundle']['files']) is dict and
         set(c['bundle']['files'])=={'system/cli/'+n for n in V['FILES']} and
         all(P['digest'](h) for h in c['bundle']['files'].values()),'Invalid reviewed privileged bundle inventory')
    I['isolated_role'](c['rehearsal_role'],p['roles'])
    component_capabilities(c,legacy)
    return c,legacy,limits


def signed_slot(c,legacy):
    """Used by the independently trusted bootstrap BEFORE executing the slot."""
    p=legacy['profile'];trust=T['load'](p['state']);bundle=c['bundle']
    raw=root_bytes(c['manifest'],RECORD_LIMIT);signature=root_bytes(c['signature'],64)
    need(len(signature)==64,'Invalid slot signature length')
    return V['authorize_slot'](raw,signature,trust,p['openssl_cli'],
        {'build':bundle['build'],'sha256':bundle['sha256']},bundle['files'],Path(c['slot']))


def unit_plan(config_path,c,legacy):
    p=legacy['profile'];python=Path(sys.executable).resolve();C['trusted_root'](python)
    name,service=A['unit_text'](p,Path(config_path),Path(c['bootstrap']),python)
    args=str(python)+' -I '+c['bootstrap']
    tag=A['site_tag'](p['site'])
    units=[p['service']['unit'],*legacy['writer_units']]
    drops={str(Path('/etc/systemd/system')/(u+'.d')/('90-skybridge-cms-'+tag+'.conf')):
           '[Service]\nExecStartPre=+'+args+' guard --config '+str(config_path)+' --unit '+u+'\n' for u in units}
    return {'unit':name,'service':service,'dropins':drops,'start':args+' serve --config '+str(config_path),
            'guard':{u:args+' guard --config '+str(config_path)+' --unit '+u for u in units}}


def legacy_idle(state,site,*,fence=True):
    for name in ('pending.json','prune.json','request.json','agent-proposal','agent-transition.json'):
        need(E['node'](state/name) is None,'Legacy or privileged update is pending')
    if fence: need(E['node'](site/'.cms-update-fence') is None,'Site maintenance fence exists')


def component_map(rows,inventory):
    need(type(rows) is list,'Invalid enrolled component receipts')
    result={};owned={}
    for row in rows:
        P['shape'](row,('family','component','receipt'),'Invalid component receipt')
        key=(row['family'],row['component'])
        need(key[0] in P['COMPONENTS'] and key not in result,'Duplicate or unknown component')
        P['component_id'](*key);result[key]=P['receipt'](key[0],row['receipt'])
        owned[key]={}
    need(list(result)==sorted(result),'Noncanonical component receipt order')
    for path,row in inventory.items():
        parts=M['member_path'](path);key=None
        if parts[0]=='modules' and len(parts)>2: key=('module',parts[1])
        elif parts[0]=='vendor' and len(parts)>2: key=('vendor',parts[1])
        elif parts[:3]==['system','core','service-blocks'] and len(parts)>4: key=('block',parts[3])
        elif parts[0]=='templates' and len(parts)>2:
            if len(parts)>4 and parts[2]=='modules': key=('module',parts[3])
            else: key=('template',parts[1])
        if key in owned:
            M['owned']({'family':key[0],'id':key[1]},path);owned[key][path]=row
    for key,receipt in result.items():
        need(owned[key] and M['inventory_digest'](owned[key])==receipt['inventory_sha256'],
             'Component receipt differs from independent inventory')
    return result


class Installation:
    def __init__(self,profile,limits):
        self.site=Path(profile['site']);self.state=S['private_root'](profile['state'],self.site)
        self.role=profile['roles']['code'];self.limits=limits
        self.private={'uid':os.geteuid(),'gid':self.state.stat().st_gid}

    def read(self,name,limit=RECORD_LIMIT):
        if E['node'](self.state/name) is None: return None
        return C['decode'](K['metadata'](self.state,name,self.private,limit))

    def validate(self,j):
        P['shape'](j,('format','site_id','state_id','backend','core','components',
                      'component_rows','privileged_rows','last_operation'),'Invalid installation record')
        need(j['format']==INSTALL and j['site_id']==E['node'](self.site) and
             j['state_id']==E['node'](self.state) and j['backend']=='sqlite' and
             (j['last_operation'] is None or type(j['last_operation']) is str and E['ID'].fullmatch(j['last_operation'])),
             'Installation identity or backend differs')
        P['receipt']('core-full',j['core'])
        independent=M['inventory'](j['component_rows'],R['component_path'])
        privileged=M['inventory'](j['privileged_rows'],W['privileged_path'])
        need(not set(independent)&set(privileged) and len(independent)+len(privileged)<=self.limits['members'] and
             sum(row['bytes'] for row in [*independent.values(),*privileged.values()])<=self.limits['expanded_bytes'],
             'Installation inventory budget or ownership differs')
        return component_map(j['components'],independent),independent,privileged

    def load(self):
        j=self.read(BASELINE);need(j is not None,'No independently enrolled installation record')
        self.validate(j)
        return j

    def verify(self,j):
        _,independent,privileged=self.validate(j)
        core=K['verify_enrolled_core'](self.site,self.role,j['core'],self.limits)
        R['verify_components'](self.site,self.role,independent)
        with K['directory'](self.site,['system','cli'],self.role) as fd:
            names=K['list_names'](fd)
        actual={'system/cli/'+n for n in names if n in M['PRIVILEGED']}
        need(actual==set(privileged),'Privileged site source inventory differs')
        for n,row in privileged.items(): K['transfer'](self.site,n,self.role,row)
        # Exact system/templates/vid roots include protected siblings.
        expected={**core,**independent,**privileged}
        need(len(expected)==len(core)+len(independent)+len(privileged),'Overlapping installation inventory')
        W['verify_roots'](self.site,self.role,
                          sorted({n.split('/')[0] for n in expected}),expected)
        return expected

    def enroll(self,initial,expected_sha256,legacy):
        """Under common lock, before protocol switch, independent baseline only."""
        need(P['digest'](expected_sha256) and M['sha'](initial)==expected_sha256,
             'Initial receipt digest differs')
        need(self.read(BASELINE) is None,'Protocol 2 installation already enrolled')
        legacy_idle(self.state,self.site)
        need(type(legacy) is dict and {'build','version','schema','files'}<=set(legacy) and
             type(legacy['files']) is dict,'Missing independently enrolled legacy baseline')
        j=C['decode'](initial)
        P['shape'](j,('backend','core','components','component_rows','privileged_rows'),'Invalid initial receipt')
        j=dict(j,format=INSTALL,site_id=E['node'](self.site),state_id=E['node'](self.state),last_operation=None)
        all_rows=self.verify(j)
        need(all(legacy[k]==j['core'][k] for k in ('build','version','schema')) and
             E['code_files'](legacy)=={n:r['sha256'] for n,r in all_rows.items()},
             'Initial receipt differs from enrolled legacy code baseline')
        E['atomic'](self.state/BASELINE,j)
        return j

    def publish_core(self,receipt,journal):
        """Idempotent receipt publication after the transaction's decision."""
        j=self.load()
        need(journal['format']=='skybridge.cms.core-transaction/1' and
             journal['phase'] in ('committed','restored') and
             receipt==journal['target' if journal['phase']=='committed' else 'source'] and
             j['core'] in (journal['source'],receipt) and
             list(journal['components'].values())==j['component_rows'] and
             list(journal['privileged'].values())==j['privileged_rows'],
             'Core publication differs from enrolled composition')
        target=dict(j,core=receipt,last_operation=journal['id'])
        self.verify(target)
        if target!=j: E['atomic'](self.state/BASELINE,target)
        return target



    def publish_component(self,family,receipt,journal):
        """Publish only the selected component after a durable terminal decision."""
        j=self.load()
        need(family in P['COMPONENTS'] and
             journal['format']=='skybridge.cms.'+family+'-transaction/1' and
             journal['phase'] in ('committed','restored') and
             journal['site_id']==j['site_id'] and j['core']==journal['core'] and
             type(journal['id']) is str and E['ID'].fullmatch(journal['id']),
             'Component publication identity differs')
        ident=journal['component'];P['component_id'](family,ident)
        key=(family,ident);source,target=journal['source'],journal['target']
        if source is not None: P['receipt'](family,source)
        P['receipt'](family,target)
        forward=journal['phase']=='committed'
        need(receipt==(target if forward else source),'Component decision receipt differs')
        current,rows,privileged=self.validate(j)
        need(privileged==journal['privileged'],'Privileged inventory differs')
        before,after=journal['components'],journal['components_after']
        for inv in (before,after):
            need(type(inv) is dict and M['inventory'](
                [inv[n] for n in sorted(inv)],R['component_path'])==inv,
                'Invalid component journal inventory')
        for name in set(before)|set(after):
            if before.get(name)!=after.get(name):
                M['owned']({'family':family,'id':ident},name)
        def record(value,inventory):
            items={k:v for k,v in current.items() if k!=key}
            if value is not None: items[key]=value
            return dict(j,components=[{'family':k[0],'component':k[1],'receipt':items[k]}
                                      for k in sorted(items)],
                        component_rows=[inventory[n] for n in sorted(inventory)])
        old=record(source,before);new=record(target,after)
        self.validate(old);self.validate(new)
        desired=dict(new if forward else old,last_operation=journal['id'])
        need((current.get(key)==source and rows==before) or j==desired,
             'Installed component source differs from transaction')
        self.verify(desired)
        if desired!=j: E['atomic'](self.state/BASELINE,desired)
        return desired


def fetch_catalogue():
    """Fixed signed channel, no fallback to unsigned or legacy catalogue."""
    def fetch(name,limit):
        deadline=time.monotonic()+60;result=bytearray()
        with S['open_https'](C['CHANNEL']+name) as stream:
            while True:
                need(time.monotonic()<deadline,'Catalogue download deadline exceeded')
                raw=stream.read(min(65536,limit+1-len(result)))
                if not raw: break
                result.extend(raw);need(len(result)<=limit,'Catalogue size exceeded')
        return bytes(result)
    raw=fetch(CATALOGUE,P['CATALOG_LIMIT']);signature=fetch(CATALOGUE+'.sig',64)
    need(len(signature)==64,'Incomplete catalogue signature')
    return raw,signature


def verify_catalogue(installation,raw,signature,der,openssl):
    previous=installation.read('package-catalog-receipt.json',65536)
    return P['verify_catalog'](raw,signature,der,openssl,previous)


def cached_catalogue(installation,der,openssl):
    item=installation.read(CACHE,3*P['CATALOG_LIMIT'])
    if item is None: return None,None
    P['shape'](item,('format','raw','signature'),'Invalid catalogue cache')
    need(item['format']=='skybridge.cms.catalogue-cache/1' and type(item['raw']) is str and
         len(item['raw'])<=2*P['CATALOG_LIMIT'] and type(item['signature']) is str and len(item['signature'])==128,
         'Invalid catalogue cache bytes')
    raw,signature=bytes.fromhex(item['raw']),bytes.fromhex(item['signature'])
    verify_catalogue(installation,raw,signature,der,openssl)
    return raw,signature


def store_catalogue(installation,raw,signature,der,openssl):
    """Caller owns the shared transaction lock; verify every signature."""
    receipt,entries=verify_catalogue(installation,raw,signature,der,openssl)
    E['atomic'](installation.state/CACHE,{'format':'skybridge.cms.catalogue-cache/1',
              'raw':raw.hex(),'signature':signature.hex()})
    E['atomic'](installation.state/'package-catalog-receipt.json',receipt)
    return receipt,entries
