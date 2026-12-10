#!/usr/bin/env python3
"""Real DOM/SVG check for the native-cell diagram, independent of WebGL."""
from base64 import b64encode
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
from browser_runtime import executable

ROOT=Path(__file__).resolve().parents[1]
UI=ROOT/'templates/admin/modules/veda'
def url(s):return 'data:text/javascript;base64,'+b64encode(s.encode()).decode('ascii')
metrics=url((UI/'terrain-metrics.js').read_text())
gradient=url((UI/'terrain-gradient-map.js').read_text().replace("'./terrain-metrics.js'",repr(metrics)))
markup=subprocess.check_output(['php','-r',
    '$vw=static fn(string $k):string=>htmlspecialchars($k,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8");require $argv[1];require $argv[2];',
    str(UI/'terrain-gradient-map.php'),str(UI/'terrain-metrics.php')]).decode()
html=('<!doctype html><meta charset="utf-8"><style>body{margin:8px}.wide{min-width:0}.table-wrap{overflow:auto;max-width:100%}'
    +(UI/'workspace.css').read_text()+'</style><div id="root"><label><input type="checkbox" data-native-gradient-arrows checked>Arrows</label>'+markup+'</div>')
source='a'*64;dataset='b'*64

def model(rows,cols):
    cells=[]
    for r in range(rows):
        for c in range(cols):
            value=(r*cols+c)%3
            cells.append({'row':r,'column':c,'center':{'latitude':str(r/1000),'longitude':str(c/1000)},
                'state':'nodata' if value==2 else 'ok','center_height_m':None if value==2 else '100',
                'slope_degrees':['20','0',None][value],'aspect_degrees':['90',None,None][value]})
    known=sum(c['state']=='ok' for c in cells);flat=sum(c['slope_degrees']=='0' for c in cells)
    return {'native_terrain_metrics':{'format':1,'plan_sha256':'c'*64,'dataset_sha256':dataset,'source_sha256':source,'result_sha256':'d'*64,
        'viewport':{'row_start':0,'row_end':rows,'column_start':0,'column_end':cols},'total_cells':len(cells),'available_cells':known,
        'flat_cells':flat,'state':'complete' if known==len(cells) else 'partial','cells':cells},
        'observation':{'terrain_surface':{'source_sha256':source,'dataset_sha256':dataset}},'local':{'surface':{'source_sha256':source}},'earth':{'surface':{'source_sha256':source}}}

with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    try:
        for width in (1200,390):
            page=browser.new_page(viewport={'width':width,'height':900});errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)));page.route('**/*',lambda route:route.abort())
            page.set_content(html)
            page.evaluate('''async ([metrics,gradient,model])=>{
                const {attachNativeTerrainMetrics}=await import(metrics),{attachNativeGradientMap}=await import(gradient),root=document.querySelector('#root');
                root.querySelector('[data-view-panel="gradients"]').hidden=false;
                let controller=null;window.show=m=>{controller?.abort();controller=new AbortController();attachNativeTerrainMetrics(root,m);window.diagram=attachNativeGradientMap(root,m,controller.signal);};show(model);
            }''',[metrics,gradient,model(2,3)])
            assert page.locator('[data-gradient-cell]').count()==6
            assert page.locator('[data-gradient-arrow]').count()==4
            assert page.locator('[data-gradient-flat]').count()==2 and page.locator('[data-gradient-missing]').count()==2
            page.locator('[data-gradient-cell="1/0"] rect').click()
            assert page.locator('[data-gradient-chooser]').input_value()=='1/0'
            assert page.locator('[data-native-cell-active]').inner_text().startswith('1/0')
            page.locator('[data-gradient-chooser]').select_option('0/1')
            assert page.locator('[data-gradient-cell="0/1"]').get_attribute('data-gradient-active')==''
            toggle=page.locator('[data-native-gradient-arrows]');toggle.uncheck()
            assert not page.locator('[data-gradient-arrow]').first.is_visible() and page.locator('[data-gradient-flat]').first.is_visible()
            toggle.check();assert page.locator('[data-gradient-arrow]').first.is_visible()
            page.evaluate('(m)=>show(m)',model(1,256))
            assert page.locator('[data-gradient-cell]').count()==256
            assert page.evaluate('() => document.documentElement.scrollWidth <= innerWidth+1')
            assert page.locator('[data-gradient-scroll]').evaluate('(e)=>e.scrollWidth>e.clientWidth')
            bad=model(2,3);bad['earth']['surface']['source_sha256']='f'*64
            page.evaluate('(m)=>show(m)',bad)
            assert not page.locator('[data-gradient-scroll]').is_visible() and page.locator('[data-gradient-cell]').count()==0
            assert page.locator('[data-gradient-chooser]').is_disabled() and toggle.is_disabled()
            assert page.locator('[data-native-cell-active]').count()==0
            assert not errors,errors
            page.close();print(f'VEDA_NATIVE_GRADIENT_BROWSER=PASS width={width}')
    finally:browser.close()
