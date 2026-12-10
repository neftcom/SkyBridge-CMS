#!/usr/bin/env python3
"""Isolated real DOM/SVG browser fixture; no ephemeris, database or live site."""
from pathlib import Path
import subprocess
from base64 import b64encode
import re
from playwright.sync_api import sync_playwright
from browser_runtime import executable
from veda_places_browser import LABELS, check_terrain_plan

ROOT=Path(__file__).resolve().parents[1]
PREFIX='/templates/admin/modules/veda/'
MARKUP=subprocess.check_output(['php','-r',
    '$visualizerWorkspaceLabels=array_fill_keys(explode(" ",$argv[1]),"Fixture");'
    '$visualizerGroundAvailable=true;require $argv[2];',LABELS,str(ROOT/(PREFIX[1:]+'workspace.php'))])
HTML=(b'<!doctype html><html lang="en"><meta charset="utf-8"><style>'+
      (ROOT/(PREFIX[1:]+'workspace.css')).read_bytes()+b'</style>'+MARKUP).decode('utf-8')
SCRIPT=b"""import {attachAnalysisViews} from '/templates/admin/modules/veda/analysis-views.js';
import {attachResultTabs} from '/templates/admin/modules/veda/result-tabs.js';
import {attachSpatialControls} from '/templates/admin/modules/veda/scene-controls.js';
import {attachTerrainPlan} from '/templates/admin/modules/veda/terrain-plan.js';
import {defaultSpatialLayers} from '/templates/admin/modules/veda/renderer-shared.js';
const hash='a'.repeat(64),point=(id,position)=>({id,position:position.map(String)});
const faces=[{id:'face-0',a:0,b:1,c:2,color:'#668b63'},{id:'face-1',a:3,b:4,c:5,color:'#668b63'}];
const model={observation:{display_radius_m:'5000',terrain_surface:{faces:2,source_sha256:hash,dataset_sha256:hash}},legend:[],samples:[],
 local:{format:1,frame:'local-ENU-m',model_sha256:hash,dataset_sha256:hash,
 camera:{position:['100','200','300'],target:['0','0','0'],up:['0','0','1']},points:[point('observer',[10,20,5])],paths:[],
 surface:{frame:'local-ENU-m',source_sha256:hash,vertices:[[10,20,5],[110,20,15],[10,120,25],[210,120,-5],[310,120,10],[210,220,35]].map(p=>p.map(String)),faces}},
 earth:{surface:{source_sha256:hash,faces:structuredClone(faces)}}};
const root=document.querySelector('[data-visualizer-workspace]'),abort=new AbortController();let selected=null,changes=0;
const adapter=()=>{let mask=defaultSpatialLayers();return {setSpatialLayers(v){mask={...v};return true;},spatialLayers:()=>({...mask}),selected:()=>selected,timeObjects:()=>[],resize(){}};};
const earth=adapter(),local=adapter(),presentation=attachSpatialControls(root,earth,local,abort.signal);
const select=id=>{selected=id;changes++;root.dispatchEvent(new Event('veda:selection'));};
const results=attachResultTabs(root,abort.signal),views=attachAnalysisViews(root,model,[earth,local],results,presentation,select,abort.signal);
const ground=attachTerrainPlan(root,model,local,select,abort.signal);
window.fixture={models:model,views,results,presentation,ground,selected:()=>selected,changes:()=>changes,remountMismatch(){abort.abort();const other=structuredClone(model);other.earth.surface.source_sha256='b'.repeat(64);const a=new AbortController();return attachTerrainPlan(root,other,local,select,a.signal)===null;}};
"""

def module_url(source,path):
    # Local module graph, embedded as data URLs. No HTTP navigation or
    # vendor startup is required for this isolated presentation fixture.
    def replace(match):
        spec=match.group(1)
        resolved=ROOT/spec[1:] if spec.startswith('/') else (path.parent/spec).resolve()
        assert resolved.is_relative_to(ROOT) and resolved.suffix=='.js',resolved
        return "from '"+module_url(resolved.read_text(),resolved)+"'"
    source=re.sub(r"from '([^']+)'",replace,source)
    return 'data:text/javascript;base64,'+b64encode(source.encode()).decode('ascii')

SCRIPT_URL=module_url(SCRIPT.decode(),ROOT/'fixture.js')

with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    try:
        for width in (1200,390):
            page=browser.new_page(viewport={'width':width,'height':900});errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)));page.route('**/*',lambda route:route.abort())
            page.set_content(HTML);page.evaluate('(url)=>import(url)',SCRIPT_URL)
            page.wait_for_function('() => !!window.fixture')
            page.locator('[data-display-menu] > summary').click()
            page.locator('[data-view-tab="ground"]').click()
            assert page.locator('[data-result-panel="ground"]').is_visible()
            check_terrain_plan(page,2)
            before=page.locator('[data-terrain-plan-object="face-0"]').get_attribute('points')
            contours=page.locator('[data-terrain-contour]')
            assert contours.count()>0 and contours.first.is_visible()
            assert contours.first.evaluate("e=>getComputedStyle(e).vectorEffect")=='non-scaling-stroke'
            assert contours.first.evaluate("e=>getComputedStyle(e).strokeLinejoin")=='round'
            toggle=page.locator('[data-terrain-contours]')
            toggle.uncheck();assert not contours.first.is_visible()
            toggle.check();assert contours.first.is_visible()
            page.locator('[data-terrain-plan-nav="in"]').click()
            assert page.evaluate('() => fixture.ground.view().zoom')==1
            assert page.locator('[data-terrain-plan-object="face-0"]').get_attribute('points')!=before
            page.locator('[data-terrain-plan-nav="e"]').click()
            assert page.evaluate('() => fixture.ground.view().e')>0
            page.locator('[data-terrain-plan-nav="reset"]').click()
            assert page.locator('[data-terrain-plan-object="face-0"]').get_attribute('points')==before
            p=page.locator('[data-terrain-plan-object="face-1"]');p.click()
            assert page.evaluate('() => fixture.selected()')=='face-1'
            assert page.locator('[data-terrain-plan-face]').input_value()=='face-1'
            assert page.evaluate('() => document.documentElement.scrollWidth <= innerWidth+1')
            page.locator('[data-view-tab="horizontal"]').click()
            assert not page.locator('[data-terrain-plan-svg]').is_visible()
            page.locator('[data-view-tab="ground"]').click()
            assert page.locator('[data-terrain-plan-face]').input_value()=='face-1'
            assert page.evaluate('() => fixture.remountMismatch()')
            assert not page.locator('[data-terrain-plan-svg]').is_visible()
            assert page.locator('[data-terrain-plan-missing]').is_visible()
            assert page.locator('[data-terrain-plan-vertices] tr').count()==0
            assert page.locator('[data-terrain-plan-face]').is_disabled()
            assert not errors,errors
            page.close()
            print(f'VEDA_TERRAIN_PLAN_ISOLATED_BROWSER=PASS width={width}')
    finally:browser.close()
