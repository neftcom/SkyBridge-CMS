#!/usr/bin/env python3
"""Check the exact clean distribution's physical core/extension boundary."""
from pathlib import Path
import json
import re

root = Path(__file__).resolve().parents[1]
manifest = json.loads((root / "docs/release-manifest.json").read_text())
paths = {x["path"] for x in manifest["files"]}
core = {"file_manager", "site-editor", "content-blocks", "diagnostics"}
for name in core:
    path = f"system/core/{name}/module.json"
    assert path in paths and not (root / "modules" / name).exists(), name
    data = json.loads((root / path).read_text())
    assert data["id"] == name and data["storage"] == "core", name
    assert not any(p.startswith(f"data/modules/{name}/") for p in paths), name
assert "modules/sitemap/module.json" in paths and not any(p.startswith("system/core/sitemap/") for p in paths)
for member in ("api.php","admin.php","block.php","format.php","routes.php","sitemap.php"):
    assert f"modules/sitemap/{member}" in paths, member
assert "templates/base-minimal/modules/sitemap/block.php" in paths
# Administrative views are allowed only as explicitly owned module members.
declared_admin = set()
for p in sorted((root / "modules").glob("*/module.json")):
    module = json.loads(p.read_text())
    prefix = f"templates/admin/modules/{module['id']}/"
    declared_admin.update(n for n in module.get("template_files", []) if n.startswith(prefix))
assert {p for p in paths if p.startswith("templates/admin/modules/")} == declared_admin
assert all((root / p).is_file() for p in declared_admin)
assert all(f"modules/feeds/{member}" in paths for member in ("module.json","rss.php","json.php"))
assert not any(p.startswith("modules/mod.") for p in paths)
assert "templates/base-minimal/blocks/sitemap.php" not in paths
assert "system/core/public-addresses.php" in paths and "system/core/output-format.php" in paths
defaults = json.loads((root / "system/core/module-defaults.json").read_text())
assert not any(k.split("/")[0] in core for k in defaults)
assert "@core/file-policy.json" in defaults
assert not core.intersection(json.loads(defaults["@core/module-state.dat"]))
for path in ("vid/file-picker.php", "vid/editor-draft.php", "vid/editor-format.php",
             "system/core/admin-views.php", "templates/admin/components/core-navigation.php",
             "system/core/file_manager/storage-settings.php", "system/core/file_manager/text-files.php",
             "system/core/file_manager/backup-settings.php", "system/core/site-editor/settings.php",
             "templates/admin/assets/core/site-editor/article-form.js",
             "templates/admin/assets/core/file_manager/choose.js", "system/core/page-tabs.php",
             "system/core/branding.php", "system/core/branding-format.php", "system/core/branding.sql",
             "templates/admin/components/branding.php", "templates/admin/assets/branding.js"):
    assert path in paths, path
for path in ("vid/iframefiles.php", "vid/include/storage.php", "vid/include/text-files.php",
             "vid/include/backups.php"):
    assert path not in paths, path
# Source-level audit of old internal deployment paths, not Git history or docs.
old = re.compile(r"(?<![A-Za-z])modules/(?:file_manager|site-editor|content-blocks|diagnostics)/|system/core/mod\.sitemap/|system/core/sitemap(?:-format)?\.php|vid/iframefiles\.php|vid/include/(?:storage|text-files|backups)\.php")
for path in sorted(paths):
    if path.startswith(("docs/", "tests/")) or Path(path).suffix not in (".php", ".dat", ".js", ".css", ".json", ".html"):
        continue
    body = (root / path).read_text(encoding="utf-8")
    assert not old.search(body), (path, old.search(body).group(0) if old.search(body) else "")
print("PASS: fixed core manifests, routes, namespace and physical layout.")
