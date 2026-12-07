#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prepare a reviewed local GeoTIFF window for the Position terrain contract.

Offline preparation only. Bounded WGS84/UTM horizontal reprojection is
explicit; no download or vertical datum inference. Rasterio/GDAL is not
a CMS runtime dependency.
"""
import argparse
import hashlib
import json
import math
from pathlib import Path
import re
from position_terrain_envelope import DATASET_OPERATIONS, dataset_envelope, number


def digest_file(path):
    if not path.is_file() or path.stat().st_size > 512 * 1024 * 1024:
        raise ValueError('Expected a bounded local raster file')
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def height_value(v, scale, offset, vertical_reference):
    h = float(v) * scale + offset
    if not math.isfinite(h) or not (-10000 if vertical_reference == 'ellipsoidal' else -12000) <= h <= 12000:
        raise ValueError('Height outside Position domain')
    return h


def projected_grid(ds, target_grid, rows, columns, vertical_reference):
    """Bilinear samples at WGS84 nodes; missing positive-weight corners stay missing."""
    import numpy as np
    from rasterio.windows import Window
    from rasterio.warp import transform

    epsg = ds.crs.to_epsg()
    if epsg is None or not (32601 <= epsg <= 32660 or 32701 <= epsg <= 32760):
        raise ValueError('Require a WGS84 UTM source CRS for explicit reprojection')
    south, west, dy, dx = target_grid
    north = south + dy * (rows - 1)
    east = west + dx * (columns - 1)
    zone = epsg % 100
    zone_west = -180 + 6 * (zone - 1)
    if (not all(math.isfinite(v) for v in target_grid)
            or not 1e-9 <= dy <= 180 or not 1e-9 <= dx <= 360
            or not zone_west <= west < east <= zone_west + 6
            or not (-80 <= south < north <= 0 if epsg >= 32701 else 0 <= south < north <= 84)):
        raise ValueError('Target grid outside nominal UTM zone or hemisphere')
    lons = [west + j * dx for i in range(rows) for j in range(columns)]
    lats = [south + i * dy for i in range(rows) for j in range(columns)]
    xs, ys = transform('EPSG:4326', ds.crs, lons, lats)
    inv = ~ds.transform
    supports = []
    min_i, min_j, max_i, max_j = ds.height, ds.width, -1, -1
    for x, y in zip(xs, ys):
        if not math.isfinite(x) or not math.isfinite(y):
            raise ValueError('Nonfinite projected coordinate')
        c, r = inv * (x, y)
        c, r = c - .5, r - .5
        # Snap only numerical residue near source sample centres.
        if abs(c - round(c)) < 1e-9:
            c = round(c)
        if abs(r - round(r)) < 1e-9:
            r = round(r)
        j, i = math.floor(c), math.floor(r)
        u, v = c - j, r - i
        corners = [(i, j, (1-u)*(1-v)), (i, j+1, u*(1-v)),
                   (i+1, j, (1-u)*v), (i+1, j+1, u*v)]
        corners = [(a, b, w) for a, b, w in corners if w > 0]
        if any(not (0 <= a < ds.height and 0 <= b < ds.width) for a, b, w in corners):
            supports.append(None)
            continue
        supports.append(corners)
        min_i = min(min_i, *(a for a, b, w in corners))
        max_i = max(max_i, *(a for a, b, w in corners))
        min_j = min(min_j, *(b for a, b, w in corners))
        max_j = max(max_j, *(b for a, b, w in corners))
    scale, offset = ds.scales[0], ds.offsets[0]
    if not math.isfinite(scale) or scale == 0 or not math.isfinite(offset):
        raise ValueError('Invalid raster value scaling')
    values = []
    if max_i < 0:
        values = [None] * (rows * columns)
    else:
        height, width = max_i-min_i+1, max_j-min_j+1
        if height * width > 4194304:
            raise ValueError('Projected source window exceeds preparation budget')
        data = ds.read(1, window=Window(min_j, min_i, width, height), masked=True)
        for corners in supports:
            if corners is None:
                values.append(None)
                continue
            terms = [(data[a-min_i, b-min_j], w) for a, b, w in corners]
            if any(np.ma.is_masked(v) for v, w in terms):
                values.append(None)
                continue
            h = math.fsum(height_value(v, scale, offset, vertical_reference)*w for v, w in terms)
            values.append(number(h))
    return {'latitude_south': number(south), 'longitude_west': number(west),
            'latitude_step': number(dy), 'longitude_step': number(dx),
            'periodic_longitude': False, 'values_m': [values[i:i+columns]
                for i in range(0, len(values), columns)]}


def prepare(path, expected, model_id, revision, source_kind, vertical_reference,
            vertical_datum, tide_system, registration, row, column, rows, columns,
            vertical_accuracy=None, target_grid=None):
    import numpy as np
    import rasterio
    from rasterio.windows import Window
    path = path.resolve(strict=True)
    if not re.fullmatch(r'[0-9a-f]{64}', expected) or digest_file(path) != expected:
        raise ValueError('Grid SHA-256 mismatch; trusted review required')
    for value in (model_id, revision, vertical_datum):
        if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_.:+/-]{0,95}', value):
            raise ValueError('Invalid Position reference identifier')
    if source_kind not in ('dtm', 'dsm') or registration not in ('Point', 'Area'):
        raise ValueError('Explicit terrain type and raster registration required')
    if vertical_reference == 'ellipsoidal':
        if vertical_datum != 'WGS84-ellipsoid' or tide_system != 'not-applicable':
            raise ValueError('Invalid ellipsoidal reference')
    elif vertical_reference == 'orthometric':
        if vertical_datum == 'WGS84-ellipsoid' or tide_system not in ('tide_free', 'zero_tide', 'mean_tide'):
            raise ValueError('Explicit orthometric datum and tide system required')
    else:
        raise ValueError('Unknown vertical reference')
    if vertical_accuracy is not None and not 0 <= vertical_accuracy <= 12000:
        raise ValueError('Invalid vertical accuracy')
    if not (2 <= rows <= 256 and 2 <= columns <= 256 and rows * columns <= 16384):
        raise ValueError('Window exceeds Position grid limits')
    with rasterio.Env(GDAL_DISABLE_READDIR_ON_OPEN='EMPTY_DIR', GDAL_PAM_ENABLED='NO', PROJ_NETWORK='OFF'):
        with rasterio.open(path, driver='GTiff') as ds:
            a = ds.transform
            if (ds.driver != 'GTiff' or ds.count != 1 or ds.crs is None
                    or a.b != 0 or a.d != 0 or not a.a >= 1e-9 or not -a.e >= 1e-9
                    or ds.tags().get('AREA_OR_POINT') != registration):
                raise ValueError('Require reviewed north-up GeoTIFF registration')
            if ds.units[0] not in (None, '', 'm', 'metre', 'meter'):
                raise ValueError('Only reviewed metre heights supported')
            source_epsg = ds.crs.to_epsg()
            if target_grid is not None:
                if row is not None or column is not None:
                    raise ValueError('Choose a source window or an explicit target grid')
                grid = projected_grid(ds, target_grid, rows, columns, vertical_reference)
            else:
                if source_epsg != 4326 or row is None or column is None:
                    raise ValueError('Direct window requires WGS84 geographic source and row/column')
                if not (0 <= row <= ds.height - rows and 0 <= column <= ds.width - columns):
                    raise ValueError('Window outside raster')
                west, south = ds.xy(row + rows - 1, column)
                if not (-180 <= west <= 360 and -90 <= south <= 90 and
                        south - a.e * (rows - 1) <= 90 + 1e-10 and a.a * (columns - 1) < 360):
                    raise ValueError('Window outside geographic point-grid range')
                data = ds.read(1, window=Window(column, row, columns, rows), masked=True)[::-1]
                scale, offset = ds.scales[0], ds.offsets[0]
                if not math.isfinite(scale) or scale == 0 or not math.isfinite(offset):
                    raise ValueError('Invalid raster value scaling')
                values = []
                for i, line in enumerate(data):
                    out = []
                    for v in line:
                        if np.ma.is_masked(v):
                            out.append(None)
                        else:
                            out.append(number(height_value(v, scale, offset, vertical_reference)))
                    if abs(abs(south - i * a.e) - 90) <= 1e-10 and any(v != out[0] for v in out):
                        raise ValueError('Inconsistent polar row')
                    values.append(out)
                grid = {'latitude_south': number(south), 'longitude_west': number((west + 180) % 360 - 180),
                        'latitude_step': number(-a.e), 'longitude_step': number(a.a),
                        'periodic_longitude': False, 'values_m': values}
    if digest_file(path) != expected:
        raise ValueError('Grid changed during preparation')
    terrain = {'model_id': model_id, 'revision': revision, 'source_sha256': expected,
               'source_kind': source_kind, 'horizontal_frame': 'WGS84',
               'vertical_reference': vertical_reference, 'vertical_datum': vertical_datum,
               'grid_registration': 'point', 'vertical_accuracy_m': None if vertical_accuracy is None or target_grid is not None else number(vertical_accuracy),
               'grid': grid}
    encoded = json.dumps(terrain, sort_keys=True, separators=(',', ':')).encode()
    return {'receipt': {'source_sha256': expected, 'source_bytes': path.stat().st_size,
                        'source_driver': 'GTiff', 'source_registration': registration,
                        'source_epsg': source_epsg, 'sampling': ('raster-cell-centres-no-resampling' if target_grid is None
                            else 'utm-to-wgs84-strict-bilinear-v1'), 'terrain_tide_system': tide_system,
                        'source_vertical_accuracy_m': None if vertical_accuracy is None else number(vertical_accuracy),
                        'row': row, 'column': column, 'rows': rows, 'columns': columns,
                        'terrain_sha256': hashlib.sha256(encoded).hexdigest()}, 'terrain': terrain}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--file', type=Path, required=True)
    parser.add_argument('--sha256', required=True)
    for key in ('model-id', 'revision', 'source-kind', 'vertical-reference', 'vertical-datum', 'tide-system', 'registration'):
        parser.add_argument('--' + key, required=True)
    for key in ('rows', 'columns'):
        parser.add_argument('--' + key, type=int, required=True)
    for key in ('row', 'column'):
        parser.add_argument('--' + key, type=int)
    parser.add_argument('--target-grid', type=float, nargs=4, metavar=('SOUTH', 'WEST', 'DY', 'DX'),
                        help='Explicit WGS84 target point grid from a WGS84 UTM source')
    parser.add_argument('--vertical-accuracy', type=float)
    parser.add_argument('--dataset-output', type=Path)
    parser.add_argument('--dataset-operation', choices=DATASET_OPERATIONS, default='terrain_heights')
    parser.add_argument('--dataset-probe', type=Path, help='Explicit operation-specific local probe JSON')
    parser.add_argument('--source-label', help='Independently reviewed origin of the actual local bytes')
    args = parser.parse_args()
    if args.dataset_probe and not args.dataset_output:
        parser.error('--dataset-probe requires --dataset-output')
    if args.dataset_output and not args.source_label:
        parser.error('--dataset-output requires --source-label')
    prepared = prepare(args.file, args.sha256, args.model_id, args.revision, args.source_kind,
                       args.vertical_reference, args.vertical_datum, args.tide_system, args.registration,
                       args.row, args.column, args.rows, args.columns, args.vertical_accuracy, args.target_grid)
    if args.dataset_output:
        probe = None
        if args.dataset_probe:
            with args.dataset_probe.open('rb') as f:
                probe_bytes = f.read(16385)
            if len(probe_bytes) > 16384:
                raise ValueError('Probe JSON too large')
            probe = json.loads(probe_bytes)
            if not isinstance(probe, dict):
                raise ValueError('Probe object required')
        raw = dataset_envelope(prepared, args.dataset_operation, args.source_label, probe)
        with args.dataset_output.open('xb') as f:
            f.write(raw)
        prepared['receipt']['dataset_sha256'] = hashlib.sha256(raw).hexdigest()
    print(json.dumps(prepared, indent=2))


if __name__ == '__main__':
    main()
