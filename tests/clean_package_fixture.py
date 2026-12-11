"""Unpack the specified clean-install ZIP into a new disposable test directory."""
import hashlib
from pathlib import Path
import runpy
import shutil
import zipfile


def unpack(archive, expected_sha256, target):
    package = runpy.run_path(str(Path(__file__).resolve().parents[1] / 'system/cli/package-site.py'))
    with archive.open('rb') as stream:
        if hashlib.file_digest(stream, 'sha256').hexdigest() != expected_sha256:
            raise ValueError('Clean ZIP SHA-256 mismatch')
        stream.seek(0)
        with zipfile.ZipFile(stream) as z:
            members = package['archive_members'](z)
            if not {'install/index.php', 'system/cli/init-site.php', 'VERSION'} <= members.keys():
                raise ValueError('Expected a complete clean installation')
            target.mkdir(mode=0o700)
            for name, info in members.items():
                dest = target / name
                dest.parent.mkdir(parents=True, exist_ok=True)
                with z.open(info) as inp, dest.open('xb') as out:
                    shutil.copyfileobj(inp, out)
