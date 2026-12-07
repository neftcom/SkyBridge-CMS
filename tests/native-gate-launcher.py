#!/usr/bin/env python3
"""Check receipt and source isolation with synthetic subprocess results, not CMS acceptance."""
import hashlib
import json
import os
from pathlib import Path
import runpy
import subprocess
import tempfile
from unittest.mock import patch

root = Path(__file__).resolve().parents[1]
api = runpy.run_path(str(root / "docs/tools/run-native-gate.py"))
with tempfile.TemporaryDirectory() as work:
    base = Path(work)
    checkout = base / "source"
    (checkout / "docs/tools").mkdir(parents=True)
    (checkout / "system").mkdir()
    (checkout / "VERSION").write_text("0.2a.3-dev\n2026120706\n")
    child = checkout / "docs/tools/acceptance-runtime.py"
    child.write_text("""import json,sys,os
from pathlib import Path
mode=os.environ['FIXTURE_MODE']
print('fixture output', flush=True)
if mode!='missing':
    failed=mode in ('fail','contradiction')
    Path(sys.argv[-1]).write_text(json.dumps({'schema':1,'failed':failed,'groups':{'functional':{'FAIL' if failed else 'PASS':1}},'results':[{'group':'functional','name':'fixture','status':'FAIL' if failed else 'PASS'}]}))
sys.exit(1 if mode=='fail' else 0)
""")
    def git(*args):
        return subprocess.check_output(["git","-C",str(checkout),*args],stderr=subprocess.STDOUT,text=True).strip()
    git("init","-q")
    git("add",".")
    git("-c","user.name=Fixture","-c","user.email=fixture@example.test","-c","commit.gpgsign=false","commit","-qm","fixture")
    sha=git("rev-parse","HEAD")
    def rejected(expected, output):
        try:
            api["run_gate"](checkout, expected, output)
        except ValueError:
            return
        raise AssertionError("Invalid launch accepted")
    with patch.object(os,"geteuid",return_value=0):
        rejected(sha,base/"root")
    with patch.object(os,"geteuid",return_value=1000):
        rejected("0"*40,base/"wrong")
        rejected(sha,checkout/"inside")
        for mode, expected in (("pass",0),("fail",1),("missing",1),("contradiction",1)):
            output=base/mode
            with patch.dict(os.environ,{"FIXTURE_MODE":mode}):
                assert api["run_gate"](checkout,sha,output)==expected
            log=output/"gate.log"
            receipt=json.loads((output/"receipt.json").read_text())
            assert receipt["source_sha"]==sha and receipt["exit"]==expected
            assert receipt["version"]=="0.2a.3-dev" and receipt["build"]=="2026120706"
            assert receipt["log_sha256"]==hashlib.sha256(log.read_bytes()).hexdigest()
            assert log.read_text().endswith(f"ACCEPTANCE_EXIT={expected}\n")
            assert (receipt["report_sha256"] is None)==(mode=="missing")
            rejected(sha,output)
        (checkout/"extra").write_text("dirty")
        rejected(sha,base/"dirty")
print("PASS: launcher pinned SHA, isolated output, exit, report and log receipts; synthetic process fixture.")
