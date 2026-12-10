#!/usr/bin/env python3
"""Real DOM/navigation qualification of the common Veda terrain-detail panel."""
from base64 import b64encode
from html import escape
import json
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
from browser_runtime import executable

ROOT=Path(__file__).resolve().parents[1]
UI=ROOT/'templates/admin/modules/veda'
def url(s):return 'data:text/javascript;base64,'+b64encode(s.encode()).decode('ascii')
core=url((ROOT/'templates/admin/assets/core/terrain-region-selection.js').read_text())
windows=url((UI/'terrain-solar-windows.js').read_text())
transport=url((UI/'viewport-transport.js').read_text().replace("'../../assets/core/terrain-region-selection.js'",repr(core)))
detail=url((UI/'terrain-detail.js').read_text().replace("'../../assets/core/terrain-region-selection.js'",repr(core))
           .replace("'./terrain-solar-windows.js'",repr(windows)).replace("'./viewport-transport.js'",repr(transport)))
markup=subprocess.check_output(['php','-r',
    '$vw=static fn(string $k):string=>htmlspecialchars($k,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8");require $argv[1];',
    str(UI/'terrain-detail.php')]).decode()
h='a'*64
view=dict(column_start=0,column_end=32,row_start=0,row_end=32)
region=dict(columns=33,rows=33)
faces=[]
for y in range(0,32,2):
    for x in range(0,32,2):
        a=y*33+x;b=a+2;c=a+66;d=c+2;faces.extend([[a,b,d],[a,d,c]])
epochs=[1000,4600,8199]
q=dict(mode='both',start_utc=1000,end_utc_exclusive=8200,step_seconds=3600,epochs=epochs,distances_m=['25','50'])
receipt=dict(source_sha256=h,dataset_sha256=h,stride=2,represented_cells=1024,omitted_cells=0,faces=len(faces))
common=dict(plan_sha256=h,dataset_sha256=h,source_sha256=h,viewport=view,total_cells=1024)
packet=dict(common,format=1,observation_sha256=h,region=region,stride=2,represented_cells=1024,omitted_cells=0,faces=len(faces),solar=q)
model=dict(terrain_detail=packet,observation=dict(terrain_surface=receipt),binding=dict(observation_sha256=h),
           native_terrain_metrics=common,native_terrain_solar=dict(q,**common,observation_sha256=h,state='budget'),
           local=dict(surface=dict(source_sha256=h)),earth=dict(surface=dict(source_sha256=h)),
           timeline=dict(frames=[dict(epoch=t) for t in epochs]))
def attr(x):return escape(json.dumps(x,separators=(',',':')),quote=True)
buttons=''.join('<button name="region_navigation" value="'+a+'">'+a+'</button>' for a in
                ('zoom-in','zoom-out','left','right','up','down','reset'))
html=('<!doctype html><meta charset="utf-8"><style>body{margin:8px}.wide{min-width:0}.workspace{display:block}'
      +(UI/'workspace.css').read_text()+'</style><section data-veda-observer data-region-terrain>'
      '<form id="owner" data-region-navigation-form><input name="sky_region_plan" type="hidden" value="'+h+'">'
      '<input name="region_viewport" type="hidden" value="'+attr(view)+'"><input name="region_spec" type="hidden" value="'+attr(dict(region=region))+'">'
      '<input name="region_stride" value="0" type="hidden"><input name="sky_latitude" value="0">'
      '<input name="sky_section_time" value="2000-01-01T00:00:00">'
      '<div data-region-navigation-controls><div data-region-ground-navigator hidden><svg viewBox="0 0 100 100" width="300" height="140">'
      '<rect data-region-ground-box/></svg><output data-region-ground-size></output></div>'+buttons+'</div>'
      '<button type="button" data-region-camera-fit="'+attr(faces)+'" data-source-sha256="'+h+'">Fit</button></form>'
      '<div id="root" data-active-view="solar" class="workspace">'+markup+
      '<div data-solar-map-scroll class="veda-gradient-scroll"><svg viewBox="0 0 1712 1712" width="1712" height="1712">'
      '<g data-native-solar-cell="0/0"><rect width="52" height="52"/><text x="10" y="20">0.5</text></g></svg></div>'
      '</div></section>')
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    try:
        for width in (1200,390):
            page=browser.new_page(viewport={'width':width,'height':900});errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)));page.route('**/*',lambda route:route.abort())
            page.set_content(html)
            page.evaluate('''async ([module,model])=>{
                const {attachTerrainDetail}=await import(module),root=document.querySelector('#root'),form=document.querySelector('form');
                window.nav=document.querySelector('[data-region-navigation-controls]');window.requests=[];
                form.addEventListener('cms:region-viewport-request',e=>{e.preventDefault();requests.push(e.detail.viewport);});
                form.addEventListener('submit',e=>{e.preventDefault();throw Error('Unexpected full request');});
                const a={selected:()=>null},plan={view:()=>({zoom:1}),visibleFaces:()=>['face-0','face-1']};
                window.stopDetail=new AbortController();window.ui=attachTerrainDetail(root,model,a,plan,stopDetail.signal);
                window.view=k=>{root.dataset.activeView=k;root.dispatchEvent(new Event('veda:analysis-view'));};
            }''',[detail,model])
            assert page.evaluate('() => !!ui')
            page.locator('[data-terrain-detail] > summary').click()
            assert page.evaluate("""() => nav.parentNode.hasAttribute('data-terrain-detail-navigation')&&
                nav.querySelector('button').form===document.querySelector('form')""")
            assert page.locator('[data-terrain-detail-summary]').inner_text()=='terrain_detail_overview · 2 · 1024 / 1024'
            assert page.locator('[data-terrain-detail-status]').inner_text()=='terrain_detail_budget'
            page.locator('[data-terrain-detail-refine]').click()
            assert page.evaluate('() => requests.at(-1)')==dict(column_start=8,column_end=24,row_start=8,row_end=24)
            page.locator('button[name="region_navigation"][value="zoom-in"]').click()
            assert page.evaluate('() => requests.at(-1)')==dict(column_start=3,column_end=28,row_start=3,row_end=28)
            assert page.locator('button[name="region_navigation"][value="reset"]').is_disabled()
            page.evaluate("() => view('ground')")
            page.locator('[data-terrain-detail-refine]').click()
            assert page.evaluate('() => requests.at(-1)')==dict(column_start=0,column_end=2,row_start=0,row_end=2)
            page.evaluate("() => view('solar')")
            density=page.locator('[data-terrain-map-density-choice]')
            assert density.is_visible() and density.input_value()=='fit'
            page.wait_for_function("() => document.documentElement.scrollWidth <= innerWidth+1")
            if width==390:
                page.wait_for_function("() => document.querySelector('[data-solar-map-scroll]>svg').dataset.cellLabels==='compact'")
                assert not page.locator('[data-native-solar-cell] text').is_visible()
            density.select_option('cells')
            page.wait_for_function("() => document.querySelector('[data-solar-map-scroll]>svg').dataset.cellLabels==='full'")
            assert page.locator('[data-native-solar-cell] text').is_visible()
            assert page.evaluate('() => document.documentElement.scrollWidth <= innerWidth+1')
            page.evaluate("() => document.querySelector('[data-region-camera-fit]').setAttribute('aria-busy','true')")
            assert page.locator('[data-terrain-detail-refine]').is_disabled()
            page.evaluate("() => document.querySelector('[data-region-camera-fit]').removeAttribute('aria-busy')")
            assert page.locator('[data-terrain-detail-refine]').is_enabled()
            page.locator('input[name="sky_latitude"]').fill('1')
            assert page.locator('[data-terrain-detail-refine]').is_disabled()
            assert page.locator('[data-terrain-detail-status]').inner_text()=='terrain_detail_stale'
            page.evaluate('() => stopDetail.abort()')
            assert page.evaluate("""() => nav.parentNode===document.querySelector('form')&&
                nav.querySelector('button').form===document.querySelector('form')""")
            assert page.locator('[data-terrain-detail]').is_hidden()
            assert not errors,errors
            page.close();print(f'VEDA_TERRAIN_DETAIL_BROWSER=PASS width={width} shared navigator, budget, density, busy/stale and restore')
    finally:browser.close()
