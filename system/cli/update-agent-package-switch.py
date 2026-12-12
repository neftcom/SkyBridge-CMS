#!/usr/bin/env python3
"""Exact core-only switch projection for the unified update candidate.

Reuse the enrolled executor's atomic rename/exchange primitive. This
library prepares and verifies roots; it does not stop or start services,
switch the live site or execute package code.
"""
import os
from pathlib import Path
import runpy
import stat

R=runpy.run_path(str(Path(__file__).with_name('update-agent-package-rehearsal.py')))
E=runpy.run_path(str(Path(__file__).with_name('update-agent-executor.py')))
K,S,M,P,C,need=[R[n] for n in ('K','S','M','P','C','need')]


def privileged_path(name):
    parts=M['member_path'](name)
    need(len(parts)==3 and parts[:2]==['system','cli'] and
         parts[2] in K['PRIVILEGED'],'Unexpected privileged source member')
    return name


def projection(offer,review,installed,component_rows,privileged_rows):
    """Build the exact before/after file receipts for affected root trees."""
    matches=[t for t in review['transitions'] if t['source']==installed]
    need(len(matches)==1,'Exact signed source required')
    source=matches[0]['before'];target=review['target']
    independent=M['inventory'](component_rows,R['component_path'])
    privileged=M['inventory'](privileged_rows,privileged_path)
    need(not (set(source)|set(target))&(set(independent)|set(privileged)) and
         not set(independent)&set(privileged),'Conflicting switch ownership')
    roots=sorted({n.split('/')[0] for n in source.keys()|target.keys()})
    need(set(roots)<=K['ROOT_FILES']|{'system','vid','templates'},'Unexpected switch root')
    retained={n:v for n,v in {**independent,**privileged}.items() if n.split('/')[0] in roots}
    before={**source,**retained};after={**target,**retained}
    for inv in (before,after):
        M['collision_check'](inv)
    return roots,before,after,independent,privileged


def verify_roots(site,role,roots,expected):
    """Exact files, including excluded core siblings, and no unknown empty dirs."""
    actual=set();dirs=set()
    with K['directory'](site,[],role) as fd:
        present=set(K['list_names'](fd))
        for root in roots:
            if root not in present:
                continue
            if K['entry_type'](fd,root)=='directory':
                dirs.add(root)
                actual.update(K['walk'](site,[root],role,False,lambda _:False,dirs))
            else:
                actual.add(root)
    expected_dirs={p.as_posix() for name in expected for p in Path(name).parents if str(p)!='.'}
    need(actual==set(expected) and dirs==expected_dirs,'Exact switch root inventory differs')
    for name,row in expected.items():
        K['transfer'](site,name,role,row)


def prepare_switch(site,stage,role,work,offer,review,installed,component_rows,privileged_rows):
    """Materialize same-filesystem switch roots, retaining protected siblings.

    The caller creates and owns the stage (0700), adjacent to the site, in
    the existing trusted parent. No source path is removed here.
    """
    site=K['protected_site'](site,role);stage=Path(stage);work=Path(work)
    roots,before,after,independent,privileged=projection(
        offer,review,installed,component_rows,privileged_rows)
    return materialize(site,stage,role,work,review['target'],roots,before,after,independent)


def materialize(site,stage,role,work,target_rows,roots,before,after,independent,*,preserve_retained_modes=False):
    """Shared verified switch construction. Inputs come from trusted projection."""
    st=stage.lstat()
    need(stage.parent==site.parent and stage!=site and stage.resolve(strict=True)==stage and
         stat.S_ISDIR(st.st_mode) and st.st_uid==os.geteuid() and stat.S_IMODE(st.st_mode)==0o700 and
         st.st_dev==site.stat().st_dev and not list(stage.iterdir()),'Invalid empty switch stage')
    verify_roots(site,role,roots,before)
    R['verify_components'](site,role,independent)
    initial=E['code_stamp'](site,roots,role)
    private={'uid':os.geteuid(),'gid':work.stat().st_gid}
    K['verify_tree'](work/'target',private,target_rows,True)
    for name,row in after.items():
        target=name in target_rows
        K['transfer'](work/'target' if target else site,name,private if target else role,row,
                      private=target,dest=stage/name,dest_root=stage,sync=False)
    # The stage root itself remains private to the transaction owner.
    # Every exchange root receives the installed code role; never make
    # either live data or the isolated native runner own installed code.
    for root in stage.iterdir():
        paths=[root,*root.rglob('*')] if root.is_dir() else [root]
        for path in paths:
            os.chown(path,role['uid'],role['gid'],follow_symlinks=False)
            name=path.relative_to(stage).as_posix()
            mode=0o755 if path.is_dir() else 0o644
            if preserve_retained_modes and name in initial and (path.is_dir() or name not in target_rows):
                mode=stat.S_IMODE(initial[name][2])
            path.chmod(mode)
        # Final durability barrier after ownership and mode changes. The
        # transaction cannot publish this switch until materialize returns.
        E['secure_tree'](root,role);E['sync_tree'](root)
    for name,row in after.items():
        path=stage/name
        need(path.resolve(strict=True)==path and path.stat().st_size==row['bytes'] and
             E['digest'](path)==row['sha256'],'Switch stage digest differs')
    E['fsync_dir'](stage);E['fsync_dir'](stage.parent)
    verify_roots(site,role,roots,before)
    R['verify_components'](site,role,independent)
    need(E['code_stamp'](site,roots,role)==initial,'Live code changed during switch preparation')
    return [[root,E['node'](site/root),E['node'](stage/root)] for root in roots],before,after


def component_projection(site,role,old,new,baseline,candidate,core_rows,independent,privileged,allowed_roots,*,retain_privileged=False):
    """Project affected whole roots while retaining every independent sibling."""
    roots=sorted({n.split('/')[0] for n in set(old)|set(new)})
    need(roots and set(roots)<=set(allowed_roots),'Unexpected component switch root')
    def affected(inv):
        return {n:r for n,r in inv.items() if n.split('/')[0] in roots}
    after_components={n:r for n,r in candidate.items() if n not in core_rows}
    need(not (set(baseline)|set(candidate))&set(privileged),'Component inventory overlaps privileged source')
    if retain_privileged:
        # A thematic block lives under the system root. Exchange the
        # exact complete root, including the separately enrolled source
        # copies of the privileged agent, not its active protected slot.
        need(set(roots)=={'system'},'Privileged retention requires system root')
        before,after=affected({**baseline,**privileged}),affected({**candidate,**privileged})
    else:
        need(not any(n.split('/')[0] in roots for n in privileged),'Component switch includes privileged source')
        before,after=affected(baseline),affected(candidate)
    verify_roots(site,role,roots,before)
    return roots,before,after,independent,privileged,after_components
