#!/usr/bin/env python3
"""Prepare a reviewed template candidate from a trusted clean source tree.
Never writes live code/data, executes draft PHP, or changes the original tree.
"""
import argparse
import hashlib
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
PACKAGE = runpy.run_path(str(ROOT / 'system/cli/package-site.py'))
MANIFEST = PACKAGE['MANIFEST']


def stage(review, destination=None, confirm=None):
    PACKAGE['verify_tree'](ROOT)
    # Multiple independently exported reviews form one atomic candidate. A
    # complete locale bundle stays a single review; overlapping files reject.
    raw_reviews = [Path(path).read_bytes() for path in review]
    if not raw_reviews:
        raise ValueError('Empty review list')
    def unique(pairs):
        out = {}
        for k,v in pairs:
            if k in out:
                raise ValueError('Duplicate review key')
            out[k] = v
        return out
    manifest_bytes = (ROOT / MANIFEST).read_bytes()
    manifest = json.loads(manifest_bytes)
    expected = PACKAGE['manifest_records'](manifest_bytes)
    changes = {};stamps = []
    for raw in raw_reviews:
        json.loads(raw,object_pairs_hook=unique)
        stamps.append(hashlib.sha256(raw).hexdigest())
        # Only the trusted validator from this verified tree runs; drafts are parsed.
        checked = subprocess.run(['php', str(ROOT/'docs/tools/theme-review.php')], input=raw, capture_output=True, check=True)
        current = json.loads(checked.stdout)
        if not isinstance(current,dict) or not current or changes.keys() & current.keys():
            raise ValueError('Empty or overlapping review')
        changes.update({path:value.encode('utf-8') for path,value in current.items()})
    if any(not PACKAGE['safe'](p) or not p.startswith('templates/') or p not in expected for p in changes):
        raise ValueError('Candidate path not in trusted source inventory')
    # Bind exact file bytes and order, with domain separation and length prefixes.
    combined = hashlib.sha256(b'sps.theme.review-set\0')
    for raw in raw_reviews:
        combined.update(len(raw).to_bytes(8,'big'));combined.update(raw)
    stamp = combined.hexdigest()
    confirmation = hashlib.sha256(bytes.fromhex(stamp)+manifest_bytes).hexdigest()
    receipt = {'confirmation_sha256': confirmation, 'review_sha256': stamp, 'review_files_sha256': stamps,
               'source_manifest_sha256': hashlib.sha256(manifest_bytes).hexdigest(),
               'source': str(ROOT), 'base_code_commit': manifest.get('base_code_commit'),
               'files': {p: hashlib.sha256(v).hexdigest() for p,v in changes.items()}}
    if destination is None:
        return receipt
    if confirm != confirmation:
        raise ValueError('Review changed or not confirmed; run plan first')
    target = Path(destination).absolute()
    if target.parent.resolve(strict=True) != target.parent or target.is_relative_to(ROOT):
        raise ValueError('Candidate must be outside source tree in a canonical directory')
    # Reserve a fresh private destination. No existing directory is overwritten.
    target.mkdir(mode=0o700)
    tmp = target/'.stage'
    try:
        tmp.mkdir(mode=0o700)
        for path in expected:
            out = tmp/path
            out.parent.mkdir(parents=True, exist_ok=True)
            if path in changes:
                out.write_bytes(changes[path])
                if path.endswith('.php'):
                    subprocess.run(['php','-n','-l',str(out)],capture_output=True,check=True)
                elif path.endswith('.js'):
                    subprocess.run(['node','--input-type=module','--check'],input=changes[path],capture_output=True,check=True)
            else:
                shutil.copyfile(ROOT/path,out)
        for record in manifest['files']:
            if (value := changes.get(record['path'])) is not None:
                record['bytes'] = len(value)
                record['git_blob_sha1'] = hashlib.sha1(f'blob {len(value)}\0'.encode()+value).hexdigest()
        manifest['release'] = 'theme-candidate'
        manifest['candidate_review_sha256'] = stamp
        (tmp/MANIFEST).write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
        PACKAGE['verify_tree'](tmp)
        PACKAGE['verify_tree'](ROOT)
        receipt['candidate_manifest_sha256'] = hashlib.sha256((tmp/MANIFEST).read_bytes()).hexdigest()
        (target/'receipt.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
        tmp.rename(target/'candidate')
        return receipt
    except BaseException:
        shutil.rmtree(target)
        raise


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('review',nargs='+',help='One or more non-overlapping reviewed files or complete locale bundles')
    parser.add_argument('--stage', metavar='NEW_DIRECTORY')
    parser.add_argument('--confirm', metavar='CONFIRMATION_SHA256')
    args = parser.parse_args()
    try:
        print(json.dumps(stage(args.review,args.stage,args.confirm),indent=2))
    except (OSError,ValueError,TypeError,subprocess.CalledProcessError) as error:
        print('Rejected:',str(error),file=sys.stderr)
        sys.exit(1)
