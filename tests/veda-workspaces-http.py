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
        final=urllib.parse.urlsplit(r.geturl())
        assert r.status==200 and final.netloc==p.netloc and not final.path.startswith('/vid/')
        if 'veda_tool=' in path:
            assert 'geolocation=(self)' in (r.headers.get('Permissions-Policy') or ''), 'Observer location policy'
        data=r.read(2*1024*1024+1)
        assert len(data)<=2*1024*1024
        return data


home=read('/?lang=ru')
assert b'data-veda-home-astrology' in home and b'veda_tool=astrology' in home
assert b'veda_tool=visualizer' not in home and b'veda_tool=astronomy' not in home
visual=read('/?veda_tool=visualizer&lang=ru')
assert b'data-veda-observer' in visual and b'data-visualizer-save' not in visual and b'/vid/module.php?module=veda' not in visual
assert b'name="sky_latitude"' not in visual, 'Guest has no calculation grant'
sky=read('/?veda_tool=astronomy&lang=ru')
assert b'data-veda-observer' in sky and b'name="sky_latitude"' not in sky
charts=read('/?veda_tool=astrology&lang=ru')
assert b'data-veda-observer' in charts and b'name="sky_latitude"' not in charts and b'/vid/core.php?view=theme_manifest' not in charts
if args.charts:
    read('/astrology?lang=ru')
assert read('/templates/admin/assets/core/visualizer.css')
assert read('/templates/admin/assets/core/visualizer.js')
assert read('/templates/admin/modules/veda/observer-location.js')
print('VEDA_PUBLIC_WORKSPACES_HTTPS_GUEST=PASS')
