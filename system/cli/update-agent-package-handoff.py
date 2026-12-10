#!/usr/bin/env python3
"""Root-owned read-only handoff of admitted native core migration inputs.

The database role receives exactly the selected SQL and native manifest,
not the agent state or recovery snapshot. The enrolled host must hold the
shared transaction lock, fence writers and qualify the host before use.
"""
from contextlib import contextmanager
import os
from pathlib import Path
import re
import runpy
import shutil
import stat
import tempfile

N=runpy.run_path(str(Path(__file__).with_name('update-agent-package-native.py')))
K,S,M,P,C,need=[N[n] for n in ('K','S','M','P','C','need')]
IDENT=re.compile(r'core-review-[a-z0-9_]{8}\Z')


def separate(a,b):
    need(a!=b and a not in b.parents and b not in a.parents,'Overlapping protected paths')


def root_directory(path,mode):
    path=Path(path)
    need(path.is_absolute() and path.resolve(strict=True)==path,'Noncanonical host directory')
    C['trusted_root'](path,True)
    s=path.lstat()
    need((s.st_uid,s.st_gid)==(0,0) and stat.S_IMODE(s.st_mode)==mode,'Incorrect host directory protection')
    return path


def database_role(role):
    P['shape'](role,('uid','gid'),'Invalid database identity')
    need(all(P['number'](v,1,2**31-1) for v in role.values()),'Non-root database identity required')
    return role


# The workspace identity is sealed before any data is copied. Unknown
# directories (including interruption before this receipt) require operator
# review; a name prefix alone never authorizes recursive deletion.
WORKSPACE=re.compile(r'(migration|rehearsal)-[a-z0-9_]{8}\Z')
UNIT=re.compile(r'cms-rehearsal-[a-f0-9]{32}\.service\Z')
LEASE='workspace.json'
ACTIVE='active-unit.json'
CLEANUP=re.compile(r'cleanup-((?:migration|rehearsal)-[a-z0-9_]{8})\.json\Z')


class TerminationUncertain(RuntimeError):
    """Do not delete workspaces while a privileged host cannot prove stop."""


def identity(path):
    s=path.lstat()
    return [s.st_dev,s.st_ino]


def deployment_paths(root,state,site):
    root=root_directory(root,0o711);state=root_directory(state,0o700)
    site=Path(site)
    need(site.is_absolute() and site.resolve(strict=True)==site and site.is_dir(),'Invalid deployment identity')
    for a,b in ((root,state),(root,site),(state,site)):
        separate(a,b)
    return root,state,site


def workspace_record(root,state,site,folder,kind):
    root,state,site=deployment_paths(root,state,site)
    folder=Path(folder)
    match=WORKSPACE.fullmatch(folder.name)
    s=folder.lstat()
    need(folder.parent==root and match and match[1]==kind and
         folder.resolve(strict=True)==folder and stat.S_ISDIR(s.st_mode) and
         s.st_uid==0 and stat.S_IMODE(s.st_mode) in (0o700,0o710,0o711),
         'Invalid protected workspace directory')
    return {'format':'skybridge.cms.host-workspace/1','kind':kind,'name':folder.name,
            'workspace_id':identity(folder),'root_id':identity(root),
            'state_id':identity(state),'site_id':identity(site)}


def protected_json(path,limit=4096):
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        s=os.fstat(fd)
        need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and
             (s.st_uid,s.st_gid)==(0,0) and stat.S_IMODE(s.st_mode)==0o600 and
             0<s.st_size<=limit,'Unprotected host workspace receipt')
        with os.fdopen(os.dup(fd),'rb') as f:
            raw=f.read(limit+1)
        need(len(raw)==s.st_size and K['stamp'](os.fstat(fd))==K['stamp'](s) and
             K['stamp'](path.lstat())==K['stamp'](s),'Workspace receipt changed')
        return C['decode'](raw)
    finally:
        os.close(fd)


def mark_workspace(root,state,site,folder,kind):
    record=workspace_record(root,state,site,folder,kind)
    path=folder/LEASE
    S['write_private'](path,M['canonical'](record)+b'\n')
    os.chown(path,0,0);S['fsync_dir'](folder);S['fsync_dir'](root)
    return record


def inspect_workspace(root,state,site,folder):
    match=WORKSPACE.fullmatch(folder.name)
    need(match,'Unrecognized host workspace')
    expected=workspace_record(root,state,site,folder,match[1])
    need(protected_json(folder/LEASE)==expected,'Foreign host workspace identity')
    return expected


def mountpoints_below(folder):
    # Do not let recursive cleanup cross an unexpected host mount, including
    # a bind mount on the same filesystem. Namespace-private mounts are
    # already gone when the corresponding service has stopped.
    prefix=os.fsencode(folder)
    for line in Path('/proc/self/mountinfo').read_bytes().splitlines():
        encoded=line.split(b' ')[4]
        name=re.sub(rb'\\([0-7]{3})',lambda m:bytes([int(m[1],8)]),encoded)
        if name==prefix or name.startswith(prefix+b'/'):
            return True
    return False


def cleanup_path(root,name):
    need(WORKSPACE.fullmatch(name),'Invalid cleanup identity')
    return root/('cleanup-'+name+'.json')


def validate_cleanup(root,state,site,record,name):
    match=WORKSPACE.fullmatch(name)
    P['shape'](record,('format','kind','name','workspace_id','root_id','state_id','site_id'),
               'Invalid cleanup receipt')
    need(match and record['format']=='skybridge.cms.host-workspace/1' and
         record['name']==name and record['kind']==match[1] and
         record['root_id']==identity(root) and record['state_id']==identity(state) and
         record['site_id']==identity(site) and type(record['workspace_id']) is list and
         len(record['workspace_id'])==2 and all(type(v) is int and v>=0 for v in record['workspace_id']),
         'Foreign cleanup receipt')
    folder=root/name
    if folder.exists() or folder.is_symlink():
        need(workspace_record(root,state,site,folder,record['kind'])==record and
             not mountpoints_below(folder),'Cleanup directory identity differs')
    return folder


def remove_workspace(root,state,site,folder,record):
    root,state,site=deployment_paths(root,state,site)
    folder=Path(folder)
    need(folder.parent==root and shutil.rmtree.avoids_symlink_attacks,'Unsafe host workspace cleanup')
    journal=cleanup_path(root,folder.name)
    if journal.exists() or journal.is_symlink():
        need(protected_json(journal)==record,'Cleanup receipt differs')
    else:
        need(inspect_workspace(root,state,site,folder)==record and not mountpoints_below(folder),
             'Unsafe host workspace cleanup')
        # A durable external receipt survives rmtree deleting workspace.json.
        # Only write after the caller has confirmed service termination.
        S['write_private'](journal,M['canonical'](record)+b'\n')
        os.chown(journal,0,0);S['fsync_dir'](root)
    validate_cleanup(root,state,site,record,folder.name)
    if folder.exists():
        shutil.rmtree(folder);S['fsync_dir'](root)
    journal.unlink();S['fsync_dir'](root)


def selected_files(source,steps,limits=None):
    """Measure exact protected input inventory against the trusted plan."""
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    source=Path(source)
    need(source.is_absolute() and source.resolve(strict=True)==source and source.name=='update',
         'Invalid native SQL source')
    need(type(steps) is dict and steps and len(steps)<limits['members'],'Invalid selected migration chain')
    expected={}
    for version,digest in steps.items():
        need(type(version) is str and re.fullmatch(r'[1-9][0-9]{0,5}',version) and
             P['digest'](digest),'Invalid selected migration step')
        expected[f'core/{int(version):06d}.sql']=digest
    role={'uid':os.geteuid(),'gid':source.stat().st_gid}
    raw=K['metadata'](source,'manifest.json',role,limits['manifest_bytes'])
    need(C['decode'](raw)=={'format':1,'files':expected},'Native SQL manifest differs from admitted plan')
    rows={'manifest.json':{'path':'manifest.json','bytes':len(raw),'sha256':M['sha'](raw)}}
    for path,digest in expected.items():
        with K['opened'](source,path,role,True) as (_,st):
            need(st.st_size>0,'Empty selected migration')
            rows[path]={'path':path,'bytes':st.st_size,'sha256':digest}
    need(sum(r['bytes'] for r in rows.values())<=limits['expanded_bytes'],'Migration handoff budget exceeded')
    K['verify_tree'](source,role,rows,True)
    return rows,role


def verify_handoff(directory,rows,role):
    directory=Path(directory);update=directory/'update'
    for path,mode in ((directory,0o710),(update,0o750),(update/'core',0o750)):
        st=path.lstat()
        need(path.resolve(strict=True)==path and stat.S_ISDIR(st.st_mode) and
             (st.st_uid,st.st_gid)==(0,role['gid']) and stat.S_IMODE(st.st_mode)==mode,
             'Migration handoff directory changed')
    need({p.name for p in directory.iterdir()}=={'update',LEASE} and
         {p.name for p in update.iterdir()}=={'manifest.json','core'},'Unexpected handoff member')
    need({p.name for p in (update/'core').iterdir()}=={Path(n).name for n in rows if n.startswith('core/')},
         'Unexpected migration input')
    owner={'uid':0,'gid':role['gid']}
    for name,row in rows.items():
        need(stat.S_IMODE((update/name).lstat().st_mode)==0o440,'Migration handoff mode changed')
        K['transfer'](update,name,owner,row)
    return update


@contextmanager
def migration_handoff(root,state,site,work,steps,role,limits=None):
    """Yield the selected SQL under root:database-group, read-only.

    Caller holds the common agent lock and guarantees native CLI termination
    before leaving. Hard interruption cleanup remains a host obligation.
    """
    need(os.geteuid()==0,'Root-owned migration handoff required')
    role=database_role(role)
    root,state,site=deployment_paths(root,state,site)
    for ancestor in root.parents:
        need(ancestor.stat().st_mode&0o001,'Handoff ancestor is not traversable')
    work=Path(work)
    need(work.parent==state and IDENT.fullmatch(work.name) and work.resolve(strict=True)==work,
         'Migration inputs are not in protected review state')
    root_directory(work,0o700)
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    rows,owner=selected_files(work/'update',steps,limits)
    need(shutil.disk_usage(root).free>=sum(x['bytes'] for x in rows.values())+limits['reserve_bytes'],
         'Insufficient handoff space')
    directory=Path(tempfile.mkdtemp(prefix='migration-',dir=root));update=directory/'update'
    record=mark_workspace(root,state,site,directory,'migration')
    preserve=False
    try:
        update.mkdir(mode=0o700)
        for name,row in rows.items():
            K['transfer'](work/'update',name,owner,row,private=True,dest=update/name,dest_root=update)
        for name in rows:
            path=update/name;os.chown(path,0,role['gid']);path.chmod(0o440)
        for path,mode in ((update/'core',0o750),(update,0o750),(directory,0o710)):
            os.chown(path,0,role['gid']);path.chmod(mode);S['fsync_dir'](path)
        S['fsync_dir'](root)
        verify_handoff(directory,rows,role)
        yield update
        verify_handoff(directory,rows,role)
    except TerminationUncertain:
        preserve=True
        raise
    finally:
        if not preserve:
            remove_workspace(root,state,site,directory,record)


def apply_core_migration(backend,root,state,site,work,steps,role,source,target,plan_id,limits=None):
    """Revalidate the plan and use the existing unprivileged native CLI."""
    need(P['digest'](plan_id) and type(source) is int and type(target) is int and source<target,
         'Invalid admitted native plan')
    with migration_handoff(root,state,site,work,steps,role,limits) as update:
        plan=backend.cli(site,'plan',update_root=update)
        N['check_native_plan'](plan,source,target,steps)
        need(plan['id']==plan_id,'Live native plan differs from isolated plan')
        return backend.cli(site,'apply',plan_id,'--offline',update_root=update)


MODULE_COMMANDS=('module-review','module-pending','module-apply')


def module_command(args,has_update):
    """Fixed native CLI, exact archive input and no arbitrary PHP command."""
    need(has_update,'Missing protected module archive')
    archive='/update/native-module.zip'
    cli='/site/system/cli/module-package.php'
    if args==('module-review',): return ['/site/system/cli/module-package-review.php',archive]
    if args==('module-pending',): return [cli,'pending']
    need(len(args)==3 and args[0]=='module-apply' and type(args[1]) is str and
         re.fullmatch(r'[a-z][a-z0-9-]*',args[1]) and P['digest'](args[2]),
         'Invalid module attach command')
    return [cli,'apply',archive,args[2],'--offline']


def module_environment(args):
    # The independent archive pin is derived by the protected caller, not
    # accepted from PHP or the release. env -i receives only this fixed map.
    if args[0]!='module-apply': return []
    module_command(args,True)
    return ['SKYBRIDGE_MODULE_PINS='+M['canonical']({args[1]:args[2]}).decode('ascii')]


def sandbox_mounts(code,data,update,readonly,whole):
    """All module renames stay inside one disposable filesystem mount."""
    extra=' '+update+':/update:norbind' if update else ''
    if whole:
        return ['BindPaths='+code+':/site:norbind','BindReadOnlyPaths='+extra.strip(),
                'ReadWritePaths=+/site +/tmp','NoExecPaths=+/site +/tmp']
    mounts=['BindReadOnlyPaths='+code+':/site:norbind'+extra]
    if readonly: return mounts+['ReadWritePaths=+/tmp','NoExecPaths=+/tmp']
    return mounts+['BindPaths='+data+':/site/data:norbind',
                   'ReadWritePaths=+/site/data +/tmp','NoExecPaths=+/site/data +/tmp']


def editor_command(args,has_update):
    need(has_update and len(args)==4 and args[0]=='editor-config' and
         args[1] in ('jodit','suneditor') and
         (args[2]=='-' or type(args[2]) is str and re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+',args[2])) and
         type(args[3]) is str and re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+',args[3]),
         'Invalid editor configuration command')
    return ['/site/system/cli/vendor-editor-rehearsal.php',*args[1:]]
