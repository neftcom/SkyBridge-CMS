#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Optional actual GDAL/rasterio preparation fixture; no network or site."""
import importlib.util
import json
import sys
import tempfile
from pathlib import Path
import numpy as np
import rasterio
from rasterio.transform import from_origin

root = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(root / 'docs/tools'))
spec = importlib.util.spec_from_file_location('observer_dem', root / 'docs/tools/prepare-observer-dem.py')
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)

with tempfile.TemporaryDirectory() as name:
    work = Path(name).resolve()
    rasters = work / 'rasters'
    rasters.mkdir(mode=0o700)
    tif = rasters / 'fixture.tif'
    with rasterio.open(tif, 'w', driver='GTiff', width=3, height=3, count=1,
                       dtype='int16', crs='EPSG:4326',
                       transform=from_origin(-0.5, 2.5, 1, 1), nodata=-9999) as ds:
        ds.write(np.array([[7, 8, 9], [4, -9999, 6], [1, 2, 3]], dtype='int16'), 1)
        ds.update_tags(AREA_OR_POINT='Point')
    raw = tif.read_bytes()
    h = mod.digest(raw)
    target = rasters / (h + '.tif')
    tif.rename(target)
    target.chmod(0o600)
    review = dict(format=1, kind='terrain-geotiff', url='https://terrain.example.test/fixture.tif',
                  bytes=len(raw), sha256=h, source='Synthetic raster', license='Fixture', attribution='Fixture')
    prep = dict(model_id='fixture', revision='1', source_kind='dtm', vertical_reference='ellipsoidal',
                vertical_datum='WGS84-ellipsoid', tide_system='not-applicable', registration='Point',
                row=0, column=0, rows=3, columns=3, target_grid=None)
    source = dict(id='fixture', valid_until=2000, allow_download=True, footprint=dict(south='0', north='2',
                  west='0', east='2'), review=review, preparation=prep, missing_stations=[0])
    plan = dict(format=1, algorithm='reviewed-dem-missing-station-plan-v1', coverage='reviewed-footprints-only',
                catalogue_sha256='a'*64, observation_plan_sha256='b'*64, review_sha256='c'*64,
                state='planned', requested_stations=1, routed_stations=1, unrouted_stations=[],
                unique_source_bytes=len(raw), valid_until=2000, selected=[source])
    receipt = dict(format=1, state='verified-staged-not-installed', plan=plan,
                   files=[dict(sha256=h, bytes=len(raw), file=target.name)], downloaded=1, reused=0)
    path = work / 'stage.json'

    def save():
        plan.pop('plan_sha256', None)
        plan['plan_sha256'] = mod.digest(mod.canonical(plan))
        data = mod.canonical(receipt)
        path.write_bytes(data)
        path.chmod(0o600)
        return mod.digest(data)

    def rejected(name, sha, now=1000):
        try:
            mod.prepare_receipt(path, sha, rasters, work / name, lambda: now)
        except ValueError:
            assert not (work / name / 'prepared.json').exists()
        else:
            raise AssertionError('Expected rejected preparation: ' + name)

    sha = save()
    rejected('wrong-digest', 'f'*64)
    rejected('expired', sha, 2000)
    result = mod.prepare_receipt(path, sha, rasters, work / 'candidate', lambda: 1000)
    member = result['members'][0]
    assert member['known_nodes'] == 8 and member['total_nodes'] == 9
    assert member['state'] == 'prepared-not-installed'
    dataset = work / 'candidate' / member['dataset']['file']
    env = json.loads(dataset.read_bytes())
    assert env['data']['terrain']['grid']['values_m'] == [['1','2','3'],['4',None,'6'],['7','8','9']]
    assert env['provenance']['sha256'] == h and mod.digest(dataset.read_bytes()) == member['dataset']['sha256']
    assert (work / 'candidate' / 'prepared.json').is_file()
    prep.update(vertical_reference='orthometric', vertical_datum='fixture-geoid', tide_system='tide_free')
    result = mod.prepare_receipt(path, save(), rasters, work / 'orthometric', lambda: 1000)
    assert result['members'][0]['state'] == 'requires-reviewed-geoid'
    assert result['members'][0]['dataset'] is None
    source['footprint']['east'] = '3'
    rejected('wrong-footprint', save())
    source['footprint']['east'] = '2'
    target.write_bytes(raw + b'x')
    rejected('changed-raster', save())
print('POSITION_OBSERVER_DEM_IMPORT=PASS')
