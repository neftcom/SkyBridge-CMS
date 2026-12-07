#!/usr/bin/env python3
"""Run the pinned development gate and preserve its log, report and exit receipt."""
import argparse
from datetime import datetime, timezone
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
IDENTITY = runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))


def utc():
    return datetime.now(timezone.utc).isoformat()


def sha256(path):
    if not path.is_file():
        return None
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def run_gate(root, expected_sha, output):
    root, output = root.resolve(), output.resolve()
    if os.geteuid() == 0:
        raise ValueError("Use the dedicated non-root acceptance account.")
    if not re.fullmatch(r"[a-f0-9]{40}", expected_sha):
        raise ValueError("Expected an exact full source commit SHA.")
    actual = subprocess.check_output(["git", "-C", str(root), "rev-parse", "HEAD"], text=True).strip()
    if actual != expected_sha:
        raise ValueError("Source commit differs from the requested SHA.")
    if subprocess.check_output(["git", "-C", str(root), "status", "--porcelain", "--untracked-files=all"], text=True).strip():
        raise ValueError("Source checkout is not clean.")
    if root == output or root in output.parents or output.exists() or not output.parent.is_dir():
        raise ValueError("Choose a new results directory outside the source checkout.")
    if (root/'system/build-id.txt').exists() or (root/'system/build-id.txt').is_symlink():
        raise ValueError('Obsolete split build metadata')
    version, build = IDENTITY['release_identity']((root/'VERSION').read_bytes())
    output.mkdir(mode=0o700)
    log, report = output / "gate.log", output / "report.json"
    receipt = {"schema": 1, "source_sha": actual, "version":version, "build": str(build),
               "started_utc": utc(), "exit": None, "profile": "development-browser"}
    env = dict(os.environ, PYTHONUNBUFFERED="1", PYTHONDONTWRITEBYTECODE="1")
    command = [sys.executable, "-B", str(root / "docs/tools/acceptance-runtime.py"),
               "run", "--development", "--browser", "--report", str(report)]
    rc = 1
    try:
        with log.open("xb") as stream:
            def emit(line):
                stream.write(line)
                stream.flush()
                try:
                    sys.stdout.buffer.write(line)
                    sys.stdout.buffer.flush()
                except BrokenPipeError:
                    pass  # The durable log is independent of the output client.

            emit(("SOURCE_SHA=" + actual + "\n").encode())
            try:
                with subprocess.Popen(command, cwd=root, env=env, stdout=subprocess.PIPE,
                                      stderr=subprocess.STDOUT) as proc:
                    for line in proc.stdout:
                        emit(line)
                    rc = proc.wait()
                    if rc < 0:
                        rc = 128 - rc
            except OSError as exc:
                emit(("LAUNCHER_ERROR=" + str(exc) + "\n").encode())
                rc = 1
            if rc == 0:
                try:
                    result = json.loads(report.read_text())
                    if result["schema"] != 1 or result["failed"] is not False or not result["results"]:
                        raise ValueError("Gate success contradicts its report.")
                    if any(row["status"] in ("FAIL", "BLOCKED") for row in result["results"]):
                        raise ValueError("Gate success contains unsuccessful required checks.")
                except (OSError, ValueError, KeyError, TypeError) as exc:
                    emit(("LAUNCHER_ERROR=" + str(exc) + "\n").encode())
                    rc = 1
            emit(("ACCEPTANCE_EXIT=" + str(rc) + "\n").encode())
    finally:
        receipt.update(exit=rc, finished_utc=utc(), log_sha256=sha256(log), report_sha256=sha256(report))
        if receipt["report_sha256"]:
            try:
                result = json.loads(report.read_text())
                receipt["groups"] = result["groups"]
                receipt["gate_failed"] = result["failed"]
            except (OSError, ValueError, KeyError, TypeError):
                receipt["report_invalid"] = True
        with (output / "receipt.json").open("x", encoding="utf-8") as handle:
            json.dump(receipt, handle, ensure_ascii=False, indent=2)
            handle.write("\n")
    return rc


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--sha", required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    try:
        return run_gate(ROOT, args.sha, args.output)
    except (OSError, ValueError, subprocess.SubprocessError) as exc:
        print("BLOCKED: " + str(exc), file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
