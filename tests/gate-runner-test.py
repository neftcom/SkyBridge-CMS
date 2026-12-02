#!/usr/bin/env python3
"""A failed subprocess must not hide independent checks."""
import contextlib
import io
import json
from pathlib import Path
import sys
import tempfile
sys.dont_write_bytecode = True
from gate_runner import Gate

with tempfile.TemporaryDirectory() as tmp, contextlib.redirect_stdout(io.StringIO()) as log:
    root = Path(tmp)
    gate = Gate(root)
    assert gate.run("package", "bad size", [sys.executable, "-c", "raise SystemExit(2)"]) == "FAIL"
    assert gate.run("functional", "independent", [sys.executable, "-c", "from pathlib import Path; Path('ran').touch()"]) == "PASS"
    assert (root / "ran").exists()
    assert gate.run("functional", "warning", [sys.executable, "-c", "import sys; print('warning',file=sys.stderr)"]) == "FAIL"
    assert gate.run("external", "missing", [str(root / "no-executable")]) == "BLOCKED"
    assert gate.run("syntax", "stdin", [sys.executable, "-c", "import sys; assert sys.stdin.read()=='fixture'"], input_text="fixture") == "PASS"
    gate.record("package", "development", "NOT_RELEASE")
    gate.record("external", "HTTP", "NOT_RUN")
    assert gate.run("functional", "missing decoder", [sys.executable, "-c", "print('SKIP: GD unavailable')"]) == "BLOCKED"
    assert gate.run("recovery", "missing ZIP", [sys.executable, "-c", "import sys; print('BLOCKED: ZIP unavailable',file=sys.stderr);sys.exit(1)"]) == "BLOCKED"
    assert gate.run("functional", "block then warning", [sys.executable, "-c", "import sys; print('BLOCKED: fixture'); print('warning',file=sys.stderr); sys.exit(1)"]) == "FAIL"
    assert gate.run("functional", "block then crash", [sys.executable, "-c", "print('BLOCKED: fixture'); raise RuntimeError('defect')"]) == "FAIL"
    assert gate.run("functional", "block then wrong exit", [sys.executable, "-c", "print('BLOCKED: fixture'); raise SystemExit(2)"]) == "FAIL"
    gate.report = root / "report.json"
    gate.summary()
    report = json.loads(gate.report.read_text())
    assert report["failed"] and report["groups"]["functional"]["FAIL"] == 4
    assert len(report["results"]) == 12
    assert gate.failed and len(gate.results) == 12
    assert "FAIL=4" in log.getvalue() and "BLOCKED=1" in log.getvalue()
    fast = Gate(root, fail_fast=True)
    try:
        fast.run("package", "bad", [sys.executable, "-c", "raise SystemExit(1)"])
    except SystemExit as exc:
        assert exc.code == 1 and len(fast.results) == 1
    else:
        raise AssertionError("fail-fast did not stop")
    clean = Gate(root)
    clean.record("package", "development", "NOT_RELEASE")
    clean.record("functional", "ok", "PASS")
    assert not clean.failed
print("PASS: independent subprocess failure, warnings, skipped requirements, missing tools, stdin, summaries, development status and optional fail-fast.")
