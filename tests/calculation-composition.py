#!/usr/bin/env python3
"""Exercise the same core with a declared consumer and a physically neutral tree.
This is a runtime fixture, NOT an approved open distribution or export.
"""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile
root=Path(__file__).resolve().parents[1]
common=("ai-chat","avatars","contact-inbox","feeds","max","news-digest","payments","site-diagnostics","sitemap","telegram","text-library")
for mode in ("consumer","open","neutral"):
    with tempfile.TemporaryDirectory(prefix="cms-calc-composition-") as tmp:
        base=Path(tmp)
        for folder in ("system","modules","templates","data","tests"):
            shutil.copytree(root/folder,base/folder)
        if mode=="consumer":
            folder=base/"modules/calculation-consumer-fixture";folder.mkdir()
            manifest={"id":"calculation-consumer-fixture","api":1,"version":"1.0.0","schema_version":1,
                      "storage":"none","requires":[],"uses":["geometry","calculations"],"purpose":"library","group":"services",
                      "title":"Calculation consumer fixture","description":"Explicit API pins only",
                      "core_blocks":{"geometry":{"api":1,"min_version":"0.1.0"}},
                      "api_operations":{"calculation.run":1,"block.geometry.normalize":1},"package_files":["calls.php"]}
            (folder/"module.json").write_text(json.dumps(manifest))
            (folder/"calls.php").write_text("""<?php
return [
 'scalar'=>static fn($context,$input)=>cms_core_api_call('calculation.run',$input,$context,1),
 'batch'=>static fn($context,$input)=>cms_core_api_read_many('calculation.run',[$input],$context)[0],
 'plan'=>static fn($context,$input)=>cms_core_api_read_plan(['calculation.run'=>[$input]],$context),
 'graph'=>static fn($context,$input)=>cms_core_api_read_jobs([['run'=>['operation'=>'calculation.run','input'=>$input]]],$context),
 'direct'=>static fn($db)=>cms_calculation_run($db,1,'block.geometry.normalize',1,[['degrees'=>'1']]),
 'catalog'=>static fn($context)=>cms_core_api_call('calculation.catalog',[],$context,1)
];
""")
        else:
            assert set(p.name for p in (base/"modules").iterdir() if p.is_dir())==set(common)
            for p in (base/"modules").iterdir():
                if p.is_dir() and p.name not in common: shutil.rmtree(p)
            # Open CMS retains the same reusable technical blocks and catalogue.
            # Only the separate zero-provider autonomy fixture removes them.
            if mode=="neutral":
                shutil.rmtree(base/"system/core/service-blocks")
                (base/"system/core/service-blocks.json").write_text('{"format":2,"blocks":{},"selected":[]}')
            (base/"templates/themes.json").write_text('{"base-minimal":"Minimal theme"}')
        subprocess.run(["php",str(base/"tests/calculation-composition.php"),mode],check=True)
print("CALCULATION_COMPOSITION_INTEGRATION=PASS")
