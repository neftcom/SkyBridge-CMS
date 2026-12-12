"""Isolated Chromium fallback projection regression and optional A/B benchmark."""
import argparse
import base64
import hashlib
import json
from pathlib import Path

from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium

ROOT = Path(__file__).resolve().parents[1]
MODULE = '/templates/admin/modules/veda/orbit-sphere.js'

CHECK = r'''async ({optimized, benchmark,moduleURL,mapBase64,mapDigest}) => {
    const {mountOrbitSphere}=await import(moduleURL);
    const check=(condition,message)=>{if(!condition)throw Error(message);};
    document.body.innerHTML=`<section><div class="veda-camera-overlay" hidden>
        <input type="range" min="0" max="1000" data-earth-zoom>
        <button data-earth-zoom-step="1"></button><button data-earth-zoom-step="-1"></button>
        <button data-earth-view="overview"></button><button data-earth-view="local"></button></div>
        <input type="range" min="0" max="60" value="0" data-time-index><span data-time-label></span><div id="host"></div></section>`;
    const root=document.querySelector('section'),host=root.querySelector('#host'),index=root.querySelector('[data-time-index]'),
        clock=root.querySelector('[data-time-label]'),slider=root.querySelector('[data-earth-zoom]');
    const R=6378137,points=[{id:'observer',position:[R,0,0]}],styles=[],frames=[];
    for(let i=0;i<60;i++){
        const objects=[];
        for(let j=0;j<10;j++){
            const angle=(j*36+i*3)*Math.PI/180,id='sky-point-'+i+'-'+j;
            points.push({id,position:[R+R*Math.cos(angle),R*Math.sin(angle),R*Math.sin(j+i*.05)*.35]});
            styles.push({id,color:j%2?'#ab6814':'#254a79',label:'Body '+j});objects.push({panel:0,object_id:id});
        }
        frames.push({objects});
    }
    const model={earth:{points,appearance:{points:styles}},timeline:{frames},
        observation:{mode:'topocentric-geometric',observer:{latitude:0,longitude:0}}};
    // Control the delivery of the real, digest-checked land map and run exactly
    // one requested draw per test step. The SVG and MutationObserver are native.
    let pending=null,serial=0;
    window.requestAnimationFrame=fn=>{pending=fn;return ++serial;};
    window.cancelAnimationFrame=()=>{pending=null;};
    const flush=()=>{check(pending,'expected scheduled draw');const fn=pending;pending=null;fn(performance.now());};
    // about:blank has no SubtleCrypto. Python independently checks the pinned
    // map digest; this test double admits only those exact fixture bytes.
    const map=Uint8Array.from(atob(mapBase64),c=>c.charCodeAt(0));
    if(!crypto.subtle)Object.defineProperty(crypto,'subtle',{value:{async digest(algorithm,bytes){
        check(algorithm==='SHA-256'&&bytes.length===map.length&&bytes.every((v,i)=>v===map[i]),'exact map bytes');
        return Uint8Array.from(mapDigest.match(/../g),v=>parseInt(v,16)).buffer;
    }}});
    let release;
    const gate=new Promise(resolve=>{release=resolve;});
    window.fetch=async (url,{signal}={})=>{check(url.endsWith('/earth-land.svg'),'local map request');await gate;if(signal?.aborted)throw Error('aborted');return new Response(map);};
    const view=mountOrbitSphere(root,host,model,'Orbit fixture');
    const svg=host.querySelector('svg'),paths=[...svg.querySelectorAll(':scope > path')],dots=svg.querySelector(':scope > g');
    const geometry=()=>paths.map(p=>p.getAttribute('d'));
    const staticValues=()=>JSON.stringify(geometry());
    const bodyValues=()=>dots.innerHTML;
    const shots=[];let priorGeometry=null;
    const save=()=>{
        const g=staticValues();
        shots.push([g===priorGeometry?null:g,dots.innerHTML,svg.querySelector(':scope > circle').outerHTML,
            svg.querySelector('[data-orbit-observer]').outerHTML,slider.value,[...root.querySelectorAll('button')].map(b=>b.disabled)]);
        priorGeometry=g;
    };
    const time=async n=>{index.value=String(n);clock.textContent='Frame '+n;await Promise.resolve();flush();};
    const arrow=key=>{svg.dispatchEvent(new KeyboardEvent('keydown',{key,bubbles:true}));flush();};
    const zoom=n=>{slider.value=String(n);slider.dispatchEvent(new Event('input',{bubbles:true}));flush();};
    check(paths.length===3&&paths[0].getAttribute('d')&&paths[1].getAttribute('d')&&!paths[2].getAttribute('d'),'initial geometry');save();
    const initial=staticValues(),firstBodies=bodyValues();await time(1);
    check(staticValues()===initial&&bodyValues()!==firstBodies,'time changes bodies, not projection');save();
    const beforeLand=bodyValues();release();
    for(let i=0;i<200&&!pending;i++)await new Promise(r=>setTimeout(r,10));
    flush();check(paths[2].getAttribute('d').length>1000&&bodyValues()===beforeLand,'late verified map');save();
    const projected=staticValues();let writes=0,bodyResets=0;
    const oldSet=Element.prototype.setAttribute,oldReplace=dots.replaceChildren.bind(dots);
    Element.prototype.setAttribute=function(k,v){if(k==='d'&&paths.includes(this))++writes;return oldSet.call(this,k,v);};
    dots.replaceChildren=(...args)=>{++bodyResets;return oldReplace(...args);};
    const order=[...Array(60).keys(),...Array(60).keys()].map((n,i)=>i<60?n:59-n);
    for(const n of order){await time(n);check(staticValues()===projected,'fixed camera geometry '+n);save();}
    const counts={time_updates:order.length,path_writes:writes,body_replacements:bodyResets};
    if(optimized)check(writes===0&&bodyResets===119,'exact invalidation at fixed camera');
    const same=[...dots.children];await time(0);
    if(optimized)check(same.every((v,i)=>v===dots.children[i]),'same frame retains objects');save();
    const beforePreview=staticValues();view.setPreviewLocation({latitude:44,longitude:120});flush();
    check(staticValues()===beforePreview,'preview only moves observer');save();
    view.setPreviewLocation(null);flush();check(svg.querySelector('[data-orbit-observer]').getAttribute('visibility')==='hidden','clear observer');save();
    view.setPreviewLocation({latitude:44,longitude:120});flush();save();
    const beforeMove=staticValues();arrow('ArrowRight');check(staticValues()!==beforeMove,'camera rotation invalidates paths');save();
    arrow('ArrowUp');save();zoom(700);check(slider.value==='700','zoom');save();
    root.querySelector('[data-earth-view="local"]').click();flush();check(slider.value==='500','positioning');save();
    root.querySelector('[data-earth-view="overview"]').click();flush();check(slider.value==='300','overview');save();
    await time(60);check(!dots.children.length,'missing frame clears bodies');save();await time(0);check(dots.children.length,'return to frame');save();
    Element.prototype.setAttribute=oldSet;dots.replaceChildren=oldReplace;
    const samples=[];
    if(benchmark){
        const run=async()=>{const t=performance.now();for(let i=0;i<240;i++)await time(i%60);return performance.now()-t;};
        await run();for(let i=0;i<7;i++)samples.push(await run());samples.sort((a,b)=>a-b);
    }
    view.setPreviewLocation({latitude:0,longitude:0});check(pending,'dispose has queued draw');view.dispose();
    check(!pending&&!host.querySelector('svg'),'dispose cancels draw');clock.textContent='disposed';await Promise.resolve();check(!pending,'dispose disconnects clock');
    // A replacement workspace has independent geometry and frame ownership.
    const next=mountOrbitSphere(root,host,{sky:[{label:'New',vector:[1,0,0]}]},'Replacement');
    check(host.querySelector('svg').getAttribute('aria-label')==='Replacement','new mount');next.dispose();
    return {...counts,comparisons:shots.length,shots,
        benchmark_ms:samples.length?samples[3]:null,benchmark_updates:samples.length?240:0};
}'''


def run(browser, reference, benchmark):
    page = browser.new_page()
    def url(source):
        return 'data:text/javascript;base64,' + base64.b64encode(source.encode('utf-8')).decode('ascii')
    assets = ROOT / 'templates/admin/assets'
    camera = url((assets / 'core/visualizer-cesium-camera.js').read_text(encoding='utf-8'))
    renderer = url((assets / 'spatial/renderer-location.js').read_text(encoding='utf-8').replace('../core/visualizer-cesium-camera.js', camera))
    basemap = url((assets / 'position/earth-basemap.js').read_text(encoding='utf-8'))
    module = (reference or ROOT / MODULE.lstrip('/')).read_text(encoding='utf-8')
    module_url = url(module.replace('./renderer-location.js', renderer).replace('../../assets/position/earth-basemap.js', basemap))
    map_bytes = (assets / 'position/earth-land.svg').read_bytes()
    digest = hashlib.sha256(map_bytes).hexdigest()
    assert digest == '1039da9f4f74177982082213ed5e12b0482f9c5fd6dbfb8f2b3475b4fcbb489f'
    try:
        page.route('**/*', lambda route: route.abort())
        page.set_content('<!doctype html><meta charset="utf-8"><body></body>')
        result = page.evaluate(CHECK, {'optimized': not reference, 'benchmark': benchmark, 'moduleURL': module_url,
                                       'mapBase64': base64.b64encode(map_bytes).decode('ascii'), 'mapDigest': digest})
        shots = result.pop('shots')
        result['digest'] = hashlib.sha256(json.dumps(shots, ensure_ascii=False).encode('utf-8')).hexdigest()
        return result
    finally:
        page.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--benchmark', action='store_true')
    parser.add_argument('--reference', type=Path, help='Pre-optimization orbit-sphere.js')
    args = parser.parse_args()
    with sync_playwright() as pw:
        browser = launch_chromium(pw)
        try:
            before = run(browser, args.reference, args.benchmark) if args.reference else None
            after = run(browser, None, args.benchmark)
            if before:
                assert before['digest'] == after['digest'], (before, after)
                print('VEDA_ORBIT_BEFORE=' + json.dumps(before))
            print('VEDA_ORBIT_AFTER=' + json.dumps(after))
            print('VEDA_ORBIT_SPHERE_DOM=PASS Chromium ' + browser.version)
        finally:
            browser.close()


if __name__ == '__main__':
    main()
