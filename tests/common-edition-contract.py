#!/usr/bin/env python3
"""Verify the common core and optional open composition boundary."""
import json
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
def read(path):
    return json.loads((ROOT / path).read_text(encoding="utf-8"))
expected_modules = {"ai-chat", "avatars", "contact-inbox", "feeds", "max", "news-digest",
                    "payments", "site-diagnostics", "sitemap", "telegram", "text-library"}
modules = {p.parent.name: json.loads(p.read_text(encoding="utf-8"))
           for p in (ROOT / "modules").glob("*/module.json")}
optional = {"astro-calculations", "astro-calendar", "astro-horary", "astro-interpretation", "astro-jyotish", "astro-natal", "astro-prashna", "veda"}
assert set(modules) == expected_modules | optional
assert set(read("templates/themes.json")) == {"base-minimal", "veda"}
catalog = read("system/core/service-blocks.json")
assert catalog["format"] == 2
assert set(catalog["blocks"]) == {"geometry", "position", "astronomy", "astrology"}
assert catalog["selected"] == ["geometry", "position", "astronomy", "astrology"]
for name in catalog["blocks"]:
    descriptor=read(f"system/core/service-blocks/{name}/block.json")
    assert descriptor.pop("format")==1 and descriptor.pop("id")==name
    catalog["blocks"][name]=descriptor
for name, block in catalog["blocks"].items():
    directory = ROOT / "system/core/service-blocks" / name
    for member in ["service.php", "api.php", *block.get("sources", []), *block.get("assets", [])]:
        assert (directory / member).is_file(), (name, member)
    assert set(block["dependencies"]) <= set(catalog["blocks"])
    for dep, pin in block["dependencies"].items():
        target = catalog["blocks"][dep]
        assert pin["api"] == target["api"]
        for operation, version in pin["operations"].items():
            assert target["operations"][operation]["version"] == version
assert not read("templates/base-minimal/template.json")["setup"]["core_blocks"]
for name, module in modules.items():
    directory = ROOT / "modules" / name
    assert set(module.get("requires", [])) <= expected_modules | optional
    for member in module.get("template_files", []):
        assert (ROOT / member).is_file(), (name, member)
    for member in module.get("package_files", []):
        assert (directory / member).is_file(), (name, member)
payment = modules["payments"]
assert payment["storage"] == "sql" and payment["schema_version"] == 1
assert set(payment["database_candidates"]["postgresql"]["tables"]) == {
    "mod_payments__services", "mod_payments__orders"}
registry = read("system/core/vendor-registry.json")
assert registry["format"] == 1
approved_vendors = set(registry["vendors"])
assert {"cesiumjs", "threejs", "echarts", "astronomy-php", "jodit", "suneditor"} <= approved_vendors
for vendor in registry["vendors"].values():
    for consumer in vendor["consumers"]:
        kind, name = consumer.split(":", 1)
        if kind == "module":
            assert name in modules
        elif kind == "block":
            assert name in catalog["blocks"]
        else:
            assert kind == "core"
approved_sets = set(registry["browser_sets"])
assert {p.name for p in (ROOT / "vendor").iterdir()} <= approved_vendors | approved_sets | {".htaccess"}
for set_id, spec in registry["browser_sets"].items():
    assert spec["directory"] == f"vendor/{set_id}/assets"
    assert (ROOT / "vendor" / set_id / ".htaccess").is_file()
assert {"cesiumjs", "threejs", "echarts"} <= {p.name for p in (ROOT / "vendor").iterdir()}
assert all(p.is_file() and (p.name == "manifest.json" or p.suffix == ".zip")
           for p in (ROOT / "downloads/vendor").iterdir())
assert not (ROOT / "vid/visualizer-workspace.php").exists()
assert not (ROOT / "vid/visualizer-assets.php").exists()
assert (ROOT / "templates/veda/template.json").is_file()
assert set(read("templates/veda/template.json")["setup"]["core_blocks"]) == set(catalog["blocks"])
astrology = catalog["blocks"]["astrology"]
consumer = modules["astro-calculations"]
assert consumer["core_blocks"]["astrology"] == {"api": 1, "min_version": "0.1.21"}
assert all(modules["astro-"+m]["core_blocks"]["astrology"] == {"api": 1, "min_version": astrology["version"]} for m in ("prashna","horary","natal","jyotish"))
assert "astrology" in consumer["uses"]
assert len(astrology["operations"]) == 49
assert {op: ver for op, ver in consumer["api_operations"].items() if op.startswith("block.astrology.")} == {
    "block.astrology." + op: spec["version"] for op, spec in astrology["operations"].items() if op not in {"scene_frame", "scene_houses", "western_figure", "sidereal_figure", "interpretation_guide"}}
assert not (ROOT / "modules/astro-calculations/astrology").exists()
assert modules["veda"]["core_blocks"]["astrology"] == {"api": 1, "min_version": "0.1.13"}
assert {op for op in modules["veda"]["api_operations"] if op.startswith("block.astrology.")} == {
    "block.astrology.scene_frame", "block.astrology.scene_houses"}
print(f"COMMON_EDITION_CONTRACT=PASS modules={len(modules)} technical_blocks={len(catalog['blocks'])}")
