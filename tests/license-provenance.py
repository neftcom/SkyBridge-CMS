#!/usr/bin/env python3
"""Check exact imported byte identities and preserve unresolved legal notices."""
import hashlib
import json
import re
from pathlib import Path
root = Path(__file__).resolve().parents[1]
audit = json.loads((root / "docs/license-audit.json").read_text())
manifest = json.loads((root / "docs/release-manifest.json").read_text())
original = set(audit["import_blob_sha1"])
assert len(original) > 0
assert audit["release_status"] == "MIT_ONLY_NOT_APPROVED"
for name in ("LICENSE-MIT.txt", "LICENSE-My-Engine.txt", "NOTICE.md"):
    assert (root / name).is_file(), name
count = 0
for row in manifest["files"]:
    path = row["path"]
    if path.startswith(("docs/", "tests/")) or row["bytes"] == 0:
        continue
    raw = (root / path).read_bytes()
    blob = hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest()
    assert blob == row["git_blob_sha1"], path
    assert blob not in original, ("Exact imported content", path)
    if Path(path).suffix in (".php", ".dat"):
        assert not re.search(rb"\bcipherPass\s*\(", raw), ("Retired password helper", path)
    count += 1
print(f"PASS: {count} deployment blobs checked; exact historical matches absent; MIT-only rights review remains open.")
