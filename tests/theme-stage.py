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
    # A PHP file and a complete locale review can advance as one revision.
    locale_dir=root/'templates/base-minimal/locales'
    locale_files=['ids.json',*[lang+'.txt' for lang in ('ru','en','de','fr','it','be')]]
    bundle={'schema':'sps.theme.review','files':{}}
    for name in locale_files:
        active=(locale_dir/name).read_bytes();after=active if name!='en.txt' else active.replace(b'Skip to content\n',b'Skip to main content\n',1)
        bundle['files']['locales/'+name]={'base':hashlib.sha256(active).hexdigest(),'next':hashlib.sha256(after).hexdigest(),'source':after.decode()}
    loc=temp/'locale.json';loc.write_text(json.dumps(bundle))
    component='components/field-control.php';component_path='templates/base-minimal/'+component
    component_before=(root/component_path).read_bytes();component_after=component_before+b'\n'
    comp=temp/'component.json';comp.write_text(json.dumps({'schema':'sps.theme.review','files':{component:{'base':hashlib.sha256(component_before).hexdigest(),'next':hashlib.sha256(component_after).hexdigest(),'source':component_after.decode()}}}))
    combined=run(loc,comp);combined_confirm=combined['confirmation_sha256']
    assert len(combined['files'])==2+len(locale_files) and len(combined['review_files_sha256'])==3
    run(patch,ok=False)  # two reviews must not overlap
    run(loc,'--stage',temp/'incorrect','--confirm',confirm,ok=False)
    combined_dest=temp/'combined';run(loc,comp,'--stage',combined_dest,'--confirm',combined_confirm)
    assert (combined_dest/'candidate'/relative).read_text()==review['files'][file]['source']
    expected_en=(locale_dir/'en.txt').read_bytes().replace(b'Skip to content\n',b'Skip to main content\n',1)
    assert (combined_dest/'candidate/templates/base-minimal/locales/en.txt').read_bytes()==expected_en
    assert (locale_dir/'en.txt').read_bytes()!=expected_en
    assert (combined_dest/'candidate'/component_path).read_bytes()==component_after and (root/component_path).read_bytes()==component_before
    def rollback(*args,ok=True):
        global n
        p=subprocess.run(cmd+['--rollback',str(combined_dest),*map(str,args)],capture_output=True,text=True)
        assert (p.returncode==0)==ok,(p.stdout,p.stderr)
        n+=1
        return json.loads(p.stdout) if ok else None
    plan=rollback();reverse=plan['confirmation_sha256'];restored=temp/'rollback'
    assert plan['status']=='ROLLBACK_CANDIDATE_NOT_APPLIED' and set(plan['files'])=={relative,'templates/base-minimal/locales/en.txt',component_path}
    rollback('--stage',restored,'--confirm',combined_confirm,ok=False);assert not restored.exists()
    rollback('--stage',combined_dest/'bad','--confirm',reverse,ok=False)
    rollback('--stage',restored,'--confirm',reverse)
    assert (restored/'candidate'/relative).read_bytes()==before
    assert (restored/'candidate'/component_path).read_bytes()==component_before
    assert (restored/'candidate/docs/release-manifest.json').read_bytes()==manifest
    subprocess.run([sys.executable,'-B',str(root/'system/cli/package-site.py'),'--tree',str(restored/'candidate')],check=True,capture_output=True);n+=1
    assert (combined_dest/'candidate'/relative).read_text()==review['files'][file]['source']
    rollback('--stage',restored,'--confirm',reverse,ok=False)
    receipt=combined_dest/'receipt.json';saved=receipt.read_bytes();tampered=json.loads(saved);tampered['files'].pop(relative);receipt.write_text(json.dumps(tampered));rollback(ok=False);receipt.write_bytes(saved)
    modified=combined_dest/'candidate'/relative;data=modified.read_bytes();modified.write_bytes(data+b'tampered');rollback(ok=False);modified.write_bytes(data)
    old=patch.read_text();patch.write_text(old+' ');run('--stage',temp/'new','--confirm',confirm,ok=False)
    patch.write_text('{"schema":"sps.theme.review","schema":"sps.theme.review","files":{}}');run(ok=False)
    review['files'][file]['source']+='tampered';patch.write_text(json.dumps(review));run(ok=False)
    assert (root/relative).read_bytes()==before
print(f'PASS: {n} reviewed staging, exact confirmation, manifest, no overwrite and tamper checks.')
