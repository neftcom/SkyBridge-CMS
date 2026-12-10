#!/usr/bin/env python3
"""Regenerate the public land-height display grid from its pinned GMT/GEBCO source."""
import argparse
import gzip
import hashlib
from pathlib import Path

import numpy as np
from osgeo import gdal

SOURCE_SHA256 = '904cfa2d3571b6225262bc0b698eb2cb5ee3004dbb51fc3c421f9aa082143158'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('source', type=Path)
parser.add_argument('output', type=Path)
args = parser.parse_args()
if hashlib.sha256(args.source.read_bytes()).hexdigest() != SOURCE_SHA256:
    raise SystemExit('Unexpected GEBCO grid revision')
gdal.UseExceptions()
ds = gdal.Open(str(args.source))
z = ds.GetRasterBand(1)
if (ds.RasterXSize, ds.RasterYSize) != (2160, 1080) or not np.allclose(
        ds.GetGeoTransform(), [-180, 1/6, 0, 90, 0, -1/6], rtol=0, atol=1e-12):
    raise SystemExit('Unexpected pixel registration')
values = z.ReadAsArray()
if np.any(values == z.GetNoDataValue()) or z.GetScale() not in (None, 1):
    raise SystemExit('Unexpected missing values or height scaling')
# This is a land-surface overview. Bathymetric depths stay at sea level.
raw = np.maximum(values, 0).astype('<u2').tobytes()
packed = gzip.compress(raw, compresslevel=9, mtime=0)
# Normalize the gzip OS byte across supported Python/zlib builds.
packed = packed[:9] + bytes([255]) + packed[10:]
args.output.write_bytes(packed)
print('samples_sha256', hashlib.sha256(raw).hexdigest())
print('file_sha256', hashlib.sha256(packed).hexdigest(), 'bytes', len(packed))
