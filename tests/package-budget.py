#!/usr/bin/env python3
"""The runtime package budget applies to the actual unpacked install files."""
import importlib.util
import sys
from pathlib import Path
sys.dont_write_bytecode = True
root = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("package_site", root / "system/cli/package-site.py")
package = importlib.util.module_from_spec(spec)
spec.loader.exec_module(package)
fake = "0" * 40
assert package.INSTALL_LIMIT == 2_097_152
assert {f"system/locales/{name}" for name in ("ids.json","ru.txt","en.txt","de.txt","fr.txt","it.txt","be.txt")} <= package.REQUIRED
assert not any(p.startswith("system/core/locales/") for p in package.REQUIRED)
try:
    package.install_records({"system/core/locales/ru.txt": (1, fake)}, enforce_budget=False)
except ValueError as exc:
    assert "Obsolete shared locale directory" in str(exc)
else:
    raise AssertionError("Retired shared catalog layout accepted")
assert package.install_records({"system/core/diagnostics/locales/ru.txt": (1, fake)}) == {"system/core/diagnostics/locales/ru.txt": (1, fake)}
assert package.install_records({"index.php": (2_097_152, fake), "tests/test.php": (99, fake), "docs/readme.md": (1, fake), "downloads/release.zip": (2_097_152, fake)}) == {"index.php": (2_097_152, fake)}
try:
    package.install_records({"index.php": (2_097_152, fake), "modules/example/module.json": (1, fake)})
except ValueError as exc:
    assert "budget exceeded" in str(exc)
else:
    raise AssertionError("Oversized installation accepted")
for path in ("modules/example/icon.PNG", "templates/default.jpg", "templates/favicon.ico",
             "templates/example.webp", "data/media/sample.gif"):
    try:
        package.install_records({"index.php": (1, fake), path: (1, fake)})
    except ValueError as exc:
        assert "Raster assets" in str(exc)
    else:
        raise AssertionError("Raster installation asset accepted: " + path)
assert set(package.install_records({"templates/icon.svg": (10, fake), "tests/fixture.png": (1, fake)})) == {"templates/icon.svg"}
# Physical compression cannot remove or duplicate a logical catalog.
import json
from copy import deepcopy
base = [{'path':p,'bytes':1,'git_blob_sha1':fake} for p in sorted(package.REQUIRED)]
packed = deepcopy(base)
for record in packed:
    if package.locale_packable(record['path']): record['path'] += '.gz'
make_manifest = lambda records: json.dumps({'schema':'sps.release.manifest','version':1,'files':records}).encode()
assert set(package.logical_inventory(package.manifest_records(make_manifest(packed)))) == package.REQUIRED
for invalid in [packed+[next(r for r in base if r['path']=='system/locales/en.txt')],
                [r for r in packed if r['path']!='system/locales/en.txt.gz']]:
    try: package.manifest_records(make_manifest(invalid))
    except ValueError: pass
    else: raise AssertionError('Ambiguous or missing logical dictionary accepted')
assert not package.locale_packable('templates/base-minimal/locales/en.txt')
records = [{"path": p, "bytes": 1, "git_blob_sha1": fake} for p in sorted(package.REQUIRED)]
records.append({"path":"extra.php","bytes":2_097_153,"git_blob_sha1":fake})
source = package.manifest_records(json.dumps({"schema":"sps.release.manifest","version":1,"files":records}).encode())
assert "extra.php" in package.install_records(source,enforce_budget=False)
# Development packaging never disables the clean-install asset policy.
try:
    package.install_records(source | {"templates/icon.png": (1, fake)}, enforce_budget=False)
except ValueError as exc:
    assert "Raster assets" in str(exc)
else:
    raise AssertionError("Development packaging admitted forbidden assets")
try:
    package.install_records(source)
except ValueError as exc:
    assert "budget exceeded" in str(exc)
else:
    raise AssertionError("Oversized source was accepted as an installation")
# The two limits are independent: ZIP headers can make even an otherwise
# acceptable unpacked payload exceed the budget.
import hashlib
import tempfile
import zipfile
with tempfile.TemporaryDirectory() as tmp:
    path = Path(tmp) / "boundary.zip"
    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_STORED) as z:
        z.writestr("index.php", b"")
    payload = b"x" * (package.INSTALL_LIMIT - path.stat().st_size)
    sha = hashlib.sha1(f"blob {len(payload)}\0".encode() + payload).hexdigest()
    expected = {"index.php": (len(payload), sha)}
    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_STORED) as z:
        z.writestr("index.php", payload)
    assert path.stat().st_size == package.INSTALL_LIMIT
    assert package.verify_install(path, expected) == (1, len(payload))
    with zipfile.ZipFile(path, "a") as z:
        z.comment = b"x"
    assert path.stat().st_size == package.INSTALL_LIMIT + 1
    try:
        package.verify_install(path, expected)
    except ValueError as exc:
        assert "ZIP exceeds 2097152 bytes" in str(exc)
    else:
        raise AssertionError("Oversized ZIP accepted")
print("PASS: independent source integrity, exact 2 MiB unpacked and ZIP boundaries, and SVG-only shipped graphics.")
