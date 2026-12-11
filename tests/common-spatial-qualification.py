#!/usr/bin/env python3
"""Common numerical/geographic fixtures; dated sky uses the isolated pinned provider."""
import subprocess
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
TESTS = [
    "core-block-read-snapshot.php", "position-geodesy.php", "astro-cartography.php", "astro-observer-track.php",
    "astro-sky-terrain-dataset.php", "geodata-acquisition.php",
    "geodata-catalog.php", "geodata-observer-terrain.php", "geodata-observer-regional.php", "geodata-observer-acquisition.php", "geodata-tiles.php",  # includes terrain-map and astrocartography cases
    "position-reviewed-terrain-routing.php", "geodata-region-cache.php",
    "position-terrain-dataset-preview.php", "position-terrain-region-evidence.php",
    "position-terrain-region-mesh.php", "position-terrain-region-metrics.php",
    "position-terrain-region-profiles.php", "position-terrain-region-view.php",
    "position-terrain-region-viewport.php", "position-terrain-region.php",
    "position-terrain-route.php", "position-terrain-routing.php",
    "position-terrain-site-map.php", "position-terrain-spatial.php",
    "position-terrain-surface.php", "position-terrain-window.php",
    "ai-integration-inventory.php", "visualizer-spatial-sky.php", "visualizer-frame-layers.php",
]
failures = []
for name in TESTS:
    print("SPATIAL_CASE=" + name, flush=True)
    result = subprocess.run(["php", "-d", "error_reporting=-1", str(ROOT / "tests" / name)], cwd=ROOT)
    if result.returncode:
        failures.append((name, result.returncode))
print(f"SPATIAL_CASES={len(TESTS)} FAILURES={failures}", flush=True)
if failures:
    raise SystemExit(1)
print("COMMON_SPATIAL_QUALIFICATION=PASS")
