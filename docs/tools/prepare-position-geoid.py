#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prepare a bounded Position geoid input tile from a reviewed local NGA grid.

Offline operator/development tool; rasterio/GDAL is not a CMS runtime dependency.
The independently trusted SHA-256 must come from the deployment review, not
from an untrusted file's own metadata. No network, runtime installation or
implicit trust in a model name. Output is a JSON receipt and API input skeleton.
"""
import argparse
import hashlib
import json
import math
from pathlib import Path
import re
import subprocess


def digest_file(path):
    if not path.is_file() or path.stat().st_size > 512 * 1024 * 1024:
        raise ValueError('Expected a bounded local raster file')
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def text(value):
    if not math.isfinite(value):
        raise ValueError('Nonfinite coordinate or undulation')
    return format(0.0 if value == 0 else value, '.17g')


def read_catalog(root):
    output = subprocess.check_output([
        'php', '-r', 'require "system/core/api.php"; echo json_encode(cms_core_api_call("block.position.reference_catalog",[],null,1),JSON_THROW_ON_ERROR);'
    ], cwd=root, text=True)
    return json.loads(output)['geoids']


def prepare(path, expected, model, south_row, west_column, rows, columns):
    import numpy as np
    import rasterio
    from rasterio.windows import Window
    path = path.resolve(strict=True)
    if not re.fullmatch(r'[0-9a-f]{64}', expected) or digest_file(path) != expected:
        raise ValueError('Grid SHA-256 mismatch; trusted review required')
    if not (2 <= rows <= 256 and 2 <= columns <= 256 and rows * columns <= 16384):
        raise ValueError('Tile exceeds Position grid limits')
    spacing = float(model['spacing_arcminutes']) / 60
    nx = round(360 / spacing)
    ny = round(180 / spacing) + 1
    if not (0 <= south_row <= ny - rows and 0 <= west_column < nx):
        raise ValueError('Tile index outside global raster')
    with rasterio.Env(GDAL_DISABLE_READDIR_ON_OPEN='EMPTY_DIR', GDAL_PAM_ENABLED='NO', PROJ_NETWORK='OFF'):
        with rasterio.open(path, driver={'.tif': 'GTiff', '.tiff': 'GTiff', '.gtx': 'GTX'}[path.suffix.lower()]) as ds:
            a = ds.transform
            x0, y0 = ds.xy(0, 0)
            if (ds.count != 1 or ds.width not in (nx, nx + 1) or ds.height != ny
                    or ds.crs is None or ds.crs.to_epsg() != 4326
                    or abs(a.a - spacing) > 1e-10 or abs(a.e + spacing) > 1e-10
                    or a.b != 0 or a.d != 0 or abs(y0 - 90) > 1e-8
                    or min(abs(x0), abs(x0 + 180)) > 1e-8):
                raise ValueError('Not the expected WGS84 global point-grid layout')
            if ds.width == nx + 1:
                left = ds.read(1, window=Window(0, 0, 1, ny), masked=True)
                right = ds.read(1, window=Window(nx, 0, 1, ny), masked=True)
                if (not np.array_equal(np.ma.getmaskarray(left), np.ma.getmaskarray(right))
                        or not np.array_equal(left.compressed(), right.compressed())):
                    raise ValueError('Duplicate seam column disagrees')
            start = ny - south_row - rows
            first = min(columns, nx - west_column)
            blocks = [ds.read(1, window=Window(west_column, start, first, rows), masked=True)]
            if first < columns:
                blocks.append(ds.read(1, window=Window(0, start, columns - first, rows), masked=True))
            data = np.ma.concatenate(blocks, axis=1)[::-1]
            scale, offset = ds.scales[0], ds.offsets[0]
            if not math.isfinite(scale) or scale == 0 or not math.isfinite(offset):
                raise ValueError('Invalid raster value scaling')
            values = []
            for i, row in enumerate(data):
                line = []
                for v in row:
                    if np.ma.is_masked(v):
                        line.append(None)
                    else:
                        value = float(v) * scale + offset
                        if not math.isfinite(value) or abs(value) > 1000:
                            raise ValueError('Invalid geoid undulation')
                        line.append(text(value))
                if south_row + i in (0, ny - 1) and any(v != line[0] for v in line):
                    raise ValueError('Inconsistent polar row')
                values.append(line)
            grid = {'latitude_south': text(-90 + south_row * spacing),
                    'longitude_west': text((x0 + west_column * spacing + 180) % 360 - 180),
                    'latitude_step': text(spacing), 'longitude_step': text(spacing),
                    'periodic_longitude': False, 'values_m': values}
            driver = ds.driver
    if digest_file(path) != expected:
        raise ValueError('Grid changed during preparation')
    payload = {'model_id': model['id'], 'revision': 'sha256:' + expected,
               'horizontal_frame': model['horizontal_crs'], 'vertical_datum': model['vertical_crs'],
               'tide_system': 'tide_free', 'grid': grid}
    encoded = json.dumps(payload, ensure_ascii=False, sort_keys=True, separators=(',', ':')).encode()
    return {'receipt': {'source_sha256': expected, 'source_bytes': path.stat().st_size,
                        'source_driver': driver, 'catalog_source_url': model['source_url'],
                        'tile_sha256': hashlib.sha256(encoded).hexdigest(),
                        'south_row': south_row, 'west_column': west_column,
                        'rows': rows, 'columns': columns,
                        'interpolation': 'position-bilinear-v1'}, 'input': payload}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--model', required=True)
    parser.add_argument('--file', type=Path, required=True)
    parser.add_argument('--sha256', required=True)
    parser.add_argument('--south-row', type=int, required=True)
    parser.add_argument('--west-column', type=int, required=True)
    parser.add_argument('--rows', type=int, required=True)
    parser.add_argument('--columns', type=int, required=True)
    parser.add_argument('--dataset-output', type=Path)
    parser.add_argument('--source-label', help='Independently reviewed origin of the actual local bytes')
    args = parser.parse_args()
    if args.dataset_output and not args.source_label:
        parser.error('--dataset-output requires --source-label')
    root = Path(__file__).resolve().parents[2]
    models = {m['id']: m for m in read_catalog(root)}
    if args.model not in models:
        parser.error('Model is not in the current Position catalogue')
    prepared = prepare(args.file, args.sha256, models[args.model], args.south_row,
                       args.west_column, args.rows, args.columns)
    if args.dataset_output:
        grid = prepared['input']['grid']
        # One valid or no-data node is sufficient to exercise the full grid
        # validator. The receipt is not a scientific accuracy certification.
        envelope = {'format': 1, 'operation': 'block.position.geoid_heights', 'version': 1,
                    'provenance': {'source': args.source_label, 'sha256': args.sha256},
                    'data': prepared['input'],
                    'probe': {'direction': 'sample', 'points': [
                        {'latitude': grid['latitude_south'], 'longitude': grid['longitude_west'], 'height_m': None}]}}
        raw = json.dumps(envelope, ensure_ascii=False, sort_keys=True, separators=(',', ':')).encode('utf-8')
        if len(raw) > 2097152:
            raise ValueError('Dataset exceeds core envelope size')
        with args.dataset_output.open('xb') as f:
            f.write(raw)
        prepared['receipt']['dataset_sha256'] = hashlib.sha256(raw).hexdigest()
    print(json.dumps(prepared, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    main()
