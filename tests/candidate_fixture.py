"""Read a reviewed test folder without publishing an archive in downloads."""
import hashlib
import json
import os
from pathlib import Path
import subprocess

ARCHIVE_REVISION = '2d31dad0133de5f2d89d1b4c66f0f27ad4196796'


def candidate_fixture(root, work):
    active = root/'downloads/candidate.json'
    if active.is_file():
        offer = json.loads(active.read_bytes())
        archive = active.parent/offer['file']
    else:
        offer = json.loads((root/'docs/retired-folder-baseline.json').read_bytes())['offer']
        override = os.environ.get('CMS_TEST_RETIRED_FOLDER')
        if override:
            archive = Path(override)
        else:
            archive = work/offer['file']
            with archive.open('xb') as stream:
                subprocess.run(['git','-C',root,'show',ARCHIVE_REVISION+':downloads/'+offer['file']],
                               stdout=stream,check=True)
    with archive.open('rb') as stream:
        if archive.stat().st_size != offer['bytes'] or hashlib.file_digest(stream,'sha256').hexdigest() != offer['sha256']:
            raise ValueError('Historical test folder differs from the reviewed package')
    return offer, archive
