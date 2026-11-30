"""Exercise the actual clean-source staging CLI and its refusal boundaries."""
import hashlib,json, pathlib, subprocess,tempfile,sys
root=pathlib.Path(__file__).resolve().parents[1]
cmd=[sys.executable,'-B',str(root/'docs/tools/theme-stage.py')]
review=json.loads(subprocess.check_output(['php',str(root/'tests/theme-draft-tools.php'),'--review']))
file='blocks/text.php';relative='templates/base-minimal/'+file
before=(root/relative).read_bytes();manifest=(root/'docs/release-manifest.json').read_bytes()
with tempfile.TemporaryDirectory() as d:
    temp=pathlib.Path(d).resolve();patch=temp/'review.json';patch.write_text(json.dumps(review));dest=temp/'output';n=0
    def run(*args,ok=True):
        global n
        p=subprocess.run(cmd+[str(patch),*map(str,args)],capture_output=True,text=True)
        assert (p.returncode==0)==ok,(p.stdout,p.stderr)
        n+=1
        return json.loads(p.stdout) if ok else None
    plan=run();confirm=plan['confirmation_sha256'];assert not dest.exists()
    run('--stage',dest,'--confirm','0'*64,ok=False);assert not dest.exists()
    run('--stage',root/'candidate-test','--confirm',confirm,ok=False);assert not (root/'candidate-test').exists()
    changed=run('--stage',dest,'--confirm',confirm);assert changed['confirmation_sha256']==confirm
    candidate=dest/'candidate';assert (candidate/relative).read_text()==review['files'][file]['source']
    assert (root/relative).read_bytes()==before and (root/'docs/release-manifest.json').read_bytes()==manifest
    assert json.loads((candidate/'docs/release-manifest.json').read_text())['release']=='theme-candidate'
    subprocess.run([sys.executable,'-B',str(root/'system/cli/package-site.py'),'--tree',str(candidate)],check=True,capture_output=True);n+=1
    run('--stage',dest,'--confirm',confirm,ok=False)
    old=patch.read_text();patch.write_text(old+' ');run('--stage',temp/'new','--confirm',confirm,ok=False)
    patch.write_text('{"schema":"sps.theme.review","schema":"sps.theme.review","files":{}}');run(ok=False)
    review['files'][file]['source']+='tampered';patch.write_text(json.dumps(review));run(ok=False)
    assert (root/relative).read_bytes()==before
print(f'PASS: {n} reviewed staging, exact confirmation, manifest, no overwrite and tamper checks.')
