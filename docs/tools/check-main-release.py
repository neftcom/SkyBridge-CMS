"""Check the staged release tree against the currently published main revision."""
import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import runpy
import subprocess
import sys
import zipfile


ROOT = Path(__file__).resolve().parents[2]
CHANNEL = "downloads/channel.json"


def git(*args):
    return subprocess.check_output(["git", "-C", ROOT, *args])


def require(condition, message):
    if not condition:
        raise ValueError(message)


def version_key(version):
    # The project's version format includes the historic 'b' in 0.1b.9-dev.
    match = re.fullmatch(r"(\d+)\.(\d+)(b?)\.(\d+)(-dev)?", version)
    require(match, f"Unsupported engine version format: {version}")
    major, minor, beta, patch, dev = match.groups()
    return int(major), int(minor), not bool(beta), int(patch), not bool(dev)


def check(previous, public_key=None, openssl="/usr/bin/openssl", agent_public_key=None, generation=None):
    base = git("rev-parse", "--verify", "--end-of-options", previous + "^{commit}").decode().strip()
    previous_channel = CHANNEL if git("ls-tree", "--name-only", base, CHANNEL).strip() else "docs/" + CHANNEL
    old = json.loads(git("show", f"{base}:{previous_channel}"))
    downloads = ROOT / "downloads"
    offer = json.loads((ROOT / CHANNEL).read_bytes())
    privileged=(ROOT / 'system/cli/update-agent.py').is_file()
    if privileged:
        require(public_key is not None and agent_public_key is not None and generation is not None, 'Supply separate release/agent Ed25519 public keys and trust generation')
        contract = runpy.run_path(str(ROOT / 'system/cli/update-agent-contract.py'))
        contract['verify_channel']((ROOT / CHANNEL).read_bytes(), (ROOT / (CHANNEL+'.sig')).read_bytes(), public_key, openssl)
    version = (ROOT / "VERSION").read_text().strip()
    build = int((ROOT / "system/build-id.txt").read_text())
    require(version_key(version) > version_key(old["version"]), "Increase VERSION over the release in main")
    require(build > old["build"], "Increase the build number over the release in main")
    require((offer["version"], offer["build"]) == (version, build), "Channel and source versions differ")
    name = f"SkyBridge-CMS-{version}.{build}-folder.zip"
    require(offer["file"] == name, "Channel filename does not identify this release")
    changes = offer["changes"].strip()
    require(changes and changes != old["changes"].strip(), "Write release notes for this update")
    history = (ROOT / "docs/development-history.md").read_text()
    old_history = git("show", f"{base}:docs/development-history.md").decode()
    heading = re.compile(rf"^## [^\n]*{re.escape(version)}(?![\w.-])[^\n]*\b{build}\b[^\n]*$", re.M)
    section = heading.search(history)
    require(section and not heading.search(old_history), "Add the release version and build as a new history heading")
    notes = re.split(r"^## ", history[section.end():], maxsplit=1, flags=re.M)[0]
    require(changes in notes, "Include the channel summary in this release's history entry")
    guide = (ROOT / "docs/README.md").read_text()
    require(any(version in line for line in guide.splitlines() if line.startswith("| Версия приложения |")),
            "Update the engine version in docs/README.md")
    data = (downloads / name).read_bytes()
    digest = hashlib.sha256(data).hexdigest()
    require(len(data) == offer["bytes"] and digest == offer["sha256"], "Archive size or SHA-256 differs")
    sums = (downloads / "SHA256SUMS").read_text().splitlines()
    require([line.split() for line in sums if line.split()[-1:] == [name]] == [[digest, name]], "Check SHA256SUMS")
    with zipfile.ZipFile(io.BytesIO(data)) as archive:
        manifest = json.loads(archive.read("release.json"))
        payload = archive.read("release.zip")
    require(manifest["version"] == version and manifest["zip"] == hashlib.sha256(payload).hexdigest(),
            "Invalid version or payload hash in release.json")
    with zipfile.ZipFile(io.BytesIO(payload)) as runtime:
        require(runtime.read("VERSION").decode().strip() == version and
                runtime.read("system/build-id.txt").decode().strip() == str(build),
                "Installed runtime would report a different release")
    if privileged:
        trust_tool=runpy.run_path(str(ROOT/'system/cli/update-agent-trust.py'))
        trust=trust_tool['trust_record']({'format':trust_tool['TRUST'],'generation':generation,
              'release':trust_tool['read_public'](public_key,openssl),'agent':trust_tool['read_public'](agent_public_key,openssl)})
        with zipfile.ZipFile(io.BytesIO(payload)) as runtime:
            names=runtime.namelist();require(len(names)==len(set(names)) and set(names)==set(manifest['files']),'Runtime inventory differs')
            hashes={n:hashlib.sha256(runtime.read(n)).hexdigest() for n in names}
        require(hashes==manifest['files'],'Runtime inventory does not match release manifest')
        sidecar=downloads/f'agent-upgrade.{build}.json'
        trust_tool['upgrade'](sidecar.read_bytes(),Path(str(sidecar)+'.sig').read_bytes(),trust,openssl,offer,hashes)
    print(f"OK: {version} · {build} · {name}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--previous", required=True, help="published main commit or FETCH_HEAD immediately after git fetch origin main")
    parser.add_argument("--public-key",type=Path,help="Pinned Ed25519 public key (required for protected agent releases)")
    parser.add_argument("--agent-public-key",type=Path,help="Separate privileged agent signing key")
    parser.add_argument("--trust-generation",type=int,help="Current signed trust generation")
    parser.add_argument("--openssl",default="/usr/bin/openssl")
    try:
        args=parser.parse_args()
        check(args.previous,args.public_key,args.openssl,args.agent_public_key,args.trust_generation)
    except (ValueError, KeyError, TypeError, OSError, subprocess.CalledProcessError, zipfile.BadZipFile) as error:
        sys.exit(f"Release check failed: {error}")
