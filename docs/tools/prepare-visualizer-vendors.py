#!/usr/bin/env python3
"""Acquire or stage exact upstream browser assets for private review; never execute them."""
import argparse
import base64
import hashlib
import hmac
import json
from pathlib import Path, PurePosixPath
import re
import shutil
import stat
import tarfile
import tempfile
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
PLAN_PATH = Path(__file__).with_name("visualizer-vendors.json")
MAX_ARCHIVE = 256 * 1024**2
MAX_EXPANDED = 1024**3
MAX_SELECTED = 96 * 1024**2
MAX_MEMBER = 64 * 1024**2
MAX_METADATA = 2 * 1024**2
MAX_ENTRIES = 60000


def write_json(path, value):
    path.write_text(json.dumps(value, indent=2, sort_keys=True, ensure_ascii=False) + "\n", encoding="utf-8")


def load_plan():
    plan = json.loads(PLAN_PATH.read_bytes())
    if (plan["format"], plan["state"], plan["registry"]) != (1, "CANDIDATES_NOT_APPROVED", "https://registry.npmjs.org"):
        raise ValueError("Unexpected acquisition catalogue")
    if len(plan["packages"]) != 3 or len({p["id"] for p in plan["packages"]}) != 3:
        raise ValueError("Invalid candidate composition")
    for p in plan["packages"]:
        if not re.fullmatch(r"[a-z][a-z0-9-]*", p["id"]) or not re.fullmatch(r"[a-z][a-z0-9-]*", p["npm"]) or not re.fullmatch(r"\d+\.\d+\.\d+", p["version"]):
            raise ValueError("Exact package identities required")
        if not re.fullmatch(r"[a-f0-9]{64}", p.get("upstream_sha256", "")):
            raise ValueError("Exact reviewed acquisition archive pin required")
    return plan


def archive_stem(spec):
    return spec["npm"] + "-" + spec["version"]


def urls(spec):
    root = "https://registry.npmjs.org/" + spec["npm"]
    return root + "/" + spec["version"], root + "/-/" + archive_stem(spec) + ".tgz"


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        raise ValueError("Unreviewed upstream redirect refused")


def fetch(url, destination, maximum):
    # Only caller-constructed exact npm registry URLs; no script execution,
    # credentials, proxy tokens, runtime downloads or arbitrary endpoint input.
    opener = urllib.request.build_opener(NoRedirect())
    request = urllib.request.Request(url, headers={"User-Agent": "SkyBridge-vendor-review/1"})
    size = 0
    with opener.open(request, timeout=60) as response, destination.open("xb") as out:
        if response.status != 200 or response.geturl() != url:
            raise ValueError("Unexpected upstream response")
        while chunk := response.read(1024 * 1024):
            size += len(chunk)
            if size > maximum:
                raise ValueError("Upstream byte budget exhausted")
            out.write(chunk)


def regular_input(path, maximum):
    if path.resolve(strict=True) != path or not stat.S_ISREG(path.lstat().st_mode):
        raise ValueError("Non-regular input: " + str(path))
    if not 0 < path.stat().st_size <= maximum:
        raise ValueError("Input byte budget exhausted: " + str(path))
    return path


def verify_archive(spec, directory):
    stem = archive_stem(spec)
    metadata_path = regular_input(directory / (stem + ".json"), MAX_METADATA)
    archive = regular_input(directory / (stem + ".tgz"), MAX_ARCHIVE)
    metadata = json.loads(metadata_path.read_bytes())
    if (metadata.get("name"), metadata.get("version"), metadata.get("license")) != (spec["npm"], spec["version"], spec["license"]):
        raise ValueError("Upstream identity or license differs from candidate")
    dist = metadata["dist"]
    if dist["tarball"] != urls(spec)[1]:
        raise ValueError("Upstream archive URL differs")
    match = re.fullmatch(r"sha512-([A-Za-z0-9+/]+={0,2})", dist["integrity"])
    if match is None:
        raise ValueError("Registry SHA-512 SRI is required")
    with archive.open("rb") as stream:
        actual = hashlib.file_digest(stream, "sha512").digest()
    if not hmac.compare_digest(actual, base64.b64decode(match[1], validate=True)):
        raise ValueError("Archive SHA-512 does not match registry metadata")
    with archive.open("rb") as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    if not hmac.compare_digest(digest, spec["upstream_sha256"]):
        raise ValueError("Archive SHA-256 differs from the pinned acquisition")
    return archive, metadata_path, metadata, digest


def inventory(tar):
    members, seen = {}, set()
    expanded = 0
    for number, member in enumerate(tar, 1):
        if number > MAX_ENTRIES:
            raise ValueError("Archive member budget exhausted")
        name = member.name.rstrip("/") if member.isdir() else member.name
        parts = name.split("/")
        if parts == ["package"] and member.isdir():
            continue
        if (len(parts) < 2 or parts[0] != "package" or any(p in ("", ".", "..") for p in parts)
                or "\\" in name or any(ord(c) < 32 or ord(c) == 127 for c in name)
                or not (member.isdir() or member.isfile()) or member.issparse()):
            raise ValueError("Unsafe upstream archive member: " + name)
        rel = "/".join(parts[1:])
        if rel.casefold() in seen:
            raise ValueError("Case collision or duplicate member: " + rel)
        seen.add(rel.casefold())
        if member.isfile():
            expanded += member.size
            if member.size < 0 or member.size > MAX_MEMBER or expanded > MAX_EXPANDED:
                raise ValueError("Expanded archive budget exhausted")
            members[rel] = member
    return members


def selected_members(spec, members):
    selected = set(spec["files"])
    alternatives = []
    for group in spec["choose"]:
        path = next((name for name in group if name in members), None)
        if path is None:
            raise ValueError("Required browser entry missing: " + repr(group))
        alternatives.append(path)
        selected.add(path)
    for prefix in spec["required"]:
        if not any(path.startswith(prefix) for path in members):
            raise ValueError("Required runtime directory missing: " + prefix)
    for name in members:
        if (any(name.startswith(p) for p in spec["prefixes"])
                and not any(name.startswith(p) for p in spec["exclude"])
                and not name.endswith(".map")
                and not any(PurePosixPath(name).name == p for p in ("README.md", "CHANGES.md"))):
            selected.add(name)
        if name in spec["license_names"] or any(name.startswith(p) for p in spec["license_prefixes"]):
            selected.add(name)
    if not {"LICENSE", "LICENSE.md"} & selected:
        raise ValueError("Original license missing")
    if spec["license"] == "Apache-2.0" and not {"NOTICE", "NOTICE.md", "ThirdParty.json"} & selected:
        raise ValueError("Required attribution/third-party inventory missing")
    # Keep one chosen stylesheet rather than two equivalent top-level variants.
    for group, chosen in zip(spec["choose"], alternatives):
        selected.difference_update(set(group) - {chosen})
    if not selected <= members.keys() or "package.json" not in members:
        raise ValueError("Candidate runtime or upstream metadata is incomplete")
    if sum(members[p].size for p in selected) > MAX_SELECTED:
        raise ValueError("Selected runtime exceeds review budget")
    return sorted(selected)


def copy_member(tar, member, destination):
    destination.parent.mkdir(parents=True, exist_ok=True)
    stream = tar.extractfile(member)
    if stream is None:
        raise ValueError("Missing selected bytes")
    count = 0
    digest = hashlib.sha256()
    with stream, destination.open("xb") as out:
        while chunk := stream.read(1024 * 1024):
            count += len(chunk)
            if count > member.size:
                raise ValueError("Unexpected selected member length")
            out.write(chunk)
            digest.update(chunk)
    if count != member.size:
        raise ValueError("Truncated selected member")
    return {"bytes": count, "sha256": digest.hexdigest()}


def stage_one(spec, directory, output):
    archive, metadata_path, metadata, archive_sha = verify_archive(spec, directory)
    library = output / "library"
    provenance = output / "provenance"
    library.mkdir(parents=True, mode=0o700)
    provenance.mkdir(mode=0o700)
    with tarfile.open(archive, "r:gz") as tar:
        members = inventory(tar)
        paths = selected_members(spec, members)
        original = provenance / "package.json"
        copy_member(tar, members["package.json"], original)
        package = json.loads(regular_input(original, MAX_METADATA).read_bytes())
        if (package.get("name"), package.get("version"), package.get("license")) != (spec["npm"], spec["version"], spec["license"]):
            raise ValueError("Archive manifest identity differs")
        rows = []
        for path in paths:
            record = copy_member(tar, members[path], library.joinpath(*path.split("/")))
            rows.append({"path": "library/" + path, **record})
    shutil.copyfile(metadata_path, provenance / "registry.json")
    # The upstream package metadata declares dependencies, not a complete
    # inventory of bundled transitive components. Do not claim a verified SBOM.
    for p in sorted(provenance.iterdir()):
        raw = p.read_bytes()
        rows.append({"path": "provenance/" + p.name, "bytes": len(raw), "sha256": hashlib.sha256(raw).hexdigest()})
    receipt = {"format": 1, "state": "STAGED_NOT_QUALIFIED",
               "id": spec["id"], "name": spec["npm"], "version": spec["version"],
               "license": spec["license"], "upstream_url": urls(spec)[1],
               "upstream_sha256": archive_sha, "registry_integrity": metadata["dist"]["integrity"],
               "registry_integrity_verified": True, "independent_upstream_signature_verified": False,
               "sbom_status": "REVIEW_REQUIRED", "runtime_enabled": False,
               "library_bytes": sum(row["bytes"] for row in rows if row["path"].startswith("library/")),
               "files": sorted(rows, key=lambda row: row["path"])}
    write_json(output / "receipt.json", receipt)
    return {k: receipt[k] for k in ("id", "version", "library_bytes", "upstream_sha256")}


def stage(plan, destination, directory=None):
    target = destination.absolute()
    parent = target.parent.resolve(strict=True)
    if (target.parent != parent or target.exists() or target.is_symlink()
            or target == ROOT or target.is_relative_to(ROOT)):
        raise ValueError("Choose a new canonical private review directory outside the checkout")
    if directory is not None:
        directory = directory.resolve(strict=True)
        if not directory.is_dir():
            raise ValueError("Expected archive and metadata directory")
    with tempfile.TemporaryDirectory(prefix=".visualizer-review-", dir=parent) as work:
        work = Path(work)
        source = directory if directory is not None else work / "upstream"
        if directory is None:
            source.mkdir(mode=0o700)
            for spec in plan["packages"]:
                meta_url, archive_url = urls(spec)
                stem = archive_stem(spec)
                fetch(meta_url, source / (stem + ".json"), MAX_METADATA)
                fetch(archive_url, source / (stem + ".tgz"), MAX_ARCHIVE)
        candidate = work / "candidate"
        candidate.mkdir(mode=0o700)
        rows = []
        for spec in plan["packages"]:
            rows.append(stage_one(spec, source, candidate / "vendor" / spec["id"]))
        write_json(candidate / "receipt.json", {
            "format": 1, "state": "STAGED_NOT_QUALIFIED", "packages": rows,
            "library_bytes": sum(row["library_bytes"] for row in rows),
            "runtime_enabled": False, "licenses_and_sbom": "REVIEW_REQUIRED",
            "source_size_exception": "APPROVED_ORIGINAL_BYTES_ONLY", "native_browser_acceptance": "NOT_RUN"})
        if target.exists() or target.is_symlink():
            raise ValueError("Destination appeared during staging")
        candidate.rename(target)
    return json.loads((target / "receipt.json").read_bytes())


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument("--acquire", action="store_true", help="Explicit development-only registry download")
    source.add_argument("--input", type=Path, help="Local exact npm archive and registry JSON pairs")
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    try:
        print(json.dumps(stage(load_plan(), args.output, args.input), indent=2))
    except (OSError, ValueError, KeyError, TypeError, tarfile.TarError) as exc:
        parser.exit(1, "VENDOR_STAGE_BLOCKED: " + str(exc) + "\n")


if __name__ == "__main__":
    main()
