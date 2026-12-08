#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prepare reviewed staged GeoTIFF windows using the existing Position importer.

Run offline as a non-root operator in a private workspace. No fetching,
new projection algorithm, DB writes, or implicit vertical datum change.
The complete receipt is written last; a failed preparation is not a package.
"""
import argparse
import hashlib
import importlib.util
import json
import math
import os
from pathlib import Path
import re
import stat
import time

from position_terrain_envelope import dataset_envelope


def canonical(obj):
    return json.dumps(obj, sort_keys=True, ensure_ascii=False,
                      separators=(',', ':'), allow_nan=False).encode('utf-8')


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def exact(obj, keys):
    if not isinstance(obj, dict) or set(obj) != set(keys.split()):
        raise ValueError('Invalid reviewed object fields')


def private_directory(path):
    if path.is_symlink() or path.resolve(strict=True) != path.absolute():
        raise ValueError('Canonical private directory required')
    mode = path.stat().st_mode
    if not stat.S_ISDIR(mode) or mode & 0o077:
        raise ValueError('Private directory required')
    return path


def private_bytes(path, limit):
    parent = private_directory(path.parent)
    if path.is_symlink() or path.resolve(strict=True) != parent / path.name:
        raise ValueError('Canonical private file required')
    with path.open('rb') as stream:
        mode = os.fstat(stream.fileno()).st_mode
        if not stat.S_ISREG(mode) or mode & 0o077:
            raise ValueError('Private regular file required')
        raw = stream.read(limit + 1)
    if len(raw) > limit:
        raise ValueError('Input size budget exceeded')
    return raw


def verified_receipt(raw, expected, now):
    if not re.fullmatch('[a-f0-9]{64}', expected) or digest(raw) != expected:
        raise ValueError('Staging receipt digest mismatch')
    r = json.loads(raw)
    exact(r, 'format state plan files downloaded reused')
    if r['format'] != 1 or r['state'] != 'verified-staged-not-installed':
        raise ValueError('Complete staged receipt required')
    plan = r['plan']
    exact(plan, 'format algorithm coverage catalogue_sha256 observation_plan_sha256 review_sha256 '
          'state requested_stations routed_stations unrouted_stations unique_source_bytes valid_until selected plan_sha256')
    body = dict(plan)
    declared = body.pop('plan_sha256')
    if (digest(canonical(body)) != declared or plan['format'] != 1
            or plan['algorithm'] != 'reviewed-dem-missing-station-plan-v1'
            or plan['coverage'] != 'reviewed-footprints-only'
            or plan['state'] not in ('planned', 'partial')
            or type(plan['valid_until']) is not int or now >= plan['valid_until']
            or not isinstance(plan['selected'], list) or not 1 <= len(plan['selected']) <= 8):
        raise ValueError('Staged plan changed, expired or incomplete')
    files = {}
    if not isinstance(r['files'], list):
        raise ValueError('Staged file inventory required')
    for f in r['files']:
        exact(f, 'sha256 bytes file')
        h = f['sha256']
        if (not isinstance(h, str) or not re.fullmatch('[a-f0-9]{64}', h)
                or h in files or f['file'] != h + '.tif'
                or type(f['bytes']) is not int or not 1 <= f['bytes'] <= 16777216):
            raise ValueError('Invalid staged file identity')
        files[h] = f
    seen = set()
    required = set()
    for s in plan['selected']:
        exact(s, 'id valid_until allow_download footprint review preparation missing_stations')
        if (not isinstance(s['id'], str) or not re.fullmatch('[a-z][a-z0-9-]{0,47}', s['id'])
                or s['id'] in seen or s['allow_download'] is not True
                or type(s['valid_until']) is not int or now >= s['valid_until']):
            raise ValueError('Invalid selected source identity or policy')
        seen.add(s['id'])
        spec = s['review']
        exact(spec, 'format kind url bytes sha256 source license attribution')
        h = spec['sha256']
        if (spec['format'] != 1 or spec['kind'] != 'terrain-geotiff'
                or h not in files or files[h]['bytes'] != spec['bytes']):
            raise ValueError('Missing reviewed raster bytes')
        required.add(h)
        exact(s['footprint'], 'south north west east')
        exact(s['preparation'], 'model_id revision source_kind vertical_reference vertical_datum '
              'tide_system registration row column rows columns target_grid')
        if s['preparation']['source_kind'] != 'dtm':
            raise ValueError('Reviewed DTM required')
    if (required != set(files) or sum(f['bytes'] for f in files.values()) != plan['unique_source_bytes']
            or plan['unique_source_bytes'] > 67108864
            or any(type(r[k]) is not int or r[k] < 0 for k in ('downloaded', 'reused'))
            or r['downloaded'] + r['reused'] != len(files)):
        raise ValueError('Staged raster inventory mismatch')
    return r, files


def footprint_inside(footprint, grid):
    south, west, dy, dx = map(float, (grid['latitude_south'], grid['longitude_west'],
                                    grid['latitude_step'], grid['longitude_step']))
    north = south + dy * (len(grid['values_m']) - 1)
    width = dx * (len(grid['values_m'][0]) - 1)
    fs, fn, fw, fe = (float(footprint[k]) for k in ('south', 'north', 'west', 'east'))
    span = (fe - fw) % 360.0
    start = (fw - west) % 360.0
    if 360.0 - start < 1e-9:
        start = 0.0
    return (all(math.isfinite(x) for x in (fs, fn, fw, fe))
            and fs < fn and 0 < span < 180
            and fs >= south - 1e-9 and fn <= north + 1e-9
            and start + span <= width + 1e-9)


def importer():
    spec = importlib.util.spec_from_file_location('position_terrain_importer',
                Path(__file__).with_name('prepare-position-terrain.py'))
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def write_private(path, raw):
    fd = os.open(path, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
    with os.fdopen(fd, 'wb') as stream:
        stream.write(raw)
    return {'file': path.name, 'bytes': len(raw), 'sha256': digest(raw)}


def prepare_receipt(receipt_path, expected, raster_dir, output, clock=time.time):
    raw = private_bytes(receipt_path, 1048576)
    receipt, files = verified_receipt(raw, expected, int(clock()))
    private_directory(raster_dir)
    private_directory(output.parent)
    # Verify every immutable raster before starting any preparation.
    for h, f in files.items():
        data = private_bytes(raster_dir / f['file'], f['bytes'])
        if len(data) != f['bytes'] or digest(data) != h:
            raise ValueError('Staged raster differs from review')
        del data
    mod = importer()
    output.mkdir(mode=0o700, exist_ok=False)
    members = []
    plan = receipt['plan']
    for s in plan['selected']:
        if int(clock()) >= plan['valid_until']:
            raise ValueError('DEM review expired during preparation')
        spec = s['review']
        p = s['preparation']
        f = raster_dir / files[spec['sha256']]['file']
        target = p['target_grid']
        if target is not None:
            if not isinstance(target, list) or len(target) != 4 or any(not isinstance(x, str) for x in target):
                raise ValueError('Invalid target grid')
            target = list(map(float, target))
        prepared = mod.prepare(f, spec['sha256'], p['model_id'], p['revision'],
            p['source_kind'], p['vertical_reference'], p['vertical_datum'], p['tide_system'],
            p['registration'], p['row'], p['column'], p['rows'], p['columns'],
            target_grid=target)
        grid = prepared['terrain']['grid']
        if not footprint_inside(s['footprint'], grid):
            raise ValueError('Reviewed footprint exceeds actual prepared raster window')
        known = sum(v is not None for line in grid['values_m'] for v in line)
        row = {'id': s['id'], 'review': spec, 'valid_until': s['valid_until'],
               'known_nodes': known, 'total_nodes': p['rows'] * p['columns'],
               'prepared': write_private(output / (s['id'] + '.prepared.json'), canonical(prepared)),
               'dataset': None}
        if known == 0:
            row['state'] = 'no-elevation-data'
        elif p['vertical_reference'] == 'orthometric':
            row['state'] = 'requires-reviewed-geoid'
        else:
            envelope = dataset_envelope(prepared, 'terrain_heights', spec['source'])
            row['dataset'] = write_private(output / (s['id'] + '.dataset.json'), envelope)
            row['state'] = 'prepared-not-installed'
        members.append(row)
    if int(clock()) >= plan['valid_until']:
        raise ValueError('DEM review expired before publication')
    out = {'format': 1, 'state': 'prepared-not-installed',
           'staging_sha256': expected, 'plan_sha256': plan['plan_sha256'],
           'catalogue_sha256': plan['catalogue_sha256'], 'valid_until': plan['valid_until'],
           'members': members}
    out['receipt'] = write_private(output / 'prepared.json', canonical(out))
    return out


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--receipt', type=Path, required=True)
    parser.add_argument('--sha256', required=True)
    parser.add_argument('--rasters', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    if hasattr(os, 'geteuid') and os.geteuid() == 0:
        parser.error('Run as an unprivileged operator in a private workspace')
    print(json.dumps(prepare_receipt(args.receipt, args.sha256, args.rasters, args.output),
                     ensure_ascii=False, indent=2))


if __name__ == '__main__':
    main()
