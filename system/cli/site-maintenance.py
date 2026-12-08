#!/usr/bin/env python3
"""Process visual installer requests on a Linux host as the dedicated site account."""
import argparse
import ctypes
from contextlib import ExitStack
import errno
import fcntl
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import stat
import subprocess
import sys
import tempfile
import time
import zipfile


class LocalConflict(ValueError):
    def __init__(self, path):
        super().__init__("Local file conflicts with release: " + path)
        self.path = path


def digest(stream):
    return hashlib.file_digest(stream, "sha256").hexdigest()


def file_hash(path):
    with path.open("rb") as stream:
        return digest(stream)


def record(directory, name):
    path = directory / (name + ".json")
    return json.loads(path.read_bytes()) if path.exists() else {}


def save(directory, name, value):
    with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=directory, delete=False) as out:
        json.dump(value, out, ensure_ascii=False)
        out.flush()
        os.fsync(out.fileno())
    os.replace(out.name, directory / (name + ".json"))
    fd = os.open(directory, os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def lock(directory, name):
    stream = (directory / (name + ".lock")).open("a+b")
    fcntl.flock(stream, fcntl.LOCK_EX)
    return stream


def inventory(package, *, allow_legacy=False):
    with zipfile.ZipFile(package) as archive:
        members = packaging.archive_members(archive)
        if not packaging.REQUIRED - {packaging.MANIFEST} <= set(packaging.logical_inventory(members)):
            raise ValueError("Incomplete flat installation ZIP")
        if any(name.split("/")[0] in {"tests", "docs", "downloads", ".git", ".well-known", "update", "demo"}
               or re.match(r"(?:system/core/migrations|modules/[^/]+/migrations)/", name) for name in members):
            raise ValueError("Expected a flat code-only ZIP; use the verified folder bundle for migrations")
        result = {}
        for name, info in members.items():
            with archive.open(info) as reader:
                result[name] = digest(reader)
        raw = archive.read("VERSION")
        # Only registration of a verified installed baseline may read an
        # old unnumbered archive. New offers require the current identity.
        parser = packaging.IDENTITY["archived_release_identity" if allow_legacy else "release_identity"]
        version, build = parser(raw, unnumbered=True) if allow_legacy else parser(raw)
        match = re.search(rb"\bconst\s+CMS_DB_SCHEMA\s*=\s*(\d+)\s*;", archive.read("system/core/db.php"), re.M)
        if not match:
            raise ValueError("Invalid version metadata")
        if int(match[1]) < 54:
            raise ValueError("Unsupported database schema below 54")
        return result, version, build, int(match[1])


def cli(site, *args):
    env = os.environ.copy()
    env["SKYBRIDGE_MAINTENANCE_DIR"] = ""  # child runs under the worker’s exclusive site lock
    result = subprocess.run(["php", str(site / "system/cli/database-update.php"), *args],
                            cwd=site, env=env, check=True, stdout=subprocess.PIPE)
    return json.loads(result.stdout)


def exchange(a, b):
    fn = ctypes.CDLL(None, use_errno=True).renameat2
    if fn(-100, os.fsencode(a), -100, os.fsencode(b), 2) != 0:
        n = ctypes.get_errno()
        raise OSError(n, os.strerror(n))
    for parent in (a.parent, b.parent):
        fd = os.open(parent, os.O_DIRECTORY)
        try:
            os.fsync(fd)
        finally:
            os.close(fd)


def copy_verified(src, dest):
    if not stat.S_ISREG(os.lstat(src).st_mode):
        raise ValueError("Unexpected site member: " + str(src))
    shutil.copy2(src, dest)
    if file_hash(Path(src)) != file_hash(Path(dest)):
        raise ValueError("Copy verification failed")
    return dest


def validate_dirs(parent, names):
    for name in names:
        path = Path(parent) / name
        if path.is_symlink() or name == ".git":
            raise ValueError("Link or checkout in live deployment: " + str(path))
    return []


def overlay(stage, archive, old, target):
    # Mutable data and site-specific additions survive. Conflicting code edits stop the trial.
    with zipfile.ZipFile(archive) as package:
        for name in sorted(old.keys() | target.keys()):
            path = stage / name
            if name.startswith("data/") and name not in {"data/.htaccess", "data/layout.json"}:
                if path.exists() or name not in target:
                    continue
            if old.get(name) == target.get(name):
                continue
            if path.exists():
                if not path.is_file() or file_hash(path) not in {old.get(name), target.get(name)}:
                    raise LocalConflict(name)
            elif name in old and name in target:
                raise LocalConflict(name)
            if name not in target:
                path.unlink(missing_ok=True)
                continue
            missing = []
            parent = path.parent
            while not parent.exists():
                missing.append(parent)
                parent = parent.parent
            for directory in reversed(missing):
                directory.mkdir()
                if not name.startswith("data/"):
                    directory.chmod(0o755)
            path.unlink(missing_ok=True)
            with package.open(name) as src, path.open("xb") as out:
                shutil.copyfileobj(src, out)
            os.chmod(path, 0o644)
            if file_hash(path) != target[name]:
                raise ValueError("Candidate bytes differ: " + name)


def review_package(site, old, target):
    changes = {key: [] for key in ("add", "change", "remove", "conflict")}
    for name in sorted(old.keys() | target.keys()):
        if name.startswith("data/") and name not in {"data/.htaccess", "data/layout.json"}:
            continue
        if old.get(name) == target.get(name):
            continue
        kind = "add" if name not in old else "remove" if name not in target else "change"
        changes[kind].append(name)
        path = site / name
        try:
            if path.resolve() != path:
                conflict = True
            elif path.exists():
                conflict = not path.is_file() or file_hash(path) not in {old.get(name), target.get(name)}
            else:
                conflict = kind == "change"
        except (OSError, RuntimeError):
            conflict = True
        if conflict:
            changes["conflict"].append(name)
    return changes


def publish_package(command, package, checksum, site, state):
    if command == "offer" and not (site / "install/index.php").is_file():
        raise ValueError("Use the removable installer or enrolled update agent")
    if not re.fullmatch("[a-f0-9]{64}", checksum) or file_hash(package) != checksum:
        raise ValueError("Wrong package SHA-256")
    with tempfile.NamedTemporaryFile(dir=state, delete=False) as temp, package.open("rb") as source:
        shutil.copyfileobj(source, temp)
    try:
        archive = Path(temp.name)
        if file_hash(archive) != checksum:
            raise ValueError("Package changed during staging")
        files, version, build, schema = inventory(archive, allow_legacy=command == "register")
        if command == "register":
            if record(state, "baseline"):
                raise ValueError("Deployment already registered")
            for name, expected in files.items():
                if name.startswith("data/"):
                    continue
                path = site / name
                if not path.is_file() or path.resolve() != path or file_hash(path) != expected:
                    raise ValueError("Installed code differs from baseline: " + name)
            save(state, "baseline", {"sha": checksum, "files": files})
        else:
            current = record(state, "baseline")
            phase = record(state, "update").get("phase")
            if not current or current["sha"] == checksum or phase in {"switching", "reverting", "trial", "accepting"} or (state / "update-request.json").exists():
                raise ValueError("No matching update slot")
            # Install the bytes before publishing the offer. Keep the prior offer usable
            # even if metadata publication fails or the worker is interrupted.
            target = state / ("candidate-" + checksum + ".zip")
            os.replace(archive, target)
            previous = record(state, "update")
            save(state, "offer-review", {"sha": checksum, "changes": review_package(site, current["files"], files)})
            save(state, "update", {"phase": "ready", "ticket": secrets.token_hex(16),
                                    "sha": checksum, "version": version, "build": build, "schema": schema})
            old_sha = previous.get("sha", "")
            if re.fullmatch(r"[a-f0-9]{64}", old_sha) and old_sha != checksum:
                (state / ("candidate-" + old_sha + ".zip")).unlink(missing_ok=True)
    finally:
        Path(temp.name).unlink(missing_ok=True)


def import_offer(site, state):
    # The operator uploads the ZIP first and publishes its checksum last.
    # Browser requests cannot write these fixed paths or supply a digest.
    inbox = state / "incoming"
    marker = inbox / "release.sha256"
    package = inbox / "release.zip"
    if not marker.exists() or (state / "update-request.json").exists():
        return
    if record(state, "update").get("phase") in {"switching", "trial", "reverting", "accepting"}:
        return
    if marker.resolve() != marker or not marker.is_file() or marker.stat().st_size > 128:
        raise ValueError("Invalid incoming checksum file")
    checksum = marker.read_text(encoding="ascii").strip()
    if not re.fullmatch(r"[a-f0-9]{64}", checksum):
        raise ValueError("Expected the independently verified SHA-256")
    if not package.exists():
        return  # The owner may supply the approved ZIP through the visual wizard.
    if package.resolve() != package or not package.is_file():
        raise ValueError("Invalid incoming release")
    stamp = package.stat()
    identity = [stamp.st_dev, stamp.st_ino, stamp.st_size, stamp.st_mtime_ns, stamp.st_ctime_ns, marker.stat().st_mtime_ns]
    previous_error = record(state, "intake")
    if previous_error.get("sha") == checksum and previous_error.get("file") == identity:
        return
    try:
        if record(state, "baseline").get("sha") == checksum:
            save(state, "intake", {"sha": checksum, "reason": "current"})
        else:
            update = record(state, "update")
            if update.get("sha") != checksum or update.get("phase") in {"failed", "rolled_back"}:
                publish_package("offer", package, checksum, site, state)
            (state / "intake.json").unlink(missing_ok=True)
    except (OSError, ValueError, zipfile.BadZipFile, RuntimeError, EOFError) as error:
        # Keep the prior offer and authorization for a corrected upload.
        reason = "space" if isinstance(error, OSError) and error.errno == errno.ENOSPC else "intake"
        save(state, "intake", {"sha": checksum, "reason": reason, "file": identity if reason == "intake" else None})
        raise
    # Consume only the pair that was just examined.
    if marker.read_text(encoding="ascii").strip() == checksum:
        marker.unlink()



def trial(site, state, update):
    update["operation"] = "package"
    archive = state / ("candidate-" + update["sha"] + ".zip")
    if not archive.exists():
        archive = state / "candidate.zip"  # Pending offer from an earlier worker.
    if file_hash(archive) != update["sha"]:
        raise ValueError("Candidate changed")
    files, _, build, schema = inventory(archive)
    if site.stat().st_dev != state.stat().st_dev:
        raise ValueError("Live site and private staging must use the same filesystem")
    baseline = record(state, "baseline")["files"]
    conflicts = review_package(site, baseline, files)["conflict"]
    if conflicts:
        raise LocalConflict(conflicts[0])
    update["operation"] = "source_db"
    current = cli(site, "check")
    if current.get("version") != schema or schema < 54:
        raise ValueError("Database schema changes require the verified folder bundle")
    if (site / "update").exists() or (site / "update").is_symlink():
        raise ValueError("Temporary migration tree belongs to the verified folder bundle")
    update["operation"] = "copy"
    stage = Path(tempfile.mkdtemp(prefix="revision-", dir=state))
    try:
        shutil.copytree(site, stage, dirs_exist_ok=True, copy_function=copy_verified, ignore=validate_dirs)
        overlay(stage, archive, baseline, files)
        update["operation"] = "migration"
        plan = cli(stage, "plan")
        if plan.get("from") != schema or plan.get("target") != schema or plan.get("changed") is not False:
            raise ValueError("Module or core migrations require the verified folder bundle")
        cli(stage, "check")
        save(state, "candidate-inventory", {"sha": update["sha"], "files": files})
        update["operation"] = "switch"
        update.update(phase="switching", backup=stage.name, old_inode=site.stat().st_ino,
                      new_inode=stage.stat().st_ino, deadline=int(time.time()) + 900,
                      checkpoint=None)
        save(state, "update", update)
        exchange(site, stage)
    except Exception:
        if stage.stat().st_ino != update.get("old_inode"):
            shutil.rmtree(stage)
        raise


def finish_transition(site, state, update):
    stage = state / update["backup"]
    if update["phase"] == "switching":
        if site.stat().st_ino == update["old_inode"]:
            update.update(phase="failed", reason="switch")
        elif site.stat().st_ino == update["new_inode"] and stage.stat().st_ino == update["old_inode"]:
            try:
                cli(site, "check")
                update.update(phase="trial", deadline=int(time.time()) + 900)
            except Exception:
                update.update(phase="reverting", reason="active_db")
        else:
            raise ValueError("Unexpected live directory identity")
        save(state, "update", update)
    if update["phase"] == "reverting":
        if site.stat().st_ino == update["new_inode"] and stage.stat().st_ino == update["old_inode"]:
            exchange(site, stage)
        if site.stat().st_ino != update["old_inode"]:
            raise ValueError("Cannot verify previous directory identity")
        cli(site, "check")
        update["phase"] = "rolled_back"
        save(state, "update", update)


def accept_flat_code(site, state, update):
    # The flat worker cannot own migration files. Retire only the exact
    # reviewed installer; never erase an unrelated local directory.
    candidate = record(state, "candidate-inventory")
    if not re.fullmatch(r"[a-f0-9]{64}", update.get("sha", "")) or candidate.get("sha") != update["sha"]:
        raise ValueError("Candidate receipt mismatch")
    files = candidate["files"]
    expected = {name[8:]: value for name, value in files.items() if name.startswith("install/")}
    installer = site / "install"
    detached = state / ("accepted-install-" + update["sha"])
    def verify(path, partial=False):
        if path.is_symlink() or not path.is_dir():
            raise LocalConflict("install")
        seen = set()
        for entry in path.rglob("*"):
            name = entry.relative_to(path).as_posix()
            if entry.is_symlink():
                raise LocalConflict("install/" + name)
            if entry.is_dir():
                if not any(item.startswith(name + "/") for item in expected):
                    raise LocalConflict("install/" + name)
            elif not entry.is_file() or file_hash(entry) != expected.get(name):
                raise LocalConflict("install/" + name)
            else:
                seen.add(name)
        if not partial and seen != set(expected):
            raise LocalConflict("install")
    update["cleanup"] = "complete"
    try:
        if (site / "update").exists() or (site / "update").is_symlink():
            raise LocalConflict("update")
        if installer.exists() or installer.is_symlink():
            if detached.exists() or detached.is_symlink():
                raise LocalConflict("install")
            verify(installer)
            os.rename(installer, detached)
            for directory in (site, state):
                fd = os.open(directory, os.O_DIRECTORY)
                try:
                    os.fsync(fd)
                finally:
                    os.close(fd)
        if detached.exists() or detached.is_symlink():
            verify(detached, partial=True)
            shutil.rmtree(detached)
    except (OSError, ValueError):
        # Do not keep a healthy accepted site behind the maintenance gate
        # when cleanup needs a human decision. Unknown files remain intact.
        update["cleanup"] = "pending"
    save(state, "baseline", {"sha": candidate["sha"], "files": {
        name: value for name, value in files.items() if not name.startswith("install/")
    }})
    update["phase"] = "accepted"
    save(state, "update", update)


def process_update(site, state):
    u = record(state, "update")
    req = record(state, "update-request")
    phase = u.get("phase")
    if not req and phase not in {"switching", "reverting", "accepting"} and not (phase == "trial" and time.time() >= u["deadline"]):
        return
    with lock(state, "traffic"):
        if phase == "accepting":
            accept_flat_code(site, state, u)
        if phase in {"switching", "reverting"}:
            finish_transition(site, state, u)
        if req.get("ticket") == u.get("ticket") and phase == "ready" and req.get("action") == "apply":
            try:
                trial(site, state, u)
            except Exception as error:
                persisted = record(state, "update")
                u["reason"] = u.get("operation", "package")
                if isinstance(error, LocalConflict):
                    u.update(reason="conflict", conflict=error.path)
                if isinstance(error, OSError) and error.errno == errno.ENOSPC:
                    u["reason"] = "space"
                if persisted["phase"] == "switching":
                    finish_transition(site, state, persisted)
                else:
                    u["phase"] = "failed"
                    save(state, "update", u)
                (state / "update-request.json").unlink(missing_ok=True)
                raise
            finish_transition(site, state, u)
        elif phase == "trial":
            now = int(time.time())
            submitted = req.get("submitted_at", now)
            action = req.get("action") if req.get("ticket") == u["ticket"] else None
            if action == "accept" and type(submitted) is int and 0 < submitted <= now and submitted < u["deadline"]:
                u["phase"] = "accepting"
                save(state, "update", u)
                accept_flat_code(site, state, u)
            elif now >= u["deadline"] or action == "rollback":
                u.update(phase="reverting", reason="manual" if action=="rollback" else "expired")
                save(state, "update", u)
                finish_transition(site, state, u)
    (state / "update-request.json").unlink(missing_ok=True)


def process_tls(site, state, control):
    tls = record(state, "tls")
    request = record(state, "tls-request")
    if not request:
        return
    if tls.get("phase") in {"ready", "issuing"} and request.get("ticket") == tls["ticket"] and request.get("action") == "certificate":
        tls.update(phase="issuing", first_until=0)
        save(state, "tls", tls)
        # Keep the runner lock, but let the owner record a rollback or acceptance
        # while Certbot waits for an external service. No second runner may switch the site.
        fcntl.flock(control, fcntl.LOCK_UN)
        try:
            subprocess.run(["certbot", "certonly", "--webroot", "--webroot-path", str(site),
                            "--config-dir", str(state / "acme/config"), "--work-dir", str(state / "acme/work"),
                            "--logs-dir", str(state / "acme/logs"), "--non-interactive",
                            "--keep-until-expiring", "--cert-name", tls["domain"],
                            "-d", tls["domain"]], check=True, timeout=300)
            tls["phase"] = "issued"
        except (OSError, subprocess.SubprocessError) as error:
            reason = "certbot" if isinstance(error, FileNotFoundError) else "acme"
            if isinstance(error, subprocess.TimeoutExpired):
                reason = "timeout"
            tls.update(phase="failed", reason=reason)
            raise
        finally:
            fcntl.flock(control, fcntl.LOCK_EX)
            save(state, "tls", tls)
            (state / "tls-request.json").unlink(missing_ok=True)
    (state / "tls-request.json").unlink(missing_ok=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--site", required=True, type=Path)
    parser.add_argument("--state", required=True, type=Path)
    subs = parser.add_subparsers(dest="command", required=True)
    for name in ("register", "offer"):
        cmd = subs.add_parser(name)
        cmd.add_argument("zip", type=Path)
        cmd.add_argument("sha256")
    tls = subs.add_parser("enable-tls")
    tls.add_argument("domain")
    tls.add_argument("--first-http", action="store_true")
    subs.add_parser("run")
    args = parser.parse_args()
    site, state = args.site, args.state
    if os.geteuid() == 0 or site.resolve() != site or state.resolve() != state or site == state or site in state.parents or state in site.parents:
        raise ValueError("Use the dedicated site account and independent absolute paths")
    if not (site / "install/index.php").is_file() and not (args.command == "run" and (state / "baseline.json").is_file()):
        raise ValueError("Missing visual installer")
    os.umask(0o077)
    state.mkdir(mode=0o700, exist_ok=True)
    if state.stat().st_mode & 0o077:
        raise ValueError("Private state directory must have mode 0700")
    with ExitStack() as locks:
        if args.command == "run":
            runner = locks.enter_context((state / "worker.lock").open("a+b"))
            try:
                fcntl.flock(runner, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                return
        control = locks.enter_context(lock(state, "control"))
        (state / "traffic.lock").touch(exist_ok=True)
        binding = record(state, "deployment")
        if binding and binding["site"] != str(site):
            raise ValueError("State belongs to a different site")
        if not binding:
            save(state, "deployment", {"site": str(site)})
        if args.command in {"register", "offer"}:
            publish_package(args.command, args.zip, args.sha256, site, state)
        elif args.command == "enable-tls":
            domain = args.domain.lower()
            if not re.fullmatch(r"(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?", domain):
                raise ValueError("Expected a DNS host")
            if (state / "tls-request.json").exists():
                raise ValueError("Certificate request pending")
            save(state, "tls", {"domain": domain, "phase": "ready", "ticket": secrets.token_hex(16),
                                "view_until": int(time.time()) + 3600 if args.first_http else 0,
                                "first_until": int(time.time()) + 900 if args.first_http else 0})
        else:
            save(state, "worker", {"started_at": int(time.time())})
            process_update(site, state)
            process_tls(site, state, control)
            import_offer(site, state)


if __name__ == "__main__":
    sys.dont_write_bytecode = True
    spec = importlib.util.spec_from_file_location("packaging_cms", Path(__file__).with_name("package-site.py"))
    packaging = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(packaging)
    main()
