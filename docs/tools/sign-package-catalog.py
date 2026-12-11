#!/usr/bin/env python3
"""Offline protocol-2 catalog signing after immutable artifact commit.

Only an explicit operator key outside the checkout may sign. Each new
draft is bound to the exact Git blob in an already-created commit and
rechecked with the recipient's archive verifier. No push or live update.
"""
import argparse
import hashlib
import os
from pathlib import Path
import re
import runpy
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[2]
B=runpy.run_path(str(Path(__file__).with_name('build-update-package.py')))
S,M,P,C,need=[B[k] for k in ('S','M','P','C','need')]


def sign(message,key,der,openssl,work):
    p=work/'message'
    p.write_bytes(message);p.chmod(0o600)
    sig=subprocess.check_output([openssl,'pkeyutl','-sign','-inkey',str(key),
                                 '-rawin','-in',str(p)],timeout=120)
    C['verify_ed25519'](message,sig,der,openssl)
    return sig


def git_environment():
    # Ignore ambient repository/object overrides and replacement refs.
    return {k:v for k,v in os.environ.items() if not k.startswith('GIT_')}


def git(repo,*args):
    return subprocess.check_output(['git','--no-replace-objects','-C',str(repo),*args],
                                   env=git_environment(),timeout=120)


def artifact(repo,offer,work,limits):
    a=offer['artifact'];revision=a['revision']
    need(re.fullmatch(r'[a-f0-9]{40}',revision) and revision!=B['DRAFT_REVISION'] and
         git(repo,'rev-parse','--verify',revision+'^{commit}').decode().strip()==revision,
         'Exact artifact commit required')
    path='downloads/'+a['file'];object_name=revision+':'+path
    tree=git(repo,'ls-tree','-z',revision,'--',path)
    need(tree.startswith(b'100644 blob ') and tree.endswith(b'\t'+path.encode()+b'\0') and tree.count(b'\0')==1,
         'Immutable regular artifact blob required')
    need(int(git(repo,'cat-file','-s',object_name))==a['bytes']<=limits['archive_bytes'],
         'Immutable artifact size differs')
    archive=work/'package.zip';h=hashlib.sha256();count=0
    with archive.open('xb') as f,subprocess.Popen(['git','--no-replace-objects','-C',str(repo),'cat-file','blob',object_name],
                                                env=git_environment(),stdout=subprocess.PIPE) as proc:
        os.fchmod(f.fileno(),0o600)
        try:
            for chunk in iter(lambda:proc.stdout.read(S['CHUNK']),b''):
                count+=len(chunk);need(count<=a['bytes'],'Artifact blob grew');h.update(chunk);f.write(chunk)
        finally: proc.stdout.close()
        need(proc.wait(timeout=120)==0,'Artifact blob read failed')
        f.flush();os.fsync(f.fileno())
    need(count==a['bytes'] and h.hexdigest()==a['sha256'],'Immutable artifact bytes differ')
    stage=work/'review';stage.mkdir(mode=0o700)
    return S['stage_verified'](archive,offer,stage,limits)


def catalog(repo,revision,drafts,generation,key,public,output,*,previous=None,openssl='/usr/bin/openssl',limits=None):
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    repo=Path(repo);key=Path(key);public=Path(public);output=Path(output)
    need(repo.resolve(strict=True)==repo and repo.is_dir() and repo.is_absolute() and
         git(repo,'rev-parse','--show-toplevel').decode().strip()==str(repo),'Canonical local artifact repository required')
    need(type(revision) is str and re.fullmatch(r'[a-f0-9]{40}',revision) and revision!=B['DRAFT_REVISION'],
         'Exact immutable artifact commit required')
    need(key.is_absolute() and key.resolve(strict=True)==key and key.is_file() and
         key.stat().st_uid==os.geteuid() and key.stat().st_nlink==1 and not key.stat().st_mode&0o077 and
         B['separate'](repo,key) and B['separate'](ROOT,key),'Protected external release key required')
    need(output.is_absolute() and output.parent.resolve(strict=True)==output.parent and
         B['separate'](repo,output) and B['separate'](ROOT,output) and
         not output.exists() and not output.is_symlink(),'New external signed catalogue output required')
    need(type(drafts) is list and bool(drafts) and C['integer'](generation),'Explicit new catalogue generation required')
    der=C['read_ed25519_public'](public,openssl)
    prior=None;entries=[]
    if previous is not None:
        raw,sig=(Path(p).read_bytes() for p in previous)
        prior,old=P['verify_catalog'](raw,sig,der,openssl)
        need(generation>prior['generation'],'Catalogue generation must increase')
        entries=[{'record':message.hex(),'signature':signature.hex()} for _,message,signature in old]
    else:
        need(generation==1,'Initial catalogue must start at generation one')
    with tempfile.TemporaryDirectory(prefix='.cms-catalog-sign-',dir=output.parent) as name:
        work=Path(name);out=work/'result';out.mkdir(mode=0o700)
        verified=[]
        # Validate every artifact and the complete combined catalogue
        # shape before making any new release signature.
        for i,path in enumerate(drafts):
            raw=Path(path).read_bytes();offer=P['parse_offer'](raw)
            need(offer['artifact']['revision']==B['DRAFT_REVISION'],'Expected an unsigned draft offer')
            offer['artifact']['revision']=revision;wire=M['canonical'](offer)
            offer=P['parse_offer'](wire)
            folder=work/str(i);folder.mkdir(mode=0o700)
            proof=artifact(repo,offer,folder,limits)
            verified.append((wire,proof))
        tentative={'format':P['CATALOG_FORMAT'],'generation':generation,
            'offers':entries+[{'record':wire.hex(),'signature':'0'*128} for wire,_ in verified]}
        P['parse_catalog'](M['canonical'](tentative))
        for wire,_ in verified:
            entries.append({'record':wire.hex(),'signature':sign(wire,key,der,openssl,work).hex()})
        raw=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,'offers':entries})
        sig=sign(raw,key,der,openssl,work)
        receipt,checked=P['verify_catalog'](raw,sig,der,openssl,prior)
        need(len(checked)==len(entries),'Signed catalogue readback differs')
        S['write_private'](out/'package-catalog.json',raw)
        S['write_private'](out/'package-catalog.json.sig',sig)
        S['write_private'](out/'signing-receipt.json',M['canonical']({
            'format':1,'state':'SIGNED_CATALOGUE_VERIFIED_NOT_PUBLISHED','catalogue':receipt,
            'new_offers':[{'offer_sha256':M['sha'](wire),'archive':proof} for wire,proof in verified],
            'publication_authorized':False}))
        S['fsync_dir'](out)
        need(not output.exists() and not output.is_symlink(),'Output already exists')
        out.rename(output);S['fsync_dir'](output.parent)
    return receipt


if __name__=='__main__':
    os.umask(0o077)
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repository',type=Path,required=True)
    p.add_argument('--artifact-revision',required=True);p.add_argument('--draft',type=Path,action='append',required=True)
    p.add_argument('--generation',type=int,required=True)
    p.add_argument('--private-key',type=Path,required=True);p.add_argument('--public-key',type=Path,required=True)
    p.add_argument('--output',type=Path,required=True);p.add_argument('--openssl',default='/usr/bin/openssl')
    p.add_argument('--previous',nargs=2,type=Path,metavar=('CATALOGUE','SIGNATURE'))
    a=p.parse_args()
    receipt=catalog(a.repository,a.artifact_revision,a.draft,a.generation,a.private_key,a.public_key,
        a.output,previous=a.previous,openssl=a.openssl)
    print('SIGNED_CATALOGUE_VERIFIED_NOT_PUBLISHED generation='+str(receipt['generation']))
