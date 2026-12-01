#!/usr/bin/env python3
"""Check the current source license and exact imported byte identities."""
import hashlib
import gzip
import runpy
import json
import re
from pathlib import Path
root = Path(__file__).resolve().parents[1]
audit = json.loads((root / "docs/license-audit.json").read_text())
manifest = json.loads((root / "docs/release-manifest.json").read_text())
original = set(audit["import_blob_sha1"])
packable = runpy.run_path(str(root / "system/cli/package-site.py"))["locale_packable"]
assert len(original) > 0
assert audit["release_status"] == "MIT_CURRENT_SOURCE_TECHNICAL_REWRITE"
assert not (root / "LICENSE-My-Engine.txt").exists()
assert audit["schema"] == "cms.provenance-audit" and audit["version"] == 2
review = audit["source_review"]
assert review["import_path_count"] == 129
evidence = review["import_paths_evidence"]
assert evidence["path"] == "docs/license-audit.json" and evidence["field"] == "source_review.import_paths"
for key in ("commit", "git_blob_sha1"):
    assert re.fullmatch(r"[a-f0-9]{40}", evidence[key]), key
assert re.fullmatch(r"[a-f0-9]{64}", evidence["sha256"])
assert len(original) == 893 and len(audit["original_path_candidates"]) == 24
for name in ("LICENSE-MIT.txt", "NOTICE.md"):
    assert (root / name).is_file(), name
count = 0
for row in manifest["files"]:
    path = row["path"]
    if path.startswith(("docs/", "tests/", "downloads/")) or row["bytes"] == 0:
        continue
    raw = (root / path).read_bytes()
    blob = hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest()
    assert blob == row["git_blob_sha1"], path
    assert blob not in original, ("Exact imported content", path)
    if path.endswith('.gz') and packable(path[:-3]):
        data = gzip.decompress(raw)
        decoded_blob = hashlib.sha1(f'blob {len(data)}\0'.encode('ascii')+data).hexdigest()
        assert decoded_blob not in original, ('Exact imported decoded catalog', path)
    if Path(path).suffix in (".php", ".dat"):
        assert not re.search(rb"\bcipherPass\s*\(", raw), ("Retired password helper", path)
    count += 1
print(f"PASS: {count} deployment blobs checked; exact historical matches absent; technical source review recorded (not a legal certification).")
