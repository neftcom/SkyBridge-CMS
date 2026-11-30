#!/usr/bin/env python3
"""Verify an actual compact candidate without changing module or locale inventory."""
import gzip,hashlib,json,pathlib,runpy,subprocess,sys,tempfile,zipfile
root=pathlib.Path(__file__).resolve().parents[1]
package=runpy.run_path(str(root/'system/cli/package-site.py'))
cmd=[sys.executable,'-B',str(root/'docs/tools/production-build.py')]
raw=(root/package['MANIFEST']).read_bytes()
expected=package['manifest_records'](raw)
selected=package['install_records'](expected,enforce_budget=False)
n=0

def ck(ok,label):
    global n
    assert ok,label
    n+=1

with tempfile.TemporaryDirectory() as d:
    temp=pathlib.Path(d).resolve();dest=temp/'candidate';strict=temp/'strict'
    def run(path,*args,ok=True):
        result=subprocess.run(cmd+[str(path),*args],capture_output=True,text=True)
        assert (result.returncode==0)==ok,(result.stdout,result.stderr)
        return json.loads(result.stdout) if ok else None
    summary=run(dest,'--development');receipt=json.loads((dest/'receipt.json').read_text())
    tree=dest/'candidate';package['verify_tree'](tree)
    next_raw=(tree/package['MANIFEST']).read_bytes();derived=package['manifest_records'](next_raw)
    runtime=package['install_records'](derived,enforce_budget=False)
    original_paths=package['logical_inventory'](expected);candidate_paths=package['logical_inventory'](derived)
    ck(set(candidate_paths)==set(original_paths) and set(package['logical_inventory'](runtime))==set(package['logical_inventory'](selected)),'no logical module, data or source paths removed')
    ck(summary['status']=='CANDIDATE_NOT_A_RELEASE','candidate status')
    ck(summary['runtime_bytes']==sum(x[0] for x in runtime.values()) and summary['saved_bytes']==sum(x[0] for x in selected.values())-summary['runtime_bytes'],'exact size delta')
    ck(summary['source_manifest_sha256']==hashlib.sha256(raw).hexdigest() and summary['candidate_manifest_sha256']==hashlib.sha256(next_raw).hexdigest(),'source and candidate bound by SHA-256')
    ck(all(derived[p]==expected[p] for p in expected if not package['locale_packable'](p) and (p.startswith(('data/','templates/base-minimal/','templates/components/')) or p.endswith(('.txt','.json','.sql')))),'editable source, manifests, migrations retained byte-for-byte')
    def decoded(path):
        raw=path.read_bytes();return gzip.decompress(raw) if path.suffix=='.gz' else raw
    ck(all(decoded(tree/candidate_paths[p])==decoded(root/original_paths[p]) for p in original_paths if package['locale_packable'](p)),'all positional locale rows and index bytes identical')
    ck(set(receipt['packed_catalogs'])=={p for p in runtime if p.endswith('.gz') and package['locale_packable'](p[:-3])} and all(hashlib.sha256(decoded(tree/p)).hexdigest()==h for p,h in receipt['packed_catalogs'].items()),'packed catalog uncompressed SHA-256 verified')
    ck(all(derived[p]==expected[p] for p in ['LICENSE-MIT.txt','NOTICE.md','VERSION']),'licenses and version retained')
    ck(package['verify_install'](dest/'install.zip',derived,enforce_budget=False)==(summary['installation_files'],summary['runtime_bytes']),'ordinary install verifier accepts exact candidate inventory')
    ck(hashlib.sha256((dest/'install.zip').read_bytes()).hexdigest()==summary['install_zip_sha256'],'ZIP SHA-256')
    with zipfile.ZipFile(dest/'install.zip') as archive:
        ck(set(archive.namelist())==set(runtime),'whole installation retained')
        ck(set(receipt['install_sha256'])==set(runtime) and all(hashlib.sha256(archive.read(p)).hexdigest()==h for p,h in receipt['install_sha256'].items()),'all installed SHA-256 hashes')
    # New directory only; even an existing empty directory or symlink is rejected.
    run(dest,'--development',ok=False);ck((dest/'receipt.json').is_file(),'no overwrite')
    link=temp/'linked';link.symlink_to(dest,target_is_directory=True);run(link/'new','--development',ok=False);ck(not (dest/'new').exists(),'linked parent refused')
    if not summary['budget_pass']:
        run(strict,ok=False);ck(not strict.exists(),'strict size failure leaves no artifact')
    else:
        ck(run(strict)['budget_pass'],'strict candidate size passes')
    repeat=run(temp/'repeat','--development');ck(repeat['install_zip_sha256']==summary['install_zip_sha256'] and repeat['source_zip_sha256']==summary['source_zip_sha256'],'reproducible candidate')
    ck((root/package['MANIFEST']).read_bytes()==raw,'original manifest unchanged');package['verify_tree'](root)
print(f'PASS: {n} compact candidate, full module inventory, SHA-256, strict budget and no-overwrite checks.')
