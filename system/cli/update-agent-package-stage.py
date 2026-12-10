#!/usr/bin/env python3
"""UPDATE-WEB-02: isolated signed package download and staging candidate.

Trusted host-side library only. Never imported by the web controller or
active privileged agent, no apply command, migration or live site write.
"""
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path
import runpy
import shutil
import ssl
import stat
import tempfile
import time
import urllib.request
import zipfile

HERE = Path(__file__).resolve().parent
M = runpy.run_path(str(HERE/'update-agent-package-manifest.py'))
P = M['P']; C = P['C']; need = C['require']
DEFAULT_BUDGET = {'archive_bytes':2**30,'expanded_bytes':4*2**30,'members':30000,
                  'manifest_bytes':16*2**20,'reserve_bytes':128*2**20,'download_seconds':600}
CHUNK = 65536


def budget(value):
    P['shape'](value,DEFAULT_BUDGET,'Invalid staging budget fields')
    need(all(P['number'](v,1,2**63-1) for v in value.values()),'Invalid staging budget')
    return dict(value)


def private_root(root,site):
    root,site=Path(root),Path(site)
    need(root.is_absolute() and site.is_absolute() and root.resolve(strict=True)==root and
         site.resolve(strict=True)==site and root.is_dir() and site.is_dir() and
         root!=site and site not in root.parents and root not in site.parents,
         'Staging must be outside the live site')
    s=root.stat()
    need(s.st_uid==os.geteuid() and stat.S_IMODE(s.st_mode)==0o700,'Private staging root required')
    # The caller supplies the protected operational state location. A web-
    # writable ancestor would invalidate the private staging boundary.
    for parent in root.parents:
        s=parent.stat()
        need(s.st_uid in (0,os.geteuid()) and
             (not s.st_mode&0o022 or (s.st_uid==0 and s.st_mode&stat.S_ISVTX)),
             'Unprotected staging ancestor')
    return root


def fsync_dir(path):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try: os.fsync(fd)
    finally: os.close(fd)


def write_private(path,raw):
    with path.open('xb') as f:
        os.fchmod(f.fileno(),0o600)
        f.write(raw); f.flush(); os.fsync(f.fileno())


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None


@contextmanager
def open_https(url):
    # Same network restrictions as the existing release fetch: system TLS,
    # no environment proxy, credentials, redirects or user-provided origin.
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),
        urllib.request.HTTPSHandler(context=ssl.create_default_context()))
    request=urllib.request.Request(url,headers={'Accept-Encoding':'identity',
        'User-Agent':'SkyBridge-CMS-Updater'})
    with opener.open(request,timeout=45) as response:
        need(response.status==200 and response.geturl()==url and
             response.headers.get('Content-Encoding','identity')=='identity',
             'Invalid package transport')
        yield response


def download(offer,path,limits,open_stream=None):
    a=offer['artifact']
    need(a['bytes']<=limits['archive_bytes'],'Package exceeds archive budget')
    url=P['artifact_url'](offer)
    deadline=time.monotonic()+limits['download_seconds']
    count=0; h=hashlib.sha256()
    with (open_stream or open_https)(url) as inp,path.open('xb') as out:
        os.fchmod(out.fileno(),0o600)
        while True:
            need(time.monotonic()<deadline,'Package download deadline exceeded')
            data=inp.read(CHUNK)
            need(type(data) is bytes,'Invalid package stream')
            if not data: break
            count+=len(data)
            need(count<=a['bytes'],'Download exceeds signed archive length')
            h.update(data); out.write(data)
        need(time.monotonic()<deadline and count==a['bytes'] and
             h.hexdigest()==a['sha256'],'Incomplete or changed signed archive')
        out.flush(); os.fsync(out.fileno())
    return count


def zip_inventory(z,limits):
    rows=z.infolist()
    need(0<len(rows)<=limits['members'],'Package member budget exceeded')
    files={};total=0
    for i in rows:
        path=i.filename
        need(path==i.orig_filename and not i.is_dir() and not i.flag_bits&1 and
             stat.S_IFMT(i.external_attr>>16) in (0,stat.S_IFREG) and
             i.compress_type in (zipfile.ZIP_STORED,zipfile.ZIP_DEFLATED) and
             path not in files and i.file_size>=0,'Unsafe archive member')
        M['member_path'](path)
        total+=i.file_size
        need(total<=limits['expanded_bytes'],'Expanded package budget exceeded')
        files[path]=i
    M['collision_check'](files)
    return files,total


def read_member(z,info,limit):
    need(info.file_size<=limit,'Oversized package metadata')
    with z.open(info) as inp:
        data=inp.read(limit+1)
        need(len(data)==info.file_size and not inp.read(1),'Metadata length differs')
    return data


def private_parents(root,parent):
    # pathlib's parents=True only applies mode to the final directory.
    # Explicitly create every intermediate member directory as private.
    current=root
    for part in parent.relative_to(root).parts:
        current=current/part
        try: current.mkdir(mode=0o700)
        except FileExistsError: pass
        s=current.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid==os.geteuid() and
             stat.S_IMODE(s.st_mode)==0o700,'Invalid private member directory')


def staged_file(z,info,path,expected,root):
    need(info.file_size==expected['bytes'],'Archive member length differs')
    private_parents(root,path.parent)
    count=0;h=hashlib.sha256()
    with z.open(info) as inp,path.open('xb') as out:
        os.fchmod(out.fileno(),0o600)
        while True:
            data=inp.read(CHUNK)
            if not data: break
            count+=len(data);need(count<=expected['bytes'],'Member exceeds declared length')
            h.update(data);out.write(data)
        need(count==expected['bytes'] and h.hexdigest()==expected['sha256'],
             'Package member digest differs')
        out.flush();os.fsync(out.fileno())


def stage_verified(archive,offer,stage,limits):
    # The exact outer bytes have been verified against the signed offer.
    # Recheck the same local file before opening it; this function is not a
    # replacement for the signature-verified prepare() entrypoint.
    a=offer['artifact']
    s=archive.lstat()
    need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.geteuid() and
         stat.S_IMODE(s.st_mode)==0o600 and s.st_size==a['bytes'],'Invalid staged archive')
    with archive.open('rb') as f:
        need(hashlib.file_digest(f,'sha256').hexdigest()==a['sha256'],'Staged archive changed')
        f.seek(0)
        with zipfile.ZipFile(f) as z:
            files,total=zip_inventory(z,limits)
            need('manifest.json' in files,'Missing package manifest')
            manifest=read_member(z,files['manifest.json'],limits['manifest_bytes'])
            review=M['parse_manifest'](manifest,offer)
            expected=review['members']
            need(set(files)=={'manifest.json',*expected},'Archive inventory differs')
            need(all(files[p].file_size==r['bytes'] for p,r in expected.items()),
                 'Archive member length differs')
            need(shutil.disk_usage(stage).free>=total+limits['reserve_bytes'],
                 'Insufficient disk space for isolated expansion')
            # Validate bounded metadata and plan before copying payload.
            if review['database_plan'] is not None:
                db=read_member(z,files['database/plan.json'],limits['manifest_bytes'])
                need(len(db)==review['database_plan']['bytes'],'Database plan length differs')
                M['parse_database_plan'](db,offer,review)
            M['validate_payload_metadata'](offer,review,lambda p,limit:read_member(z,files[p],limit))
            tree=stage/'tree';tree.mkdir(mode=0o700)
            for path,row in sorted(expected.items()):
                staged_file(z,files[path],tree/path,row,tree)
            # Retain exact manifest bytes and the complete original archive.
            write_private(stage/'manifest.json',manifest)
            for directory,_,_ in os.walk(tree,topdown=False):
                fsync_dir(Path(directory))
    return {'target':offer['target'],'family':offer['family'],'id':offer['id'],
            'database_effect':offer['database']['effect'],'database_backend':offer['database']['backend'],
            'archive_sha256':a['sha256'],'manifest_sha256':a['manifest_sha256'],
            'archive_bytes':a['bytes'],'expanded_bytes':total,'payload_members':len(expected),
            'transitions':[{'source':t['source'],'changes':{k:len(v) for k,v in t['changes'].items()}}
                           for t in review['transitions']],
            'native_review_required':True,'apply_authorized':False}


def prepare(raw,signature,der,openssl,root,site,limits=None,*,open_stream=None):
    """Signed selection -> private staged receipt, never live apply.

    The caller must additionally persist/recheck catalogue generation and
    installed baseline before future apply. open_stream is an internal test
    injection, never a request parameter. On any failure there is no staged
    receipt. A hard interruption may leave an uncommitted private directory;
    only a completed receipt can be reviewed and all bytes must be rechecked.
    """
    limits=budget(DEFAULT_BUDGET if limits is None else limits)
    # Signature is checked before any download, not just before extraction.
    offer=P['verify_offer'](raw,signature,der,openssl)
    root=private_root(root,site)
    need(offer['artifact']['bytes']<=limits['archive_bytes'] and
         shutil.disk_usage(root).free>=offer['artifact']['bytes']+limits['reserve_bytes'],
         'Insufficient archive budget or disk space')
    stage=Path(tempfile.mkdtemp(prefix='package-',dir=root))
    try:
        archive=stage/'package.zip'
        download(offer,archive,limits,open_stream)
        result=stage_verified(archive,offer,stage,limits)
        write_private(stage/'offer.json',raw);write_private(stage/'offer.sig',signature)
        result={'format':'skybridge.cms.package-stage/1','state':'STAGED_NOT_INSTALLED',
                'operation':stage.name,'offer_sha256':M['sha'](raw),**result}
        # Last durable marker. No code is loaded from the package.
        write_private(stage/'stage.json',M['canonical'](result)+b'\n')
        fsync_dir(stage);fsync_dir(root)
        return stage,result
    except BaseException:
        shutil.rmtree(stage);fsync_dir(root)
        raise
