#!/usr/bin/env python3
"""Exercise real nested block providers only in disposable source copies."""
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

from composition_fixture import prepare, neutralize

root=Path(__file__).resolve().parents[1]
def op(name):
    return {"version":1,"description":name,"fields":{"degrees":"string"},"required":["degrees"],"result":{"unsigned":"string","signed":"string"}}
def pin(operations,version="1.0.0"):
    return {"api":1,"min_version":version,"operations":{name:1 for name in operations}}
def block(operations,dependencies):
    return {"api":1,"version":"1.0.0","operations":{name:op(name) for name in operations},"dependencies":dependencies}
top_ops=["run","undeclared","wrong_version","direct_loader","direct_dispatch","private_call"]
providers={
"dep-left":"""<?php
return ['run'=>static fn(array $in,array $settings):array=>cms_core_api_call('block.geometry.normalize',['degrees'=>(string)((float)$in['degrees']*($settings['invert']?-1:1)+$settings['shift'])],null,1)];
""",
"dep-right":"""<?php
return ['run'=>static fn(array $in,array $settings):array=>cms_core_api_read_many('block.geometry.normalize',[['degrees'=>(string)((float)$in['degrees']*($settings['invert']?-1:1)+$settings['shift'])]])[0]];
""",
"dep-top":"""<?php
return [
 'run'=>static function(array $in):array {
    $r=cms_core_api_read_jobs([['left'=>['operation'=>'block.dep-left.run','input'=>$in],
      'right'=>['operation'=>'block.dep-right.run','input'=>$in]]]);
    if($r['failed']) throw reset($r['failed']);
    if($r['results'][0]['left']!==$r['results'][0]['right']) throw new LogicException('Fixture mismatch');
    return $r['results'][0]['left'];
 },
 'undeclared'=>static fn(array $in):array=>cms_core_api_call('block.geometry.normalize',$in,null,1),
 'wrong_version'=>static fn(array $in):array=>cms_core_api_call('block.dep-left.run',$in,null,2),
 'direct_loader'=>static function(array $in):array {cms_core_service_block_load('geometry');return [];},
 'direct_dispatch'=>static fn(array $in):array=>cms_core_block_api_batch(cms_core_block_api_definitions()['block.geometry.normalize'],[$in]),
 'private_call'=>static fn(array $in):array=>cms_core_api_call('structures.catalog',[])
];
"""
}
for mode in ("ready","disabled","missing","missing-source"):
    with tempfile.TemporaryDirectory(prefix="core-block-deps-") as tmp:
        base=Path(tmp)
        for folder in ("system","modules","templates","data","tests"):
            shutil.copytree(root/folder,base/folder)
        neutralize(base)
        prepare(base)
        path=base/"system/core/service-blocks.json"
        m=json.loads(path.read_text())
        baseline=path.read_bytes()
        m["blocks"].update({
            "dep-left":block(["run"],{"geometry":pin(["normalize"],"0.1.0")}),
            "dep-right":block(["run"],{"geometry":pin(["normalize"],"0.1.0")}),
            "dep-top":block(top_ops,{"dep-left":pin(["run"]),"dep-right":pin(["run"])})
        })
        for name in ("dep-left","dep-right"):
            m["blocks"][name]["settings"]={"version":1,"fields":{"shift":{"type":"integer","min":-180,"max":180,"default":0},"invert":{"type":"boolean","default":False}}}
        m["selected"]=["dep-top","dep-right","dep-left","geometry"]
        if mode=="disabled":
            m["selected"].remove("geometry")
        if mode=="missing":
            (base/"system/core/service-blocks/geometry/api.php").unlink()
        if mode=="missing-source":
            (base/"system/core/service-blocks/geometry/polygon.php").unlink()
        if mode=="disabled":
            baseline_catalog=json.loads(baseline)
            baseline_catalog["selected"].remove("geometry")
            path.write_text(json.dumps(baseline_catalog))
        expected_core=path.read_bytes()
        consumer=base/"modules/geometry-consumer-fixture/module.json"
        package=json.loads(consumer.read_text())
        package.update(uses=["dep-top"],core_blocks={"dep-top":{"api":1,"min_version":"1.0.0"}},
                       api_operations={"block.dep-top.run":1})
        consumer.write_text(json.dumps(package))
        (consumer.parent/"model.php").write_text("<?php return cms_core_api_call('block.dep-top.run',['degrees'=>'-30'],null,1);")
        for name,provider in providers.items():
            folder=path.parent/"service-blocks"/name
            folder.mkdir()
            (folder/"block.json").write_text(json.dumps(dict(m["blocks"][name],format=1,id=name)))
            (folder/"service.php").write_text("<?php function "+name.replace("-","_")+"_fixture_marker(): void {}\n")
            (folder/"api.php").write_text(provider)
        theme=base/"templates/fixture-theme/template.json"
        recipe=json.loads(theme.read_text())
        recipe["setup"]["modules"]["geometry-consumer-fixture"]["activate"]=True
        recipe["setup"]["core_blocks"]={name:{"api":1,"version":m["blocks"][name]["version"]} for name in ["dep-top","dep-right","dep-left","geometry"]}
        theme.write_text(json.dumps(recipe,ensure_ascii=False))
        subprocess.run(["php",str(base/"tests/core-block-dependencies.php"),mode],check=True)
        assert path.read_bytes()==expected_core
        if mode=="ready":
            assert expected_core==baseline
            recipe["setup"]["component_settings"]={
                "core:language":{"version":1,"values":{"digest":"fr"}},
                "block:dep-left":{"version":1,"values":{"shift":15,"invert":True}},
                "block:dep-right":{"version":1,"values":{"shift":15,"invert":True}},
                "module:news-digest":{"version":1,"values":{"sort_order":"newest"}}
            }
            theme.write_text(json.dumps(recipe,ensure_ascii=False))
            subprocess.run(["php",str(base/"tests/component-settings.php")],check=True)
print("CORE_BLOCK_DEPENDENCY_INTEGRATION=PASS")
