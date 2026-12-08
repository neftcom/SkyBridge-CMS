#!/usr/bin/env python3
"""Flat-update identity admission; no installed-site database or native PHP required."""
import importlib.util
from pathlib import Path
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
def load(name, file):
    spec = importlib.util.spec_from_file_location(name, file)
    obj = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(obj)
    return obj

worker = load("maintenance_fixture", ROOT / "system/cli/site-maintenance.py")
worker.packaging = load("packaging_fixture", ROOT / "system/cli/package-site.py")
def reject(path, legacy=False):
    try:
        worker.inventory(path, allow_legacy=legacy)
    except ValueError:
        return
    raise AssertionError("Invalid flat update identity accepted")

with tempfile.TemporaryDirectory() as work:
    package = Path(work) / "fixture.zip"
    def build(identity, schema=69):
        with zipfile.ZipFile(package, "w") as archive:
            for name in sorted((worker.packaging.REQUIRED - {worker.packaging.MANIFEST}) | {'system/core/db.php'}):
                data = identity if name == "VERSION" else (
                    f"<?php const CMS_DB_SCHEMA={schema};".encode() if name == "system/core/db.php" else b"fixture")
                archive.writestr(name, data)
    current = (ROOT / "VERSION").read_bytes()
    version, build_id = worker.packaging.IDENTITY["release_identity"](current)
    build(current)
    assert worker.inventory(package)[1:] == (version, build_id, 69)
    assert worker.inventory(package, allow_legacy=True)[1:] == (version, build_id, 69)
    build(b"0.1b.7-dev\n")
    reject(package)
    assert worker.inventory(package, allow_legacy=True)[1:] == ("0.1b.7-dev", None, 69)
    for raw in (b"0.2a.3-dev\n", b"0.2a.3-dev\n\n", b"0.2a.3-dev\n20261301001\n",
                b"0.2a.3-dev\n20261208000\n", b"0.2a.3-dev\n20261208001\nextra\n",
                b" 0.2a.3-dev\n20261208001\n", b"invalid\n20261208001\n"):
        build(raw)
        reject(package)
    build(current, 53)
    reject(package)
print("FLAT_UPDATE_IDENTITY=PASS checks=12")
