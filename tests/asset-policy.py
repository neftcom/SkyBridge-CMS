#!/usr/bin/env python3
"""Check only deployment assets; uploaded user media is outside this gate."""
from pathlib import Path
import json
import re
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
manifest = json.loads((root / "docs/release-manifest.json").read_text(encoding="utf-8"))
paths = [Path(row["path"]) for row in manifest["files"]
         if row["path"] != ".gitignore" and row["path"].split("/", 1)[0] not in ("docs", "tests", "downloads")]
raster = {".png", ".apng", ".jpg", ".jpeg", ".jpe", ".jfif", ".gif", ".webp", ".ico",
          ".cur", ".bmp", ".avif", ".tif", ".tiff", ".heic", ".heif", ".jxl"}
assert not [p for p in paths if p.suffix.lower() in raster], "Raster file in distribution"
icons = [p for p in paths if p.suffix.lower() == ".svg"]
for p in icons:
    raw = (root / p).read_text(encoding="utf-8")
    svg = ET.fromstring(raw)
    assert svg.tag == "{http://www.w3.org/2000/svg}svg", p
    for node in svg.iter():
        assert node.tag.split("}")[-1].lower() not in ("image", "script", "foreignobject"), p
        for key, value in node.attrib.items():
            name = key.split("}")[-1].lower()
            assert not name.startswith("on"), p
            assert name != "href" or value.startswith("#"), p
            assert not re.search(r"data:image/", value, re.I), p
for p in ("templates/base-minimal/components/icons/site.svg", "templates/base-minimal/components/icons/play.svg",
          "templates/base-minimal/components/icons/channels.svg",
          "templates/base-minimal/components/icons/avatar-neutral.svg"):
    assert Path(p) in icons, p
sprite = ET.parse(root / "templates/base-minimal/components/icons/channels.svg")
assert {symbol.get("id") for symbol in sprite.getroot()} == {"rss", "json", "telegram", "max"}
for obsolete in ("system/ai/publication-illustrations.json", "modules/site-editor/preset-picker.js",
                 "modules/newstape/cover-types.php", "modules/scientific/cover-types.php",
                 "system/admin-presets.php", "templates/admin/assets/preset-fields.js"):
    assert Path(obsolete) not in paths, obsolete
print(f"PASS: {len(icons)} vector icons, no shipped raster graphics or retired preset catalogs.")
