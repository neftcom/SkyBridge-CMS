"""Independent test process runner for the offline acceptance gate."""
from collections import Counter, defaultdict
import os
from pathlib import Path
import subprocess


class Gate:
    def __init__(self, root, *, fail_fast=False):
        self.root = Path(root)
        self.fail_fast = fail_fast
        self.results = []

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

    def run(self, group, name, command, *, input_text=None, quiet=False):
        env = dict(os.environ, PYTHONDONTWRITEBYTECODE="1")
        try:
            r = subprocess.run(command, cwd=self.root, env=env, input=input_text,
                               text=True, errors="replace", capture_output=True)
        except OSError as exc:
            return self.record(group, name, "BLOCKED", str(exc))
        # A warning on stderr remains a failed check, as in the original gate.
        lines = (r.stdout + "\n" + r.stderr).splitlines()
        declared_block = any(line.startswith(("SKIP:", "BLOCKED:")) for line in lines)
        if r.returncode or r.stderr.strip():
            status = "BLOCKED" if any(line.startswith("BLOCKED:") for line in lines) else "FAIL"
        else:
            status = "BLOCKED" if declared_block else "PASS"
        detail = (f"exit={r.returncode}\n" if status != "PASS" else "") + r.stdout + r.stderr
        return self.record(group, name, status, detail, quiet=quiet)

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
