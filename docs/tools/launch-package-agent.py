#!/usr/bin/env python3
"""Operator bootstrap for the separately signed protocol 2 candidate.

Install this reviewed checkout outside DocumentRoot under root ownership.
It is an operator trust anchor, not a script taken from a downloaded slot.
No service files are written; unit-plan describes the explicit transition.
"""
import argparse
import os
from pathlib import Path
import runpy
import stat
import sys


def protected(path,directory=False):
    path=Path(path)
    if not path.is_absolute() or path.resolve(strict=True)!=path:
        raise ValueError('Noncanonical operator path')
    st=path.lstat()
    if (st.st_uid!=0 or st.st_mode&0o7022 or
            not (stat.S_ISDIR(st.st_mode) if directory else stat.S_ISREG(st.st_mode) and st.st_nlink==1)):
        raise ValueError('Unprotected operator checkout')
    for parent in path.parents:
        st=parent.lstat()
        if not stat.S_ISDIR(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022:
            raise ValueError('Unprotected operator ancestor')
    return path


def bootstrap():
    if os.geteuid()!=0: raise ValueError('Operator authority required')
    here=protected(Path(__file__).absolute())
    cli=protected(here.parents[2]/'system/cli',True)
    # Check every imported operator-side updater source before runpy. The
    # candidate slot is separately verified by signed_slot, never imported
    # by the bootstrap's verifier.
    for path in cli.glob('update-agent*.py'): protected(path)
    protected(cli/'update-agent-db.php')
    return here,runpy.run_path(str(cli/'update-agent-package-deployment.py'))


def main():
    os.umask(0o077)
    parser=argparse.ArgumentParser(description=__doc__)
    subs=parser.add_subparsers(dest='operation',required=True)
    for op in ('serve','guard','unit-plan','enroll','component-admission-plan','status','recover'):
        sub=subs.add_parser(op);sub.add_argument('--config',required=True)
        if op=='guard': sub.add_argument('--unit',required=True)
        if op=='component-admission-plan': sub.add_argument('--capability',action='append',required=True)
        if op=='enroll':
            sub.add_argument('--baseline',required=True);sub.add_argument('--sha256',required=True)
    args=parser.parse_args()
    here,D=bootstrap();C,E,H,need=[D[n] for n in ('C','E','H','need')]
    path=C['absolute'](args.config);c,legacy,limits=D['config'](path)
    need(here==Path(c['bootstrap']),'Operator bootstrap differs from approved path')
    p=legacy['profile'];site,state=Path(p['site']),Path(p['state'])
    checkout=here.parents[2]
    for folder in (site,state,Path(c['slot'])): H['separate'](checkout,folder)
    D['signed_slot'](c,legacy)
    if args.operation=='unit-plan':
        import json
        print(json.dumps(D['unit_plan'](path,c,legacy),ensure_ascii=False,indent=2));return 0
    if args.operation=='enroll':
        D['I']['verify_runtime'](c['runtime'],c['runtime_rows'],limits)
        C['inspect_site'](p)
        source=C['absolute'](args.baseline)
        H['separate'](source,site);H['separate'](source,state)
        initial=D['root_bytes'](source,D['RECORD_LIMIT'])
        T=runpy.run_path(str(checkout/'system/cli/update-agent-package-transaction.py'))
        store=D['Installation'](p,limits)
        with T['Transaction'](p,None).lock():
            need(E['node'](state/T['PENDING']) is None,'Unified recovery required')
            baseline=store.read('baseline.json')
            store.enroll(initial,args.sha256,baseline)
        print('PROTOCOL2_BASELINE_ENROLLED_NOT_ACTIVATED');return 0
    if args.operation=='component-admission-plan':
        # Read-only operator plan, never activates capabilities or signs a
        # qualification receipt. The owner reviews the native evidence and
        # explicitly installs the protected configuration while stopped.
        import json
        D['I']['verify_runtime'](c['runtime'],c['runtime_rows'],limits)
        C['inspect_site'](p)
        T=runpy.run_path(str(checkout/'system/cli/update-agent-package-transaction.py'))
        store=D['Installation'](p,limits)
        with T['Transaction'](p,None).lock():
            D['legacy_idle'](state,site)
            need(all(E['node'](state/T[k]) is None for k in ('PENDING','PREPARATION_PENDING','COMMAND_PENDING')),
                 'Complete protected recovery before changing admission')
            enrolled=store.load()
            need(enrolled['backend']=='sqlite','Only the SQLite host candidate is supported')
            store.verify(enrolled)
            decision=D['component_admission_record'](c,legacy,args.capability)
        print(json.dumps(decision,ensure_ascii=False,indent=2));return 0
    if args.operation in ('status','recover'):
        q={'operation':'package-recover'} if args.operation=='recover' else {
            'operation':'package-overview','catalogue_page':1,'history_page':1}
        D['A']['operator_request'](legacy,q);return 0
    # Only after the independent signed-slot verification can we execute
    # any slot code. No shell, environment inheritance, or arbitrary CLI.
    program=Path(c['slot'])/'update-agent-package-daemon.py'
    python=protected(Path(sys.executable).resolve())
    argv=[str(python),'-I',str(program),args.operation,'--config',str(path)]
    if args.operation=='guard': argv.extend(('--unit',args.unit))
    os.execve(str(python),argv,D['A']['ENV'])


if __name__=='__main__':
    try: sys.exit(main())
    except Exception as error: sys.exit('Protocol 2 operator bootstrap: '+type(error).__name__)
