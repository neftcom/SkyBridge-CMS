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
    need({p.name for p in directory.iterdir()}=={'update'} and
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
    state=root_directory(state,0o700);root=root_directory(root,0o711)
    site=Path(site);need(site.is_absolute() and site.resolve(strict=True)==site,'Invalid deployment root')
    for a,b in ((root,state),(root,site),(state,site)):
        separate(a,b)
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
    identity=K['stamp'](directory.lstat())[:2]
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
    finally:
        need(K['stamp'](directory.lstat())[:2]==identity and directory.parent==root and
             directory.resolve(strict=True)==directory and shutil.rmtree.avoids_symlink_attacks,
             'Migration handoff identity changed')
        shutil.rmtree(directory);S['fsync_dir'](root)


def apply_core_migration(backend,root,state,site,work,steps,role,source,target,plan_id,limits=None):
    """Revalidate the plan and use the existing unprivileged native CLI."""
    need(P['digest'](plan_id) and type(source) is int and type(target) is int and source<target,
         'Invalid admitted native plan')
    with migration_handoff(root,state,site,work,steps,role,limits) as update:
        plan=backend.cli(site,'plan',update_root=update)
        N['check_native_plan'](plan,source,target,steps)
        need(plan['id']==plan_id,'Live native plan differs from isolated plan')
        return backend.cli(site,'apply',plan_id,'--offline',update_root=update)
