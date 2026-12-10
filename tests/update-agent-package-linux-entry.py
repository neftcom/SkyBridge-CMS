#!/usr/bin/env python3
"""Root-owned entry for the disposable native systemd/FPM qualification.

This test-only operator program supplies local signed release bytes instead
of the GitHub transport. It is not shipped in the agent slot or exposed to
PHP. The exact production host adapter, gateway, guards and service worker
run from the independently signed slot.
"""
from pathlib import Path
import os
import runpy
import sys
import traceback


def main():
    if os.geteuid()!=0 or len(sys.argv) not in (4,6) or sys.argv[2]!='--config':
        raise ValueError('Invalid native fixture invocation')
    top=Path(__file__).resolve().parent
    if not top.name.startswith('cms-native-agent-') or top.parent!=Path('/run'):
        raise ValueError('Disposable CI host required')
    source=top/'operator/system/cli'
    D=runpy.run_path(str(source/'update-agent-package-deployment.py'))
    path=D['C']['absolute'](sys.argv[3])
    c,legacy,limits=D['config'](path)
    D['signed_slot'](c,legacy)
    slot=Path(c['slot'])
    J=runpy.run_path(str(slot/'update-agent-package-daemon.py'))
    if sys.argv[1]=='guard':
        if len(sys.argv)!=6 or sys.argv[4]!='--unit': raise ValueError('Invalid guard arguments')
        p=legacy['profile']
        return 0 if J['strict_guard'](p,sys.argv[5],[p['service']['unit'],*legacy['writer_units']]) else 1
    if sys.argv[1]!='serve' or len(sys.argv)!=4: raise ValueError('Invalid fixture action')
    # The generation pointer is changed only by the root fixture controller;
    # every catalogue and archive is still verified by the normal agent.
    releases=top/'releases'
    names=('patch','rejected','migration')
    qualification=top/'component-qualification'
    if qualification.exists() or qualification.is_symlink():
        if D['root_bytes'](qualification,64)!=b'component-qualification\n':
            raise ValueError('Invalid component qualification marker')
        names=('vendor-install','vendor-update','template-update','block-update',
               'module-install','module-rejected','module-update','module-patch',
               'editor-install','editor-rejected','editor-update')
        # This disposable root-only entry is not in the signed production
        # slot. Only fixture admission changes; the actual LinuxHost
        # runners, service gateway, journal and publisher are reused.
        base=J['LinuxHost']
        if any(method(base) is not False for method in (base.admit_module,base.admit_vendor,base.admit_vendor_configuration)) or \
                base.admit_composition(base,'block') is not False:
            raise ValueError('Production component admission must remain closed')
        class QualificationHost(base):
            def admit_module(self): return True
            def admit_vendor(self): return True
            def admit_vendor_configuration(self): return True
            def admit_composition(self,family): return family in ('block','template')
        J['serve_host'].__globals__['LinuxHost']=QualificationHost
    def read_catalogue():
        name=D['root_bytes'](releases/'selected',32).decode('ascii')
        if name not in names: raise ValueError('Unknown fixture catalogue')
        folder=releases/name
        return D['root_bytes'](folder/'catalog.json',D['P']['CATALOG_LIMIT']),D['root_bytes'](folder/'catalog.sig',64)
    def stream(url):
        for folder in (releases/n for n in names):
            if (folder/'offer.json').is_file():
                offer=D['P']['parse_offer'](D['root_bytes'](folder/'offer.json',8192))
                if url==D['P']['artifact_url'](offer):
                    D['C']['trusted_root'](folder/'package.zip')
                    return (folder/'package.zip').open('rb')
        raise ValueError('Unexpected fixture package URL')
    J['D']['fetch_catalogue']=read_catalogue
    # CI has only synthetic data. Report exact exception context for diagnosis;
    # production logs and socket responses never disclose native stderr.
    J['G']['Gateway'].work_once.__globals__['log_failure']=lambda error:traceback.print_exception(error)
    return J['serve_host'](path,c,legacy,limits,open_stream=stream)


if __name__=='__main__': sys.exit(main())
