#!/usr/bin/env python3
"""Versioned privileged candidate admission separate from release signing.

The stable v1 supervisor and installed agent are intentionally unchanged.
A v2 slot requires separate authorization and host qualification before
enrollment. Never import agent code from DocumentRoot as root.
"""
import hashlib
import os
from pathlib import Path
import runpy
import stat

HERE=Path(__file__).resolve().parent
M=runpy.run_path(str(HERE/'update-agent-package-manifest.py'))
T=runpy.run_path(str(HERE/'update-agent-trust.py'))
C,P,need=M['C'],M['P'],M['need']
FORMAT='skybridge.cms.agent-upgrade/2'
FILES=tuple(sorted(M['PRIVILEGED']-{'update-agent-supervisor.py'}))


def verify_upgrade(raw,signature,trust,openssl,channel,bundle_files):
    """Exact transitive slot inventory, authorized by the current agent key."""
    trust=T['trust_record'](trust)
    T['verify'](raw,signature,trust['agent'],openssl)
    value=C['decode'](raw)
    P['shape'](value,('format','protocol','generation','build','bundle','files'),
               'Invalid unified privileged manifest')
    need(value['format']==FORMAT and type(value['protocol']) is int and value['protocol']==2 and
         type(value['generation']) is int and value['generation']==trust['generation'] and
         type(value['build']) is int and C['integer'](value['build']) and value['build']==channel['build'] and
         P['digest'](value['bundle']) and value['bundle']==channel['sha256'],
         'Privileged manifest not bound to current trust and bundle')
    expected={name:bundle_files.get('system/cli/'+name) for name in FILES}
    need(all(P['digest'](h) for h in expected.values()) and value['files']==expected,
         'Incomplete or different unified privileged slot')
    return value


def verify_slot(slot,manifest):
    """Verify a prepared root-owned slot without importing its code."""
    need(os.geteuid()==0,'Privileged slot verification requires the host owner')
    slot=Path(slot);C['trusted_root'](slot,True)
    need(set(manifest['files'])==set(FILES) and {p.name for p in slot.iterdir()}==set(FILES),
         'Unexpected unified privileged slot members')
    for name,digest in manifest['files'].items():
        path=slot/name;s=C['trusted_root'](path)
        need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and not s.st_mode&0o7022,
             'Unprotected unified privileged slot member')
        fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
        try:
            before=os.fstat(fd)
            need((s.st_dev,s.st_ino,s.st_size,s.st_ctime_ns)==
                 (before.st_dev,before.st_ino,before.st_size,before.st_ctime_ns),'Slot member replaced')
            h=hashlib.sha256()
            while True:
                block=os.read(fd,65536)
                if not block: break
                h.update(block)
            after=os.fstat(fd)
            need((after.st_dev,after.st_ino,after.st_size,after.st_ctime_ns)==
                 (before.st_dev,before.st_ino,before.st_size,before.st_ctime_ns) and h.hexdigest()==digest,
                 'Slot member bytes differ')
        finally:
            os.close(fd)
    return True


def authorize_slot(raw,signature,trust,openssl,channel,bundle_files,slot):
    manifest=verify_upgrade(raw,signature,trust,openssl,channel,bundle_files)
    verify_slot(slot,manifest)
    return {'format':FORMAT,'protocol':2,'generation':manifest['generation'],
            'build':manifest['build'],'bundle':manifest['bundle'],'files':manifest['files'],
            'slot_verified':True,'host_qualification_required':True,'apply_authorized':False}
