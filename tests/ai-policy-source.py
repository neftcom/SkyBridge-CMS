#!/usr/bin/env python3
"""Every deployed inference caller declares its own task; no old unscoped alias."""
import json,re
from pathlib import Path
root=Path(__file__).resolve().parents[1]
calls=[]
tool_calls=[]
declared={}
for path in sorted([*(root/"modules").glob("*/module.json"),*(root/"system/core").glob("*/module.json")]):
    package=json.loads(path.read_text(encoding="utf-8"))
    owner=package["id"]; tasks=package.get("capabilities",{}).get("ai",{}).get("tasks",{})
    assert owner not in declared,owner
    if tasks: assert "ai" in package["uses"],owner
    declared[owner]=set(tasks)
for removed in ('system/core/site-editor/connection.php','system/core/site-editor/model-client.php'):
    assert not (root/removed).exists(),removed
for folder in ("modules","system","vid","templates"):
    for path in (root/folder).rglob("*"):
        if not path.is_file() or path.suffix not in (".php",".dat"): continue
        rel=path.relative_to(root).as_posix()
        raw=path.read_text(encoding="utf-8")
        assert not re.search(r"\b(?:sps_editor_model|sps_ai_connection|sps_ai_save_settings|sps_ai_verify_saved|sps_ai_toggle|sps_ai_remove_local_key|sps_ai_replace_key)\b",raw),rel
        if rel!="system/ai/client.php":
            assert not re.search(r"\bsps_ai_request\s*\(",raw),rel
        if rel in {"system/ai/client.php","system/ai/core-api.php"}:continue
        for match in re.finditer(r"\bcms_ai_(?:core_read|core_tools)\s*\(",raw):
            call=re.match(r"cms_ai_(?:core_read|core_tools)\s*\(\s*'([^']+)'\s*,\s*'([^']+)'\s*,",raw[match.start():])
            assert call,rel
            owner,task=call.groups()
            package=root/("system/core" if owner in {"site-editor","diagnostics"} else "modules")/owner
            assert path.is_relative_to(package),(rel,owner)
            declaration=json.loads((package/"module.json").read_text())["capabilities"]["ai"]["tasks"][task]
            assert declaration.get("operations"),(owner,task)
            tool_calls.append((owner,task))
        for match in re.finditer(r"\bcms_ai_(?:model|web|vision)\s*\(",raw):
            call=re.match(r"cms_ai_(model|web|vision)\s*\(\s*'([^']+)'\s*,\s*'([^']+)'\s*,",raw[match.start():])
            assert call,rel
            kind,owner,task=call.groups()
            package=root/("system/core" if owner in {"site-editor","diagnostics"} else "modules")/owner
            assert path.is_relative_to(package),(rel,owner)
            declaration=json.loads((package/"module.json").read_text())["capabilities"]["ai"]["tasks"]
            assert task in declaration,(owner,task)
            cap=declaration[task].get("capability",task if task in {"web-search","web-fetch"} else "json-text")
            assert cap=={"model":"json-text","vision":"vision-json","web":task}[kind],(rel,task,cap)
            calls.append((owner,task))
assert {("site-editor","article-format"),("site-editor","web-search"),("site-editor","web-fetch"),("news-digest","selection"),("news-digest","draft"),("telegram","assistant"),("ai-chat","private-chat"),("ai-chat","mixed-chat"),("ai-chat","guest-chat"),("diagnostics","health-analysis"),("text-library","library-reading")} <= set(calls)
expected={(owner,task) for owner,tasks in declared.items() for task in tasks}
observed=set(calls)|set(tool_calls)
assert observed==expected, ("missing or undeclared task",sorted(expected-observed),sorted(observed-expected))
print(f"PASS: {len(declared)} packages, {len(expected)} declared AI tasks, {len(calls)} inference and {len(tool_calls)} authorized core tool callsites.")
