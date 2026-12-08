#!/usr/bin/env python3
"""Read-only guest smoke of the real Veda site workspaces and shared assets."""
import argparse
import ssl
import urllib.parse
import urllib.request

parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument('origin')
parser.add_argument('--charts',action='store_true')
args=parser.parse_args()
p=urllib.parse.urlsplit(args.origin)
assert p.scheme=='https' and p.hostname and not p.username and not p.password and p.path in ('','/') and not p.query and not p.fragment
origin=args.origin.rstrip('/')
ctx=ssl.create_default_context()


def read(path):
    with urllib.request.urlopen(origin+path,timeout=20,context=ctx) as r:
        assert r.status==200 and urllib.parse.urlsplit(r.geturl()).netloc==p.netloc
        data=r.read(2*1024*1024+1)
        assert len(data)<=2*1024*1024
        return data


home=read('/?lang=ru')
assert all(('veda_tool='+mode).encode() in home for mode in ('visualizer','astronomy','astrology'))
visual=read('/?veda_tool=visualizer&lang=ru')
assert b'data-visualizer-panel' in visual and b'data-visualizer-save' not in visual
sky=read('/?veda_tool=astronomy&lang=ru')
assert b'veda-workspace' in sky and b'name="sky_latitude"' not in sky
charts=read('/?veda_tool=astrology&lang=ru')
assert b'veda-workspace' in charts and b'/vid/core.php?view=theme_manifest' not in charts
if args.charts:
    assert b'/astrology' in charts
    read('/astrology?lang=ru')
assert read('/templates/admin/assets/core/visualizer.css')
assert read('/templates/admin/assets/core/visualizer.js')
print('VEDA_PUBLIC_WORKSPACES_HTTPS_GUEST=PASS')
