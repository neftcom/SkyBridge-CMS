#!/usr/bin/env python3
"""Exercise the code-only worker's package boundary and accepted cleanup without PHP or a live site."""
import importlib.util
from pathlib import Path
import tempfile
import zipfile

root = Path(__file__).resolve().parents[1]

def load(name, file):
    spec = importlib.util.spec_from_file_location(name, file)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

worker = load("worker", root / "system/cli/site-maintenance.py")
worker.packaging = load("packaging_cms", root / "system/cli/package-site.py")
checks = 0

# The operator bootstrap must accept the actual reviewed worker and reject
# changed bytes before loading them as executable Python.
managed = load("managed_code_update", root / "docs/tools/managed-code-update.py")
managed.verify_worker(root / "system/cli/site-maintenance.py")
checks += 1
with tempfile.TemporaryDirectory() as work:
    changed = Path(work) / "worker.py"
    changed.write_bytes((root / "system/cli/site-maintenance.py").read_bytes() + b"\n# tampered\n")
    try:
        managed.verify_worker(changed)
    except ValueError:
        checks += 1
    else:
        raise AssertionError("Unreviewed worker was accepted")

# The six-member folder bundle contains a temporary update tree in release.zip.
# A code-only switch must not expect those files in the live site or its
# baseline, and must refuse changed migration or shipped data inventories.
old = {"VERSION": "old", "data/layout.json": "layout",
       "update/.htaccess": "guard", "update/manifest.json": "manifest",
       "system/core/db.php": "old-db"}
target = {**old, "VERSION": "new", "system/core/db.php": "new-db"}
before, after = managed.code_inventories(old, target)
assert before == {"VERSION": "old", "system/core/db.php": "old-db"}
assert after == {"VERSION": "new", "system/core/db.php": "new-db"}
assert managed.runtime_inventory(target) == {
    "VERSION": "new", "data/layout.json": "layout", "system/core/db.php": "new-db"}
checks += 3
for path in ("update/manifest.json", "data/layout.json"):
    try:
        managed.code_inventories(old, {**target, path: "changed"})
    except ValueError:
        checks += 1
    else:
        raise AssertionError("Unsafe code-only inventory accepted: " + path)

# Full package inventories can change an extension without changing system/.
baseline = {"VERSION": "old", "system/core/db.php": "same",
            "modules/fixture/model.php": "old", "templates/fixture/page.php": "old",
            "vendor/.htaccess": "same"}
for member, root_name in (("modules/fixture/model.php", "modules"),
                          ("templates/fixture/page.php", "templates"),
                          ("vendor/example/library.js", "vendor"),
                          ("vid/index.php", "vid"),
                          ("system/core/db.php", "system")):
    candidate = {**baseline, "VERSION": "new", member: "changed"}
    changed, roots = managed.code_roots(baseline, candidate)
    assert changed == {"VERSION", member} and roots == ["VERSION", root_name]
    checks += 1
for forbidden in (".git/config", ".well-known/key", "data/private/db", "install/new.php", "unexpected/file"):
    try:
        managed.code_roots({**baseline, forbidden: "x"}, {**baseline, forbidden: "x"})
    except ValueError:
        checks += 1
    else:
        raise AssertionError("Unexpected root accepted: " + forbidden)

with tempfile.TemporaryDirectory() as work:
    package = Path(work) / "fixture.zip"
    for version, extra, allowed in (
        (54, None, True), (53, None, False), (52, None, False), (51, None, False), (50, None, False), (49, None, False), (48, None, False), (47, None, False), (46, None, False), (45, None, False), (44, None, False), (40, None, False), (39, None, False), (38, None, False),
        (54, "update/manifest.json", False),
        (54, "system/core/migrations/000040.sql", False),
        (54, "modules/ai-chat/migrations/000003.sql", False),
    ):
        entries = {name: b"fixture" for name in worker.packaging.REQUIRED}
        entries["VERSION"] = b"0.2a.2-dev\n20261208001\n"
        entries["system/core/db.php"] = f"<?php const CMS_DB_SCHEMA={version};".encode()
        if extra:
            entries[extra] = b"temporary"
        with zipfile.ZipFile(package, "w") as archive:
            for name, value in entries.items():
                archive.writestr(name, value)
        try:
            worker.inventory(package)
            accepted = True
        except ValueError:
            accepted = False
        assert accepted == allowed, (version, extra)
        checks += 1
    # The current offer path never accepts the old unnumbered format.
    with zipfile.ZipFile(package, "w") as archive:
        for name in sorted(worker.packaging.REQUIRED):
            archive.writestr(name, b"0.2a.2-dev" if name == "VERSION" else
                             b"<?php const CMS_DB_SCHEMA=54;" if name == "system/core/db.php" else b"fixture")
    try:
        worker.inventory(package)
    except ValueError:
        checks += 1
    else:
        raise AssertionError("Unnumbered current update offer accepted")

for mode in ("normal", "unknown", "resume", "symlink", "foreign-update"):
    with tempfile.TemporaryDirectory() as work:
        base = Path(work)
        site, state = base / "site", base / "private"
        site.mkdir()
        state.mkdir()
        install = site / "install"
        install.mkdir()
        (install / "index.php").write_bytes(b"fixture")
        (site / "VERSION").write_text("0.2a.2-dev\n20261208001\n")
        sha = "a" * 64
        detached = state / ("accepted-install-" + sha)
        worker.save(state, "candidate-inventory", {"sha": sha, "files": {
            "install/index.php": worker.file_hash(install / "index.php"),
            "VERSION": worker.file_hash(site / "VERSION"),
        }})
        if mode == "unknown":
            (install / "custom.txt").write_text("preserve")
        elif mode == "resume":
            install.rename(detached)
            (detached / "index.php").unlink()
        elif mode == "symlink":
            (install / "link").symlink_to(site / "VERSION")
        elif mode == "foreign-update":
            (site / "update").mkdir()
            (site / "update/local").write_text("preserve")
        worker.accept_flat_code(site, state, {"sha": sha, "phase": "accepting"})
        accepted = worker.record(state, "update")
        assert accepted["phase"] == "accepted"
        if mode in ("normal", "resume"):
            assert accepted["cleanup"] == "complete" and not install.exists() and not detached.exists()
        else:
            assert accepted["cleanup"] == "pending" and install.is_dir()
            if mode == "unknown":
                assert (install / "custom.txt").read_text() == "preserve"
            elif mode == "symlink":
                assert (install / "link").is_symlink()
            else:
                assert (site / "update/local").read_text() == "preserve"
        assert "install/index.php" not in worker.record(state, "baseline")["files"]
        assert (site / "VERSION").read_text() == "0.2a.2-dev\n20261208001\n"
        checks += 1

print(f"PASS: {checks} isolated flat-package schema/cleanup scenarios")
