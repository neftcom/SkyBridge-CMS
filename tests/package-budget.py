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
assert package.INSTALL_LIMIT == 2_000_000
assert package.install_records({"index.php": (2_000_000, fake), "tests/test.php": (99, fake), "docs/readme.md": (1, fake)}) == {"index.php": (2_000_000, fake)}
try:
    package.install_records({"index.php": (2_000_000, fake), "modules/example/module.json": (1, fake)})
except ValueError as exc:
    assert "budget exceeded" in str(exc)
else:
    raise AssertionError("Oversized installation accepted")
print("PASS: strict 2,000,000-byte installation budget; development files excluded only by policy.")
