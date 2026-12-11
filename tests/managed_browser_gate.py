"""Strict gate for the pinned managed browser set transaction fixture."""
from pathlib import Path
import sys
from gate_runner import Gate

# The production tool keeps its JSON receipt on stdout and deliberately
# emits verified staging progress on stderr. Accept only this exact
# transcript and the fixture's successful completion, never arbitrary stderr.
EXPECTED_MANAGED_BROWSER_DIAGNOSTICS = (
    [
        "VENDOR_BYTES_VERIFIED cesiumjs 12716749",
        "VENDOR_BYTES_VERIFIED threejs 2175698",
        "VENDOR_BYTES_VERIFIED echarts 1135516",
    ] * 2 + [
        "VEDA_VENDOR_SOURCE=PASS; exact local source verification, runtime admission unchanged",
        "BROWSER_SET_STAGE=spatial-renderers files=311",
    ],
    ["MANAGED_BROWSER_SET=PASS checks=23"],
)


if __name__ == "__main__":
    root = Path(__file__).resolve().parents[1]
    gate = Gate(root)
    gate.run("functional", "managed-browser-set.py",
             [sys.executable, "-B", str(root / "tests/managed-browser-set.py")],
             expected_diagnostics=EXPECTED_MANAGED_BROWSER_DIAGNOSTICS)
    gate.summary()
    raise SystemExit(1 if gate.failed else 0)
