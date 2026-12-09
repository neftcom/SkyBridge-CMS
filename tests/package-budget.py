#!/usr/bin/env python3
"""Validate complete installation inventory independently of package size."""
import importlib.util
import sys
from pathlib import Path
sys.dont_write_bytecode = True
root = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("package_site", root / "system/cli/package-site.py")
package = importlib.util.module_from_spec(spec)
spec.loader.exec_module(package)
fake = "0" * 40
assert {f"system/locales/{name}" for name in ("ids.json","ru.txt","en.txt","de.txt","fr.txt","it.txt","be.txt")} <= package.REQUIRED
assert not any(p.startswith("system/core/locales/") for p in package.REQUIRED)
try:
    package.install_records({"system/core/locales/ru.txt": (1, fake)})
except ValueError as exc:
    assert "Obsolete shared locale directory" in str(exc)
else:
    raise AssertionError("Retired shared catalog layout accepted")
assert package.install_records({"system/core/diagnostics/locales/ru.txt": (1, fake)}) == {"system/core/diagnostics/locales/ru.txt": (1, fake)}
assert package.install_records({"index.php": (3*1024**2, fake), "tests/test.php": (99, fake), "docs/readme.md": (1, fake), "downloads/release.zip": (3*1024**2, fake)}) == {"index.php": (3*1024**2, fake)}
assert set(package.install_records({"index.php": (3*1024**2, fake), "modules/example/module.json": (1, fake), "package.json": (99, fake)})) == {"index.php", "modules/example/module.json"}
for path in ("modules/example/icon.PNG", "templates/default.jpg", "templates/favicon.ico",
             "templates/example.webp", "data/media/sample.gif"):
    try:
        package.install_records({"index.php": (1, fake), path: (1, fake)})
    except ValueError as exc:
        assert "Raster assets" in str(exc)
    else:
        raise AssertionError("Raster installation asset accepted: " + path)
assert set(package.install_records({"templates/icon.svg": (10, fake), "tests/fixture.png": (1, fake)})) == {"templates/icon.svg"}
# The complete source remains verified; the clean install has no upstream
# renderer distributions or unreviewed staged runtime.
renderer_sources = {f'vendor/{vendor}/{member}': (1, fake)
                    for vendor in ('cesiumjs','threejs','echarts')
                    for member in ('receipt.json','library/LICENSE','library/main.js','library/icon.png')}
clean_members = {'vendor/.htaccess': (1,fake), 'modules/veda/module.json': (1,fake),
                 'templates/veda/template.json': (1,fake),
                 'templates/admin/modules/veda/workspace.js': (1,fake)}
assert package.install_records(clean_members | renderer_sources) == clean_members
assert package.install_records({'vendor/jodit/es2021/jodit.min.js': (1,fake)}) == {
    'vendor/jodit/es2021/jodit.min.js': (1,fake)}
for path in ('modules/veda/assets/receipt.json','modules/veda/assets/echarts/dist/echarts.min.js',
             'vendor/spatial-renderers/assets/receipt.json','vendor/spatial-renderers/assets/echarts/dist/echarts.min.js'):
    try: package.install_records(clean_members | {path: (1,fake)})
    except ValueError as exc: assert 'Staged Veda browser assets' in str(exc)
    else: raise AssertionError('Unreviewed staged assets admitted: '+path)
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
records.append({"path":"extra.php","bytes":3*1024**2+1,"git_blob_sha1":fake})
source = package.manifest_records(json.dumps({"schema":"sps.release.manifest","version":1,"files":records}).encode())
assert "extra.php" in package.install_records(source)
# Packaging never disables the clean-install asset policy.
try:
    package.install_records(source | {"templates/icon.png": (1, fake)})
except ValueError as exc:
    assert "Raster assets" in str(exc)
else:
    raise AssertionError("Packaging admitted forbidden assets")
assert "extra.php" in package.install_records(source)
# Verify bytes and file identity even for packages larger than an ordinary installation.
import hashlib
import tempfile
import zipfile
with tempfile.TemporaryDirectory() as tmp:
    path = Path(tmp) / "boundary.zip"
    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_STORED) as z:
        z.writestr("index.php", b"")
    payload = b"x" * (3*1024**2)
    sha = hashlib.sha1(f'blob {len(payload)}\0'.encode() + payload).hexdigest()
    identity=b'0.2a.3-dev\n2026120706\n'
    identity_sha=hashlib.sha1(f'blob {len(identity)}\0'.encode()+identity).hexdigest()
    expected = {"index.php": (len(payload), sha), "VERSION": (len(identity),identity_sha)}
    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_STORED) as z:
        z.writestr("index.php", payload)
        z.writestr("VERSION",identity)
    assert package.verify_install(path, expected) == (2, len(payload)+len(identity))
    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_STORED) as z:
        z.writestr("index.php", payload[:-1]+b"y")
        z.writestr("VERSION",identity)
    try:
        package.verify_install(path, expected)
    except ValueError as exc:
        assert "Git blob SHA-1 mismatch" in str(exc)
    else:
        raise AssertionError("Changed installation bytes accepted")
print("PASS: independent source integrity, installation size measurement and SVG-only shipped graphics.")

# Installation data and migration sources are not persistent runtime files.
assert package.install_records({"index.php": (1, fake), "install/index.php": (1, fake), "install/demo/site.json": (1, fake), "install/update/manifest.json": (1, fake)}) == {"index.php": (1, fake), "install/index.php": (1, fake)}
