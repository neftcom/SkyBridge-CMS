"""Independent test process runner for the offline acceptance gate."""
from collections import Counter, defaultdict
import os
import json
from pathlib import Path
import subprocess


class Gate:
    def __init__(self, root, *, fail_fast=False, report=None):
        self.root = Path(root)
        self.fail_fast = fail_fast
        self.results = []
        self.report = Path(report) if report is not None else None

    @property
    def failed(self):
        return any(row[2] in ("FAIL", "BLOCKED") for row in self.results)

    def record(self, group, name, status, detail="", *, quiet=False):
        self.results.append((group, name, status))
        if not quiet or status != "PASS":
            print(f"{status:11} {group}: {name}", flush=True)
            if detail:
                print(detail.rstrip(), flush=True)
        if self.fail_fast and status in ("FAIL", "BLOCKED"):
            self.summary()
            raise SystemExit(1)
        return status

    def run(self, group, name, command, *, input_text=None, quiet=False, expected_diagnostics=None):
        env = dict(os.environ, PYTHONDONTWRITEBYTECODE="1")
        try:
            r = subprocess.run(command, cwd=self.root, env=env, input=input_text,
                               text=True, errors="replace", capture_output=True)
        except OSError as exc:
            return self.record(group, name, "BLOCKED", str(exc))
        # A warning on stderr remains a failed check, as in the original gate.
        lines = (r.stdout + "\n" + r.stderr).splitlines()
        declared_block = any(line.startswith(("SKIP:", "BLOCKED:")) for line in lines)
        explicit_block = any(line.startswith("BLOCKED:") for line in lines)
        # Do not let a prerequisite marker swallow a subsequent crash or warning.
        unexpected_stderr = any(line.strip() and not line.startswith(("SKIP:", "BLOCKED:"))
                                for line in r.stderr.splitlines())
        crash = any("Traceback (most recent call last)" in line or "Fatal error:" in line for line in lines)
        # Negative fixtures may deliberately exercise logged refusals. Require the
        # exact ordered stderr transcript AND every completion marker on stdout.
        # Never filter arbitrary warnings, crashes, changed counts or nonzero exits.
        if expected_diagnostics is not None and not declared_block:
            expected, markers = expected_diagnostics
            if not expected or not markers:
                raise ValueError("An explicit diagnostic contract requires messages and completion markers")
            matches = (r.stderr.splitlines() == list(expected) and
                       all(any(line.startswith(marker) for line in r.stdout.splitlines())
                           for marker in markers))
            if r.returncode == 0 and not crash and matches:
                return self.record(group, name, "PASS", r.stdout + "EXPECTED DIAGNOSTICS (stderr):\n" + r.stderr,
                                   quiet=False)
            return self.record(group, name, "FAIL", f"exit={r.returncode}\nExpected diagnostic transcript or completion check failed.\n" + r.stdout + r.stderr)
        if r.returncode or r.stderr.strip() or crash:
            status = "BLOCKED" if explicit_block and r.returncode in (0, 1) and not unexpected_stderr and not crash else "FAIL"
        else:
            status = "BLOCKED" if declared_block else "PASS"
        detail = (f"exit={r.returncode}\n" if status != "PASS" else "") + r.stdout + r.stderr
        return self.record(group, name, status, detail, quiet=quiet)

    def lint_php(self, php, paths, *, batch_size=32):
        """Use PHP 8.3+ multi-file lint; keep one strict result per file."""
        if not 1 <= batch_size <= 64:
            raise ValueError("Invalid PHP lint batch size")
        paths = list(paths)
        command = [php, "-d", "error_reporting=-1", "-d", "display_errors=stderr", "-l"]
        def single(path):
            return self.run("syntax", str(path.relative_to(self.root)), command + [str(path)], quiet=True)
        if self.fail_fast or batch_size == 1:
            for path in paths:
                single(path)
            return
        env = dict(os.environ, PYTHONDONTWRITEBYTECODE="1")
        for start in range(0, len(paths), batch_size):
            batch = paths[start:start+batch_size]
            if len(batch) == 1:
                single(batch[0])
                continue
            expected = [f"No syntax errors detected in {path}" for path in batch]
            try:
                r = subprocess.run(command + [str(path) for path in batch], cwd=self.root, env=env,
                                   text=True, errors="replace", capture_output=True)
            except OSError:
                for path in batch:
                    single(path)
                continue
            if r.returncode == 0 and not r.stderr.strip() and r.stdout.splitlines() == expected:
                for path in batch:
                    self.record("syntax", str(path.relative_to(self.root)), "PASS", quiet=True)
                continue
            # A failed batch is never a PASS. Diagnose every file separately;
            # if no individual result explains it, preserve the batch failure.
            statuses = [single(path) for path in batch]
            if all(status == "PASS" for status in statuses):
                self.record("syntax", "PHP lint batch: " + str(batch[0].relative_to(self.root)),
                            "FAIL", f"exit={r.returncode}\n" + r.stdout + r.stderr)

    def summary(self):
        print("\n--- Acceptance summary ---")
        groups = defaultdict(Counter)
        for group, name, status in self.results:
            groups[group][status] += 1
            if group != "syntax" or status != "PASS":
                print(f"{status:11} {group:12} {name}")
        print("\nGroup totals:")
        for group, counts in sorted(groups.items()):
            print(group + ": " + ", ".join(f"{key}={value}" for key, value in sorted(counts.items())))
        print("FAILED or BLOCKED" if self.failed else "All executed required checks passed")
        if self.report is not None:
            # Keep the machine-readable result outside the source inventory.
            # No subprocess output or command arguments (which can include secrets).
            with self.report.open("x", encoding="utf-8") as handle:
                json.dump({"schema": 1, "failed": self.failed,
                           "groups": groups, "results": [dict(group=g, name=n, status=s) for g,n,s in self.results]},
                          handle, ensure_ascii=False, indent=2)
                handle.write("\n")
