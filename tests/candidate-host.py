#!/usr/bin/env python3
"""Review the pinned folder and reject changed bytes and mismatched identities."""
import json
from pathlib import Path
import runpy
import tempfile
ROOT=Path(__file__).resolve().parents[1]
G=runpy.run_path(str(ROOT/'docs/tools/candidate-host.py'))
offer=json.loads((ROOT/'downloads/candidate.json').read_bytes())
folder=ROOT/'downloads'/offer['file']
with tempfile.TemporaryDirectory() as name:
    path=Path(name)
    assert G['extract_folder'](folder,offer['sha256'],path/'good.zip',offer)==(offer['version'],offer['build'])
    for pin,record in [('0'*64,offer),(offer['sha256'],dict(offer,build=offer['build']+1))]:
        try:
            G['extract_folder'](folder,pin,path/'bad.zip',record)
        except ValueError:
            (path/'bad.zip').unlink(missing_ok=True)
        else:
            raise AssertionError('Invalid candidate accepted')
    assert G['offer_record'](offer)=={k:offer[k] for k in ('build','version','file','bytes','sha256','changes','status','source_commit')}
    try:
        G['offer_record'](dict(offer,file='../unsafe.zip'))
    except ValueError:
        pass
    else:
        raise AssertionError('Invalid filename accepted')
print('PASS: independently pinned folder and exact identity.')

# Local code updates can use a folder that retains an older migration base
# only when both the range and the embedded contract match the installed one.
import hashlib
import io
import zipfile
schema=b'{"base":69,"target":70}'
with tempfile.TemporaryDirectory() as name:
    path=Path(name)
    payload=io.BytesIO()
    files={'VERSION':b'0.2a.3-dev\n20261211057\n','system/core/schema-contract.json':schema}
    with zipfile.ZipFile(payload,'w') as archive:
        for member,data in files.items():
            archive.writestr(member,data)
    def sha(data):
        return hashlib.sha256(data).hexdigest()
    meta=dict(zip=sha(payload.getvalue()),base=69,target=70,version='0.2a.3-dev',
              files={k:sha(v) for k,v in files.items()})
    bundle=path/'test.zip'
    with zipfile.ZipFile(bundle,'w') as archive:
        for member in G['MEMBERS']:
            archive.writestr(member,payload.getvalue() if member=='release.zip' else
                             json.dumps(meta) if member=='release.json' else b'fixture')
    pin=G['DIGEST'](bundle)
    assert G['extract_folder'](bundle,pin,path/'current.zip',installed_contract=schema)==('0.2a.3-dev',20261211057)
    for i,contract in enumerate((None,b'{"base":68,"target":70}',schema+b' ')):
        try:
            G['extract_folder'](bundle,pin,path/f'rejected-{i}.zip',installed_contract=contract)
        except ValueError:
            pass
        else:
            raise AssertionError('Unverified schema contract accepted')
print('PASS: enrolled channel isolation and exact local installed schema contract.')

# Compare the actual socket and service templates. The file-switch cases below
# use a private directory and can also run as root in an isolated user namespace.
import os
C=runpy.run_path(str(ROOT/'docs/tools/candidate-host-config.py'))
V=runpy.run_path(str(ROOT/'docs/tools/visualizer-test-offer.py'))
with tempfile.TemporaryDirectory() as name:
    path=Path(name)
    current=path/'installed.js'
    current.write_text('installed')
    previous={current.name:V['digest'](current)}
    changes={current.name,'additional.js'}
    V['check_live_members'](path,changes,previous)
    additional=path/'additional.js'
    additional.write_text('local customization')
    try:V['check_live_members'](path,changes,previous)
    except ValueError:pass
    else:raise AssertionError('New package file would replace local content')
    additional.unlink()
    current.write_text('local edit')
    try:V['check_live_members'](path,changes,previous)
    except ValueError:pass
    else:raise AssertionError('Modified baseline accepted')
    state=path/'state'
    state.mkdir(mode=0o700)
    unit='skybridge-cms-candidate-example'
    templates=C['unit_templates'](unit,'/run/test/candidate.sock','www-data',state)
    service=path/(unit+'@.service')
    socket=path/(unit+'.socket')
    script=ROOT/'docs/tools/candidate-host.py'
    old='/opt/skybridge-cms/previous/docs/tools/candidate-host.py'
    expected=templates[service.name].encode()
    prior=expected.replace(os.fsencode(script),old.encode())
    assert C['prior_operator'](prior,expected,script)==old
    for changed in (prior.replace(b'User=root',b'User=local'),prior+b'Environment=X=1\n',
                    prior.replace(b' --state ',b' --another-state '),prior.replace(b'/previous/',b'/../')):
        assert C['prior_operator'](changed,expected,script) is None
    if os.geteuid()==0:
        socket.write_text(templates[socket.name])
        service.write_bytes(prior)
        def configure(activate=lambda:None,allow=True):
            C['install_units'](templates,path,state,allow,activate)
        def reject_unit(activate=lambda:None,allow=True):
            before=service.read_bytes(),socket.read_bytes()
            try:
                configure(activate,allow)
            except (ValueError,OSError):
                pass
            else:
                raise AssertionError('Conflicting configuration was accepted')
            assert (service.read_bytes(),socket.read_bytes())==before
        reject_unit(allow=False)
        def fail_reload():
            raise OSError('fixture: systemd reload failed')
        reject_unit(fail_reload)
        configure()
        assert service.read_bytes()==expected
        backup,=state.glob('unit-before-*.json')
        assert json.loads(backup.read_bytes())['text'].encode()==prior
        configure()
        service.write_bytes(prior+b'PrivateTmp=yes\n')
        reject_unit()
        service.write_bytes(prior)
        socket.write_bytes(socket.read_bytes().replace(b'0660',b'0666'))
        reject_unit()
        before={'offer':offer,'baseline':[offer['version'],20261210012]}
        next_offer=dict(before,baseline=[offer['version'],20261211056],offer=dict(offer,build=20261211057))
        G['set_phase'](state,'prepared')
        V['check_prior_offer'](state,before,next_offer)
        assert G['read'](state/('superseded-'+offer['sha256']+'.json'))==before
        for phase,build in [('recovery_required',20261210016),('prepared',20261211058)]:
            G['set_phase'](state,phase)
            try:
                V['check_prior_offer'](state,dict(before,offer=dict(offer,build=build)),next_offer)
            except ValueError:
                pass
            else:
                raise AssertionError('Conflicting candidate approval replaced')
        site=path/'site'
        site.mkdir(mode=0o755)
        (site/'VERSION').write_text(offer['version']+'\n20261211056\n')
        (path/'folder.zip').write_bytes(b'target archive')
        (path/'baseline.zip').write_bytes(b'baseline archive')
        G['set_phase'](state,'prepared')
        G['save'](state/'approval.json',before)
        next_offer['visualizer_test']={'operator':V['git']('rev-parse','HEAD')}
        V['publish_approval'](state,site,path,next_offer)
        reply=G['report'](state,G['approval'](state),site)
        assert reply['phase']=='prepared' and reply['offer']['build']==20261211057
        assert reply['visualizer_operator']==next_offer['visualizer_test']['operator']
        for member in ('baseline','folder'):
            assert (state/('visualizer-'+member+'.zip')).read_bytes()==(path/(member+'.zip')).read_bytes()
        print('PASS: publish both private archives, durable approval, prepared phase and handler identity.')
        print('PASS: relocation, retained socket and prior unit, failed reload rollback, local edits, obsolete offers.')
print('PASS: exact managed unit path comparison.')
