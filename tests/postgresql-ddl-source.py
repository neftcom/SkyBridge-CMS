#!/usr/bin/env python3
"""Early check of the reviewed multiline SQL function delimiter convention.

Not a general SQL parser: the independent native schema matrix remains
the authority for syntax, types, ownership and trigger semantics.
"""
import json
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parents[1]
TAG = r"\$(?:[A-Za-z_][A-Za-z_0-9]*)?\$"
OPEN = re.compile(r"\bAS\s+(" + TAG + r")\s*$", re.I)
CLOSE = re.compile(r"^\s*(" + TAG + r")\s*;\s*$")
BROKEN = re.compile(r"(?:\bAS\s+\$\s*$|^\s*\$;\s*$)", re.I)


def check(source, name):
    pending = None
    count = 0
    for line_no, line in enumerate(source.splitlines(), 1):
        if line.lstrip().startswith("--"):
            continue
        if BROKEN.search(line):
            raise ValueError(f"{name}:{line_no}: malformed dollar delimiter")
        start, end = OPEN.search(line), CLOSE.fullmatch(line)
        if start:
            if pending is not None:
                raise ValueError(f"{name}:{line_no}: unclosed function body")
            pending = (start[1], line_no)
        if end:
            if pending is None or end[1] != pending[0]:
                raise ValueError(f"{name}:{line_no}: unexpected function terminator")
            pending = None
            count += 1
    if pending is not None:
        raise ValueError(f"{name}:{pending[1]}: missing function terminator")
    return count


def main():
    assert check("LANGUAGE plpgsql AS $$\nBEGIN RETURN NEW; END;\n$$;\n", "self") == 1
    assert check("LANGUAGE sql AS $body$\nSELECT 1;\n$body$;\n", "self") == 1
    for invalid in ("LANGUAGE plpgsql AS $\nEND;\n$;\n",
                    "LANGUAGE plpgsql AS $$\nEND;\n",
                    "LANGUAGE sql AS $a$\nSELECT 1;\n$b$;\n"):
        try:
            check(invalid, "self")
        except ValueError:
            pass
        else:
            raise AssertionError("Malformed source accepted")
    catalogue = json.loads((ROOT / "system/database/postgresql/catalogue.json").read_text())
    paths = {ROOT / part["path"] for part in catalogue["core"]}
    paths.update(ROOT.glob("modules/*/schema-postgresql.sql"))
    paths.add(ROOT / "system/database/postgresql/history/69/paid-entitlements.sql")
    if not paths:
        raise ValueError("Missing physical SQL sources")
    count = sum(check(path.read_text(encoding="utf-8"), str(path.relative_to(ROOT)))
                for path in sorted(paths))
    print(f"POSTGRESQL_DDL_SOURCE=PASS files={len(paths)} multiline_functions={count}")


if __name__ == "__main__":
    main()
