#!/usr/bin/env python3
"""Prepare a separate source-identical sky fixture with the pinned provider.

This is a qualification-only tree. It is not a distributable source package.
"""
import argparse
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
PIN = ROOT / 'system/core/service-blocks/astronomy/provider-pin.json'
PACKAGE = ROOT / 'system/cli/package-site.py'


def run(*args, **kwargs):
    subprocess.run(list(map(str, args)), check=True, **kwargs)


def prepare(output, provider, fetch):
    output = output.absolute()
    parent = output.parent.resolve(strict=True)
    if (parent != output.parent or output.exists() or output.is_symlink()
            or output == ROOT or output.is_relative_to(ROOT)):
        raise ValueError('Choose a new canonical test directory outside the source')
    package = runpy.run_path(str(PACKAGE))
    package['verify_tree'](ROOT, check_install=True)
    with tempfile.TemporaryDirectory(prefix='.cms-sky-test-', dir=parent) as tmp:
        work = Path(tmp).resolve()
        source = provider
        if fetch:
            pin = json.loads(PIN.read_bytes())
            source = work / 'upstream'
            source.mkdir()
            run('git', '-C', source, 'init', '-q')
            run('git', '-C', source, '-c', 'protocol.file.allow=never',
                'fetch', '--depth=1', '--no-tags', pin['repository'], pin['commit'])
            run('git', '-C', source, '-c', 'core.hooksPath=/dev/null',
                'checkout', '--detach', 'FETCH_HEAD')
            head = subprocess.check_output(['git', '-C', str(source), 'rev-parse', 'HEAD'],
                                           text=True).strip()
            if head != pin['commit']:
                raise ValueError('Fetched provider commit differs from pin')
        site = work / 'site'
        shutil.copytree(ROOT, site, ignore=lambda directory, names:
                        {'.git'} if Path(directory) == ROOT else set())
        package['verify_tree'](site, check_install=True)
        library = site / 'vendor/astronomy-php/library'
        library.parent.mkdir(parents=True, exist_ok=True)
        stage = runpy.run_path(str(ROOT / 'docs/tools/prepare-astro-provider.py'))['stage']
        stage(source, library)
        if output.exists() or output.is_symlink():
            raise ValueError('Output appeared during preparation')
        site.rename(output)
    print('SKY_QUALIFICATION_TREE_READY=' + str(output))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, required=True)
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument('--provider', type=Path)
    source.add_argument('--fetch', action='store_true')
    args = parser.parse_args()
    prepare(args.output, args.provider, args.fetch)
