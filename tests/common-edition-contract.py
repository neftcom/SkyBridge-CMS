#!/usr/bin/env python3
"""Verify the independently distributed common component and dependency boundary."""
import json
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
def read(path):
    return json.loads((ROOT / path).read_text(encoding="utf-8"))
expected_modules = {"ai-chat", "avatars", "contact-inbox", "feeds", "max", "news-digest",
                    "payments", "site-diagnostics", "sitemap", "telegram", "text-library"}
modules = {p.parent.name: json.loads(p.read_text(encoding="utf-8"))
           for p in (ROOT / "modules").glob("*/module.json")}
assert set(modules) == expected_modules
assert set(read("templates/themes.json")) == {"base-minimal"}
catalog = read("system/core/service-blocks.json")
assert catalog["format"] == 2
assert set(catalog["blocks"]) == {"geometry", "position", "astronomy"}
assert catalog["selected"] == ["geometry", "position", "astronomy"]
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
    assert set(module.get("requires", [])) <= expected_modules
    for member in module.get("template_files", []):
        assert (ROOT / member).is_file(), (name, member)
    for member in module.get("package_files", []):
        assert (directory / member).is_file(), (name, member)
payment = modules["payments"]
assert payment["storage"] == "sql" and payment["schema_version"] == 1
assert set(payment["database_candidates"]["postgresql"]["tables"]) == {
    "mod_payments__services", "mod_payments__orders"}
approved_vendors = {"phpmailer", "photoswipe", "suneditor", "jodit",
                    "highlight.js", "sortablejs", "glightbox", "video.js"}
assert {p.name for p in (ROOT / "vendor").iterdir()} <= approved_vendors | {".htaccess"}
for name in ("prepare-astro-provider.py", "prepare-visualizer-vendors.py", "visualizer-vendors.json"):
    assert not (ROOT / "docs/tools" / name).exists(), name
assert not (ROOT / "tests/visualizer-vendor-stage.py").exists()
assert not (ROOT / "vid/visualizer-workspace.php").exists()
assert not (ROOT / "vid/visualizer-assets.php").exists()
assert not (ROOT / "docs/veda").exists()
assert not (ROOT / "templates/veda").exists()
assert not (ROOT / "system/core/service-blocks/astrology").exists()
print("COMMON_EDITION_CONTRACT=PASS modules=11 technical_blocks=3")
