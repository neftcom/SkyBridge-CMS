#!/usr/bin/env python3
"""Exercise a real typed continuing provider in a disposable distribution."""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

root=Path(__file__).resolve().parents[1]
state={"index":"integer","sum":"integer"}
initial={"index":0,"sum":0}
operation={"version":1,"description":"Fixture incremental sum, one step per lease",
    "fields":{"count":"positive","mode":"string","checkpoint":state},
    "required":["count","mode","checkpoint"],"result":{"done":"boolean","checkpoint":state,"value":{"sum":"integer"}},
    "calculation":{"format":1,"data_revision":"fixture-v1","units":"integer","precision":"exact",
                   "step_items":1,"continuation":{"initial":initial,"max_steps":8}}}
with tempfile.TemporaryDirectory(prefix="cms-continuation-") as tmp:
    base=Path(tmp)
    for folder in ("system","modules","templates","data","tests"):
        shutil.copytree(root/folder,base/folder)
    path=base/"system/core/service-blocks.json"
    catalogue=json.loads(path.read_text())
    catalogue["blocks"]["continuation-fixture"]={"api":1,"version":"1.0.0","operations":{"sum":operation},"dependencies":{}}
    catalogue["selected"].append("continuation-fixture")
    path.write_text(json.dumps(catalogue))
    block=path.parent/"service-blocks/continuation-fixture";block.mkdir()
    (block/"service.php").write_text("<?php function continuation_fixture_loaded(): bool {return true;}\n")
    (block/"api.php").write_text("""<?php
return ['sum'=>static function(array $in,array $settings):array {
    $s=$in['checkpoint'];
    if($in['mode']==='stuck') return ['done'=>false,'checkpoint'=>$s,'value'=>['sum'=>0]];
    ++$s['index'];$s['sum']+=$s['index'];
    if($in['mode']==='invalid') $s['sum']='bad';
    return ['done'=>$s['index']>=$in['count'],'checkpoint'=>$s,'value'=>['sum'=>$s['sum']]];
}];
""")
    subprocess.run(["php",str(base/"tests/calculation-continuation.php")],check=True)
print("CALCULATION_CONTINUATION_INTEGRATION=PASS")
