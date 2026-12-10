#!/usr/bin/env python3
"""Module strategy for the common protected transaction; no independent writer."""
from pathlib import Path
import runpy

HERE=Path(__file__).resolve().parent
Q=runpy.run_path(str(HERE/'update-agent-package-module-rehearsal.py'))
W=runpy.run_path(str(HERE/'update-agent-package-switch.py'))
K,S,M,P,R,need=[W[n] for n in ('K','S','M','P','R','need')]
G=Q['G']


def projection(site,role,offer,review,source,core,component_rows,privileged_rows,limits):
    """Whole affected roots preserve every unrelated file and inode undo pair."""
    core_rows=K['verify_enrolled_core'](site,role,core,limits)
    independent=M['inventory'](component_rows,R['component_path'])
    privileged=M['inventory'](privileged_rows,W['privileged_path'])
    R['verify_components'](site,role,independent)
    for n,row in privileged.items(): K['transfer'](site,n,role,row)
    old,new,baseline,candidate=Q['projection'](offer,review,source,core_rows,independent)
    Q['A']['verify_source'](site,role,offer['id'],old)
    roots=sorted({n.split('/')[0] for n in set(old)|set(new)})
    need(roots and set(roots)<={'modules','templates'},'Unexpected module switch root')
    def affected(inv):
        return {n:r for n,r in inv.items() if n.split('/')[0] in roots}
    after_components={n:r for n,r in candidate.items() if n not in core_rows}
    before,after=affected(baseline),affected(candidate)
    W['verify_roots'](site,role,roots,before)
    return roots,before,after,independent,privileged,after_components
