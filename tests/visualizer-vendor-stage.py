#!/usr/bin/env python3
"""Synthetic archive selection, hash/identity, traversal and failure tests."""
import base64
import hashlib
import io
import json
from pathlib import Path
import runpy
import tarfile
import tempfile

ROOT = Path(__file__).resolve().parents[1]
m = runpy.run_path(str(ROOT / "docs/tools/prepare-visualizer-vendors.py"))
plan = m["load_plan"]()


def fixture(directory, spec, extra=None, omit=None):
    files = {"package.json": json.dumps({"name": spec["npm"], "version": spec["version"], "license": spec["license"]}).encode(),
             "LICENSE": b"synthetic test license", "NOTICE": b"synthetic test notice",
             "README.md": b"development docs", "test/synthetic.js": b"unused"}
    for path in spec["files"]:
        files.setdefault(path, b"fixture")
    for options in spec["choose"]:
        files[options[-1]] = b"fixture"
    for prefix in spec["required"]:
        files[prefix+"required.js"] = b"fixture"
        files[prefix+"required.js.map"] = b"unused"
    for prefix in spec["exclude"]:
        files[prefix+"excluded.jpg"] = b"unused"
    if extra:
        files.update(extra)
    if omit:
        files.pop(omit, None)
    stem = m["archive_stem"](spec)
    archive = directory / (stem+".tgz")
    with tarfile.open(archive, "w:gz") as out:
        for path, data in files.items():
            entry = tarfile.TarInfo("package/"+path)
            entry.size = len(data)
            out.addfile(entry, io.BytesIO(data))
    raw = archive.read_bytes()
    spec["upstream_sha256"] = hashlib.sha256(raw).hexdigest()
    meta = {"name": spec["npm"], "version": spec["version"], "license": spec["license"],
            "dist": {"tarball": m["urls"](spec)[1], "integrity": "sha512-"+base64.b64encode(hashlib.sha512(raw).digest()).decode()}}
    (directory / (stem+".json")).write_text(json.dumps(meta))
    return archive


def reject(call):
    try:
        call()
    except (ValueError, KeyError):
        return
    raise AssertionError("Unsafe or incomplete candidate was accepted")


with tempfile.TemporaryDirectory() as work:
    work = Path(work).resolve()
    for spec in plan["packages"]:
        fixture(work, spec)
    target = work/"staged"
    receipt = m["stage"](plan, target, work)
    assert receipt["state"] == "STAGED_NOT_QUALIFIED" and not receipt["runtime_enabled"]
    assert len(receipt["packages"]) == 3
    for spec in plan["packages"]:
        root = target/"vendor"/spec["id"]
        assert (root/"library/LICENSE").is_file()
        assert not (root/"library/README.md").exists()
        assert not (root/"library/test").exists()
        assert not list((root/"library").rglob("*.map"))
        for prefix in spec["exclude"]:
            assert not (root/"library"/prefix).exists()
        assert (root/"provenance/package.json").is_file()
    reject(lambda: m["stage"](plan, target, work))
    spec = plan["packages"][0]
    archive = fixture(work, spec)
    archive.write_bytes(archive.read_bytes()+b"corruption")
    reject(lambda: m["stage"](plan, work/"bad-digest", work))
    fixture(work, spec)
    actual_pin = spec["upstream_sha256"]
    spec["upstream_sha256"] = "0"*64
    reject(lambda: m["stage"](plan, work/"bad-pin", work))
    spec["upstream_sha256"] = actual_pin
    fixture(work, spec, {"../escape.js": b"unsafe"})
    reject(lambda: m["stage"](plan, work/"bad-member", work))
    fixture(work, spec, {"license": b"duplicate"})
    reject(lambda: m["stage"](plan, work/"bad-case", work))
    fixture(work, spec, omit=spec["choose"][0][-1])
    reject(lambda: m["stage"](plan, work/"missing", work))
    assert not (work/"bad-digest").exists() and not (work/"bad-member").exists() and not (work/"bad-pin").exists()
    assert not (work/"bad-case").exists() and not (work/"missing").exists()
print("VISUALIZER_VENDOR_STAGE_FIXTURES=PASS")
