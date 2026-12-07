#!/usr/bin/env python3
"""Synthetic local raster only; requires optional preparation dependencies."""
import importlib.util
import json
import tempfile
import sys
from pathlib import Path
import numpy as np
import rasterio
from rasterio.transform import from_origin

root = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(root / 'docs/tools'))
spec = importlib.util.spec_from_file_location('terrain', root / 'docs/tools/prepare-position-terrain.py')
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)
with tempfile.TemporaryDirectory() as d:
    f = Path(d) / 'fixture.tif'
    with rasterio.open(f, 'w', driver='GTiff', width=3, height=3, count=1, dtype='int16',
                       crs='EPSG:4326', transform=from_origin(9.5, 2.5, 1, 1), nodata=-9999) as ds:
        ds.write(np.array([[7, 8, 9], [4, -9999, 6], [1, 2, 3]], dtype='int16'), 1)
        ds.update_tags(AREA_OR_POINT='Point')
        ds.scales = (2.0,)
        ds.offsets = (1.0,)
    args = [f, mod.digest_file(f), 'fixture', '1', 'dtm', 'ellipsoidal',
            'WGS84-ellipsoid', 'not-applicable', 'Point', 0, 0, 3, 3]
    r = mod.prepare(*args)
    assert r['terrain']['grid']['values_m'] == [['3', '5', '7'], ['9', None, '13'], ['15', '17', '19']]
    assert r['terrain']['grid']['latitude_south'] == '0' and r['terrain']['grid']['longitude_west'] == '10'
    for i, v in [(1, '0' * 64), (8, 'Area'), (9, 2)]:
        bad = args.copy()
        bad[i] = v
        try:
            mod.prepare(*bad)
        except ValueError:
            pass
        else:
            raise AssertionError('Expected rejected fixture')
    for op in ('terrain_heights', 'terrain_horizon'):
        raw = mod.dataset_envelope(r, op, 'Reviewed synthetic fixture')
        obj = json.loads(raw)
        assert obj['operation'] == 'block.position.' + op and obj['data']['terrain'] == r['terrain']
        assert obj['provenance']['sha256'] == args[1]
        assert raw == mod.dataset_envelope(r, op, 'Reviewed synthetic fixture')
    point_a = {'latitude': '0', 'longitude': '10'}
    point_b = {'latitude': '0', 'longitude': '11'}
    probes = {
        'terrain_section': {'start': point_a, 'end': point_b, 'segments': 2},
        'terrain_route_section': {'waypoints': [point_a, point_b], 'max_step_m': '50000'},
        'terrain_cross_sections': {'waypoints': [point_a, point_b], 'station_step_m': '500000',
                                   'half_width_m': '10', 'samples_per_side': 1},
        'terrain_local_mesh': {'origin': dict(point_a, height_m='3')},
        'terrain_contours': {'levels_m': ['5', '10']},
    }
    for op, probe in probes.items():
        raw = mod.dataset_envelope(r, op, 'Reviewed fixture', probe)
        obj = json.loads(raw)
        assert obj['operation'] == 'block.position.' + op and obj['probe'] == probe
        assert obj['data']['terrain'] == r['terrain']
        for invalid in (None, {}, dict(probe, terrain=r['terrain'])):
            try:
                mod.dataset_envelope(r, op, 'Reviewed fixture', invalid)
            except ValueError:
                pass
            else:
                raise AssertionError('Expected explicit operation probe rejection')
    orthometric = dict(r, terrain=dict(r['terrain'], vertical_reference='orthometric'))
    try:
        mod.dataset_envelope(orthometric, 'terrain_local_mesh', 'Reviewed fixture', probes['terrain_local_mesh'])
    except ValueError:
        pass
    else:
        raise AssertionError('Orthometric mesh must not enter an ellipsoidal frame')
    try:
        mod.dataset_envelope(r, 'terrain_heights', 'bad\nlabel')
    except ValueError:
        pass
    else:
        raise AssertionError('Expected invalid source label')
    # Synthetic UTM raster: exact projected centre, interpolation,
    # strict missing support and out-of-raster samples.
    f = Path(d) / 'utm.tif'
    from rasterio.warp import transform
    x, y = transform('EPSG:4326', 'EPSG:32631', [3.0], [1.0])
    x, y = x[0], y[0]
    with rasterio.open(f, 'w', driver='GTiff', width=3, height=3, count=1, dtype='int16',
                       crs='EPSG:32631', transform=from_origin(x-150, y+150, 100, 100),
                       nodata=-9999) as ds:
        ds.write(np.array([[10, 10, 10], [10, 10, -9999], [10, 10, 10]], dtype='int16'), 1)
        ds.update_tags(AREA_OR_POINT='Point')
    args = [f, mod.digest_file(f), 'fixture', 'utm-1', 'dtm', 'ellipsoidal',
            'WGS84-ellipsoid', 'not-applicable', 'Point', None, None, 2, 3, 5.0]
    r = mod.prepare(*args, target_grid=[1.0, 3.0, 0.0005, 0.0005])
    grid = r['terrain']['grid']
    assert grid['values_m'][0] == ['10', None, None], grid
    assert float(grid['values_m'][1][0]) == 10.0
    assert r['terrain']['vertical_accuracy_m'] is None
    assert r['receipt']['source_epsg'] == 32631 and r['receipt']['source_vertical_accuracy_m'] == '5'
    assert r['receipt']['sampling'] == 'utm-to-wgs84-strict-bilinear-v1'
    outside = mod.prepare(*args, target_grid=[1.1, 3.0, 0.0005, 0.0005])
    assert all(v is None for line in outside['terrain']['grid']['values_m'] for v in line)
    try:
        mod.prepare(*args, target_grid=[-1.0, 3.0, 0.0005, 0.0005])
    except ValueError:
        pass
    else:
        raise AssertionError('Expected invalid UTM hemisphere')
print('POSITION_TERRAIN_IMPORT=PASS')
