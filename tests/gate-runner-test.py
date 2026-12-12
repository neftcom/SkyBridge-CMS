#!/usr/bin/env python3
"""A failed subprocess must not hide independent checks."""
import contextlib
import io
import json
import shutil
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
with tempfile.TemporaryDirectory() as tmp, contextlib.redirect_stdout(io.StringIO()) as log:
    gate = Gate(Path(tmp))
    first = "CMS: calculation slice failed: DomainException"
    second = "CMS: calculation slice failed: CmsCalculationBusy"
    transcript = first + "\n" + second + "\n"
    contract = ((first, second), ("FIXTURE=PASS checks=",))
    def run(name, stderr, stdout="FIXTURE=PASS checks=2", rc=0, expected=contract):
        code = f"import sys; sys.stdout.write({stdout+chr(10)!r}); sys.stderr.write({stderr!r}); sys.exit({rc})"
        return gate.run("functional", name, [sys.executable, "-c", code], expected_diagnostics=expected)
    assert run("exact", transcript) == "PASS"
    assert run("unconfigured", transcript, expected=None) == "FAIL"
    assert run("missing", first+"\n") == "FAIL"
    assert run("additional warning", transcript+"warning\n") == "FAIL"
    assert run("wrong sequence", second+"\n"+first+"\n") == "FAIL"
    assert run("duplicate", first+"\n"+transcript) == "FAIL"
    assert run("missing completion", transcript, stdout="no marker") == "FAIL"
    assert run("fatal output", transcript, stdout="FIXTURE=PASS checks=2\nFatal error: synthetic") == "FAIL"
    assert run("nonzero exit", transcript, rc=1) == "FAIL"
    assert run("blocked", "BLOCKED: fixture\n", stdout="", rc=1) == "BLOCKED"
    assert run("blocked with warning", "BLOCKED: fixture\n"+first+"\n", stdout="", rc=1) == "FAIL"
    assert "EXPECTED DIAGNOSTICS (stderr):" in log.getvalue() and second in log.getvalue()
# Real PHP syntax batches must have identical per-file outcomes and retain
# failures, including a bad file in the middle of an otherwise valid batch.
php = shutil.which("php")
if php:
    with tempfile.TemporaryDirectory() as tmp, contextlib.redirect_stdout(io.StringIO()):
        root = Path(tmp)
        paths = [root / name for name in ("one.php", "two.php", "three.php", "four.php")]
        for path in paths:
            path.write_text("<?php echo 1;\n")
        serial, batched = Gate(root), Gate(root)
        serial.lint_php(php, paths, batch_size=1)
        batched.lint_php(php, paths, batch_size=3)
        assert serial.results == batched.results and not batched.failed
        paths[1].write_text("<?php broken syntax;\n")
        serial, batched = Gate(root), Gate(root)
        serial.lint_php(php, paths, batch_size=1)
        batched.lint_php(php, paths, batch_size=3)
        assert serial.results == batched.results and batched.failed
        assert [row[2] for row in batched.results] == ["PASS", "FAIL", "PASS", "PASS"]
        fast = Gate(root, fail_fast=True)
        try:
            fast.lint_php(php, paths)
        except SystemExit as exc:
            assert exc.code == 1 and len(fast.results) == 2
        else:
            raise AssertionError("PHP lint fail-fast did not stop")
print("PASS: independent subprocess failure, warnings, skipped requirements, missing tools, stdin, summaries, development status, optional fail-fast, PHP lint batching and exact diagnostic transcripts.")
