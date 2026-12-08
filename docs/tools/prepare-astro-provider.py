#!/usr/bin/env python3
"""Stage a pinned ephemeris candidate for offline inspection, not deployment."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import stat
import tempfile

ROOT = Path(__file__).resolve().parents[2]
PIN = json.loads((ROOT / "system/core/service-blocks/astronomy/provider-pin.json").read_text(encoding="utf-8"))


def stage(source, destination):
    source = source.resolve(strict=True)
    destination = destination.absolute()
    parent = destination.parent.resolve(strict=True)
    if destination.exists() or destination.is_symlink() or destination.parent != parent:
        raise ValueError("Use a new canonical output directory")
    if destination.is_relative_to(ROOT):
        raise ValueError("Keep the candidate outside the private source checkout")
    with tempfile.TemporaryDirectory(prefix=".astro-review-", dir=parent) as work:
        candidate = Path(work) / "library"
        candidate.mkdir(mode=0o700)
        seen = set()
        for row in PIN["files"]:
            name = row["path"]
            parts = name.split("/")
            if name in seen or any(p in ("", ".", "..") for p in parts) or "\\" in name:
                raise ValueError("Invalid pin member")
            seen.add(name)
            path = source.joinpath(*parts)
            if path.resolve(strict=True) != path or not stat.S_ISREG(path.lstat().st_mode):
                raise ValueError("Unsafe member: " + name)
            raw = path.read_bytes()
            git_hash = hashlib.sha1(f"blob {len(raw)}\0".encode() + raw).hexdigest()
            if len(raw) != row["bytes"] or git_hash != row["git_blob_sha1"]:
                raise ValueError("Source differs from pin: " + name)
            out = candidate.joinpath(*parts)
            out.parent.mkdir(parents=True, exist_ok=True)
            out.write_bytes(raw)
        if destination.exists() or destination.is_symlink():
            raise ValueError("Destination appeared during staging")
        candidate.rename(destination)
    print(f"ASTRO_CANDIDATE_STAGED={len(seen)}")
    print("Source identity verified; license/precision/runtime acceptance NOT granted.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source_checkout", type=Path)
    parser.add_argument("new_review_directory", type=Path)
    args = parser.parse_args()
    stage(args.source_checkout, args.new_review_directory)
