#!/usr/bin/env python3
"""Source boundary for trusted pure technical blocks; not a sandbox."""
import json
import re
from pathlib import Path
root=Path(__file__).resolve().parents[1]
catalog={"blocks":{p.parent.name:json.loads(p.read_text()) for p in (root/"system/core/service-blocks").glob("*/block.json")}}
folder=root/"system/core/service-blocks"
sources={}
functions={}
for path in folder.glob("*/*.php"):
    owner=path.parent.name
    assert owner in catalog["blocks"],path
    declared={"service.php","api.php",*catalog["blocks"][owner].get("sources",[])}
    assert path.name in declared,("Undeclared executable member",path)
    body=path.read_text()
    sources[path]=(owner,body)
    for name in re.findall(r"\bfunction\s+&?\s*([a-zA-Z_]\w*)\s*\(",body,re.I):
        functions.setdefault(name.lower(),set()).add(owner)
for owner,block in catalog["blocks"].items():
    if (folder/owner/"service.php").is_file():
        for name in block.get("sources",[]):
            assert (folder/owner/name).is_file(),("Missing declared source",owner,name)
call=re.compile(r"(?<![\w>:$])([a-zA-Z_]\w*)\s*\(")
forbidden=re.compile(r"\b(?:include|require)(?:_once)?\b|\b(?:cms_core_service_block_load|cms_block_dataset_\w+|cms_core_block_read_scope|cms_component_\w+|cms_calculation_\w+|cms_compute_\w+|cms_core_api_calculation_\w+|cms_core_api_dispatch|cms_core_block_api_batch|cms_module_api_\w+|cms_core_api_browser_write\w*|cms_core_api_write|cms_db\w*|cms_query|cms_transaction|cms_store_\w+|cms_network_\w+|cms_ai_\w+|cms_messaging_\w+|cms_scheduler_\w+)\s*\(|\b(?:module\.|mod_[a-z0-9_]+__|modules/)",re.I)
def violations(owner,body):
    out=[]
    # The candidate ephemeris autoloader imports only inventory-verified vendor files.
    # Keep the exception exact; a peer include or unguarded vendor import still fails.
    if owner=="astronomy":
        body=body.replace("            if (!isset($expected[$relative])) throw new CmsAstronomyUnavailable('engine_integrity');\n            require $root.'/'.$relative;\n","",1)
    if forbidden.search(body):
        out.append("non-pure or direct provider access")
    for match in call.finditer(body):
        name=match.group(1).lower()
        if name in functions and owner not in functions[name]:
            out.append("foreign function "+name)
    # Exact operation/version authorization is exercised in the PHP runtime.
    return out
for path,(owner,body) in sources.items():
    assert not violations(owner,body),(path,violations(owner,body))
for bad in ("require __DIR__.'/../geometry/service.php';","cms_core_service_block_load('geometry');","cms_geometry_angle(30.0);",
            "cms_core_block_api_batch($def,[$in]);","cms_core_api_write('x',[],$ctx);","cms_query($db,'SELECT 1');","cms_core_api_call('module.peer.read',[]);"):
    assert violations("future-fixture",bad),bad
assert violations("astronomy","require __DIR__.'/../geometry/service.php';")
assert violations("astronomy","require $root.'/'.$relative;")
assert not violations("future-fixture","cms_core_api_call('block.geometry.normalize',$in,null,1);")
print(f"PASS: pure technical block source boundary, {len(sources)} files and 10 mutation checks.")
