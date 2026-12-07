# SPDX-License-Identifier: MIT
"""Build a typed, operation-bound DEM envelope from reviewed prepared data."""
import json
import math

DATASET_OPERATIONS = ('terrain_heights', 'terrain_horizon', 'terrain_section',
                      'terrain_route_section', 'terrain_cross_sections', 'terrain_local_mesh',
                      'terrain_contours')
PROBE_FIELDS = {
    'terrain_heights': {'points'},
    'terrain_horizon': {'observer', 'azimuths_degrees', 'distances_m'},
    'terrain_section': {'start', 'end', 'segments'},
    'terrain_route_section': {'waypoints', 'max_step_m'},
    'terrain_cross_sections': {'waypoints', 'station_step_m', 'half_width_m', 'samples_per_side'},
    'terrain_local_mesh': {'origin'},
    'terrain_contours': {'levels_m'},
}


def number(value):
    if not math.isfinite(value):
        raise ValueError('Nonfinite coordinate or height')
    return format(0.0 if value == 0 else value, '.17g')


def dataset_envelope(prepared, operation, source_label, probe=None):
    """Emit the existing core dataset format; no storage or grant changes."""
    if operation not in DATASET_OPERATIONS:
        raise ValueError('Unsupported terrain dataset operation')
    if not source_label or len(source_label.encode('utf-8')) > 512 or any(ord(c) < 32 or ord(c) == 127 for c in source_label):
        raise ValueError('Reviewed source label required')
    terrain = prepared['terrain']
    grid = terrain['grid']
    point = {'latitude': grid['latitude_south'], 'longitude': grid['longitude_west']}
    if operation in ('terrain_horizon', 'terrain_local_mesh') and terrain['vertical_reference'] != 'ellipsoidal':
        raise ValueError('Normalize terrain to the ellipsoid before this dataset')
    if probe is not None:
        if not isinstance(probe, dict) or set(probe) != PROBE_FIELDS[operation]:
            raise ValueError('Explicit probe fields must match the selected operation')
    elif operation == 'terrain_heights':
        probe = {'points': [point]}
    elif operation == 'terrain_horizon':
        # A probe requires a real nonpolar available node; never invent height.
        row = next(((i, j, h) for i, line in enumerate(grid['values_m'])
                    for j, h in enumerate(line) if h is not None
                    and abs(float(grid['latitude_south']) + i * float(grid['latitude_step'])) < 90), None)
        if row is None:
            raise ValueError('No nonpolar terrain sample for the horizon probe')
        i, j, h = row
        observer = {'latitude': number(float(grid['latitude_south']) + i * float(grid['latitude_step'])),
                    'longitude': number((float(grid['longitude_west']) + j * float(grid['longitude_step']) + 180) % 360 - 180),
                    'height_m': number(float(h) + 2.0)}
        probe = {'observer': observer, 'azimuths_degrees': ['0'], 'distances_m': ['1']}
    else:
        raise ValueError('This operation requires an explicitly reviewed probe JSON')
    envelope = {'format': 1, 'operation': 'block.position.' + operation, 'version': 1,
                'provenance': {'source': source_label, 'sha256': prepared['receipt']['source_sha256']},
                'data': {'terrain': terrain}, 'probe': probe}
    raw = json.dumps(envelope, ensure_ascii=False, sort_keys=True, separators=(',', ':')).encode('utf-8')
    if len(raw) > 2097152:
        raise ValueError('Dataset exceeds core envelope size')
    return raw
