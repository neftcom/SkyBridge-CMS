"""Check the staged release tree against the currently published main revision."""
import argparse
import hashlib
import io
import json
from pathlib import Path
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


# Use the same version grammar as the signed-channel consumer.
VERSION_POLICY = runpy.run_path(str(ROOT / 'docs/tools/check-source-version.py'))
version_key = VERSION_POLICY['version_key']
validate_build = VERSION_POLICY['validate_build']


def validate_publication(old, version, raw_build, offer):
    build = validate_build(raw_build)
    require(version_key(version) >= version_key(old['version']), 'VERSION must not regress relative to the published release')
    require(VERSION_POLICY['build_key'](build) > VERSION_POLICY['build_key'](old['build']), 'Increase the build number over the release in main')
    require((offer['version'], offer['build']) == (version, build), 'Channel and source versions differ')
    return build


def check(previous, public_key=None, openssl="/usr/bin/openssl", agent_public_key=None, generation=None):
    base = git("rev-parse", "--verify", "--end-of-options", previous + "^{commit}").decode().strip()
    if not git("ls-tree", base, "--", CHANNEL).strip():
        # A withdrawal removes the offer. Keep the last published version as
        # the comparison point for the next release in this branch.
        withdrawal = git("log", "-1", "--first-parent", "--diff-filter=D", "--format=%H",
                         base, "--", CHANNEL).decode().strip()
        require(withdrawal, "Previous published channel unavailable in local history")
        base = withdrawal + "^1"
    old = json.loads(git("show", f"{base}:{CHANNEL}"))
    downloads = ROOT / "downloads"
    offer = json.loads((ROOT / CHANNEL).read_bytes())
    privileged=(ROOT / 'system/cli/update-agent.py').is_file()
    if privileged:
        require(public_key is not None and agent_public_key is not None and generation is not None, 'Supply separate release/agent Ed25519 public keys and trust generation')
        contract = runpy.run_path(str(ROOT / 'system/cli/update-agent-contract.py'))
        contract['verify_channel']((ROOT / CHANNEL).read_bytes(), (ROOT / (CHANNEL+'.sig')).read_bytes(), public_key, openssl)
    read_identity = VERSION_POLICY['CONTRACT']['release_identity']
    require(not (ROOT/'system/build-id.txt').exists() and not (ROOT/'system/build-id.txt').is_symlink(), 'Obsolete split build metadata')
    version, number = read_identity((ROOT/'VERSION').read_bytes())
    build = validate_publication(old, version, str(number), offer)
    name = f"SkyBridge-CMS-{version}.{build}-folder.zip"
    require(offer["file"] == name, "Channel filename does not identify this release")
    require(isinstance(offer.get("changes"), str) and offer["changes"].strip(), "Describe the current release in the channel")
    guide = (ROOT / "docs/README.md").read_text()
    require(f"| Application version | [VERSION](../VERSION): {version} |" in guide and
            f"| Build | [VERSION](../VERSION): {build} |" in guide,
            "Update the current version and build in docs/README.md")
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
        require("system/build-id.txt" not in runtime.namelist() and read_identity(runtime.read("VERSION")) == (version,build),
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
