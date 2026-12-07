#!/usr/bin/env python3
"""Allocate a new three-digit UTC build from the exact previous package."""
import argparse
from datetime import date, datetime, timezone
from pathlib import Path
import runpy
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
C = runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))


def next_build(previous, today, reserved_through=0):
    day, seq = C['build_key'](previous)
    current = int(today.strftime('%Y%m%d'))
    if day > current:
        raise ValueError('Previous build is future-dated; review its exact history first')
    if type(reserved_through) is not int or not 0 <= reserved_through <= 998:
        raise ValueError('Invalid reviewed reservation')
    seq = max(seq if day == current else 0, reserved_through)+1
    if seq > 999:
        raise ValueError('UTC day exhausted; do not assign a future date')
    return int(f'{current:08d}{seq:03d}')


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--previous',required=True,help='Exact previous valid completed package commit')
    parser.add_argument('--reserved-through',type=int,default=0,help='Explicitly reviewed consumed slots on today UTC, if correcting development history')
    args=parser.parse_args()
    try:
        sha=subprocess.check_output(['git','-C',str(ROOT),'rev-parse','--verify','--end-of-options',args.previous+'^{commit}']).decode().strip()
        subprocess.run(['git','-C',str(ROOT),'merge-base','--is-ancestor',sha,'HEAD'],check=True)
        version,previous=C['release_identity'](subprocess.check_output(['git','-C',str(ROOT),'show',sha+':VERSION']))
        print(next_build(previous,datetime.now(timezone.utc).date(),args.reserved_through))
    except (ValueError,OSError,subprocess.CalledProcessError) as error:
        sys.exit(f'Build allocation failed: {error}')


if __name__=='__main__':
    main()
