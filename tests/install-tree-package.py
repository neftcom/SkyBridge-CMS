#!/usr/bin/env python3
"""Build and verify a real disposable installation ZIP from the exact clean tree."""
import argparse
import importlib.util
from pathlib import Path
import sys
import tempfile
import zipfile
sys.dont_write_bytecode = True

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--development", action="store_true")
args = parser.parse_args()
spec = importlib.util.spec_from_file_location("package", root / "system/cli/package-site.py")
package = importlib.util.module_from_spec(spec)
spec.loader.exec_module(package)
package.verify_tree(root)
raw = (root / package.MANIFEST).read_bytes()
expected = package.manifest_records(raw)
with tempfile.TemporaryDirectory(prefix="cms-install-test-") as temp:
    source, install = (Path(temp) / name for name in ("source.zip", "install.zip"))
    with zipfile.ZipFile(source, "w", compression=zipfile.ZIP_DEFLATED) as z:
        for path in sorted(expected):
            z.write(root / path, path)
        z.writestr(package.MANIFEST, raw)
    with zipfile.ZipFile(install, "w", compression=zipfile.ZIP_DEFLATED) as z:
        verified, _ = package.verified_zip(source, z, install=True, enforce_budget=not args.development)
    count, unpacked = package.verify_install(install, verified, enforce_budget=not args.development)
    zipped = install.stat().st_size
    label = "PASS DEVELOPMENT (NOT A RELEASE)" if args.development else "PASS"
    print(f"{label}: actual installation {count} files, unpacked={unpacked}, ZIP={zipped}, limit={package.INSTALL_LIMIT} bytes each")
