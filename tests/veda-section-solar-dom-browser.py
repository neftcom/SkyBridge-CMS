"""Isolated Chromium test; --reference PATH compares the previous module."""
import argparse
import base64
import json
from pathlib import Path
from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium

MODULES = Path(__file__).resolve().parents[1] / 'templates/admin/modules/veda'
CHECK = r'''async ({reference, benchmark, locale, moduleURL}) => {
    const {attachSectionSolarTimeline,sectionSolarPacket,sectionSolarPlot,sectionSolarBoundaries}=await import(moduleURL);
    const check=(ok,message)=>{if(!ok)throw Error(message);};
    const equal=(a,b,message)=>check(JSON.stringify(a)===JSON.stringify(b),message);
    const labels={'sampled-clear':'clear','sampled-obstructed':'shadow','sampled-contact':'contact',unknown:'unknown'};
    const digest='a'.repeat(64),engine={provider:'fixture'};
    const points=Array.from({length:33},(_,i)=>({point_id:i%9===4?null:'section-point-'+i,
        distance_m:String((i-16)*250.1234),height_m:i%9===4?null:String(1000+i*.125),
        latitude:'51',longitude:'5',state:i%9===4?'nodata':'ok'}));
    const section={samples:new Map(points.filter(p=>p.point_id).map(p=>[p.point_id,[0,0,0]]))};
    const epochs=Array.from({length:60},(_,i)=>1767225600+i*60);
    const frames=epochs.map((epoch,i)=>{
        const rows=points.map((p,j)=>{
            const state=p.point_id?['sampled-clear','sampled-obstructed','sampled-contact','unknown'][Math.floor((i+j*2)/7)%4]:'unknown';
            const known=state!=='unknown';
            return {solar_state:state,solar_altitude_degrees:known?String(20+i*.125):null,
                solar_azimuth_degrees:known?String(90+i*.25):null,maximum_sampled_altitude_degrees:known?String(j*.125):null,
                sampled_clearance_degrees:known?String(state==='sampled-clear'?15:state==='sampled-contact'?0:-5):null,
                peak_distance_m:known?'100':null,available_samples:known?2:0};
        });
        return {epoch,result_sha256:i%2?'b'.repeat(64):digest,rows,boundaries:sectionSolarBoundaries(rows)};
    });
    const packet={format:1,plan_sha256:digest,dataset_sha256:digest,terrain_sha256:digest,section_sha256:digest,
        track_sha256:digest,observation_sha256:digest,engine,bearing:90,epochs,points,state:'ready',distances_m:['25','100'],frames,
        cache:{hits:30,computed:29,stored:29}};
    const models={observation:{mode:'topocentric-geometric',terrain_sha256:digest,section_sha256:digest,track_sha256:digest,
        terrain_surface:{dataset_sha256:digest},engine},binding:{observation_sha256:digest},
        timeline:{frames:epochs.map(epoch=>({epoch}))},section_solar_timeline:packet};
    check(sectionSolarPacket(models,section,90)===packet,'fixture packet admission');
    document.documentElement.lang=locale;
    document.body.innerHTML=`<div data-veda-observer><form data-region-navigation-form><input name="sky_latitude"><input name="other"></form>
        <section><input type="checkbox" data-section-shadow-toggle><div data-section-shadow-legend><span data-section-shadow-time></span></div>
        <div data-section-shadow-results><p data-section-shadow-status></p><table data-section-shadow-table><tbody data-section-shadow-rows></tbody></table>
        <div data-section-shadow-boundaries><ul></ul></div><p data-section-shadow-source></p></div></section></div>`;
    const root=document.querySelector('section'),host=root.querySelector('[data-section-shadow-results]');
    Object.assign(host.dataset,{states:JSON.stringify(labels),limit:'limit',unavailable:'unavailable',stale:'stale',cacheReuse:'reuse',cacheComputed:'computed'});
    const tbody=root.querySelector('tbody'),list=root.querySelector('ul'),table=root.querySelector('table'),
        boundary=root.querySelector('[data-section-shadow-boundaries]'),toggle=root.querySelector('input'),legend=root.querySelector('[data-section-shadow-legend]'),
        status=root.querySelector('[data-section-shadow-status]'),source=root.querySelector('[data-section-shadow-source]'),time=root.querySelector('[data-section-shadow-time]');
    const controller=new AbortController();let index=0,changes=0;
    const view=attachSectionSolarTimeline(root,models,section,90,{index:()=>index},controller.signal,()=>changes++);
    check(view&&toggle.checked&&!toggle.disabled,'initial controls');
    const fmt=new Intl.NumberFormat(locale,{maximumFractionDigits:4,useGrouping:false}),number=v=>v===null?'—':fmt.format(Number(v));
    const snapshot=()=>({rows:[...tbody.rows].map(tr=>[...tr.cells].map(td=>td.textContent)),boundaries:[...list.children].map(n=>n.textContent),
        status:status.textContent,time:time.textContent,source:source.textContent,hidden:[table.hidden,boundary.hidden,legend.hidden]});
    const expected=f=>({rows:f.rows.map((r,i)=>[number(points[i].distance_m),number(points[i].height_m),number(r.solar_altitude_degrees),
        number(r.solar_azimuth_degrees),number(r.maximum_sampled_altitude_degrees),number(r.sampled_clearance_degrees),number(r.peak_distance_m),r.available_samples+' / 2',labels[r.solar_state]]),
        boundaries:f.boundaries.map(([a,b])=>number(points[a].distance_m)+' – '+number(points[b].distance_m)+' m · '+labels[f.rows[a].solar_state]+' → '+labels[f.rows[b].solar_state]),
        status:new Date(f.epoch*1000).toISOString(),time:new Date(f.epoch*1000).toISOString(),
        source:'SHA-256 · '+f.result_sha256+' · DEM '+digest+' · reuse: 30 / 59 · computed: 29',hidden:[false,!f.boundaries.length,!toggle.checked]});
    let creates=0,replacements=0;const create=document.createElement.bind(document),replace=tbody.replaceChildren.bind(tbody);
    document.createElement=(tag,...args)=>{if(['tr','td','li'].includes(tag))creates++;return create(tag,...args);};
    tbody.replaceChildren=(...args)=>{replacements++;return replace(...args);};
    let first=null;
    const order=[...epochs.keys(),...epochs.keys()].map((i,j)=>j<60?i:59-i);
    for(const i of order){index=i;const plot=view.update();equal(snapshot(),expected(frames[i]),'visible parity '+locale+' '+i);
        equal([...plot.points],[...sectionSolarPlot(packet,frames[i]).points],'plot parity');equal(plot.boundaries,sectionSolarPlot(packet,frames[i]).boundaries,'plot boundaries');
        if(!first)first=[...tbody.rows];else if(!reference)check(first.every((r,j)=>r===tbody.rows[j]),'stable row identity');}
    const counts={created_elements:creates,table_replacements:replacements,updates:order.length};
    if(!reference){check(replacements===1,'table constructed once');check(creates<500,'bounded element creation');}
    const unchanged=snapshot(),prior=creates;view.update();equal(snapshot(),unchanged,'same frame');check(creates===prior,'same frame no allocation');
    toggle.checked=false;toggle.dispatchEvent(new Event('change'));check(changes===1&&view.update()===null&&legend.hidden,'layer off');
    toggle.checked=true;toggle.dispatchEvent(new Event('change'));check(changes===2&&view.update()&&!legend.hidden,'layer on');
    // Remove instrumentation before measuring the synchronous update cost.
    document.createElement=create;tbody.replaceChildren=replace;
    const times=[];
    if(benchmark){
        const run=()=>{const start=performance.now();for(let j=0;j<2;j++)for(const i of order){index=i;view.update();}return performance.now()-start;};
        run();for(let j=0;j<7;j++)times.push(run());times.sort((a,b)=>a-b);
    }
    index=-1;check(view.update()===null&&tbody.rows.length===0&&list.children.length===0&&table.hidden,'missing frame clears');
    index=10;check(view.update(),'return to frame');equal(snapshot(),expected(frames[10]),'rebuild after clear');
    root.parentElement.querySelector('[name=other]').dispatchEvent(new Event('change',{bubbles:true}));check(view.update(),'unrelated change');
    root.parentElement.querySelector('[name=sky_latitude]').dispatchEvent(new Event('input',{bubbles:true}));
    check(toggle.disabled&&view.update()===null&&status.textContent==='stale'&&table.hidden&&tbody.rows.length===0,'physical invalidation');
    controller.abort();check(toggle.disabled&&!toggle.checked&&view.update()===null&&status.textContent==='unavailable'&&list.children.length===0,'abort clears');
    const unavailable=structuredClone(models);Object.assign(unavailable.section_solar_timeline,{state:'budget',frames:[],distances_m:[]});delete unavailable.section_solar_timeline.cache;
    const other=new AbortController();const denied=attachSectionSolarTimeline(root,unavailable,section,90,{index:()=>0},other.signal,()=>{});
    check(toggle.disabled&&denied.update()===null&&status.textContent==='limit'&&tbody.rows.length===0,'budget');other.abort();
    return {...counts,locale,benchmark_ms:times.length?times[3]:null,benchmark_updates:times.length?240:0};
}'''


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--benchmark', action='store_true')
    parser.add_argument('--reference', type=Path)
    args = parser.parse_args()
    def module_url(source):
        return 'data:text/javascript;base64,' + base64.b64encode(source.encode('utf-8')).decode('ascii')
    dependency = module_url((MODULES / 'terrain-solar-windows.js').read_text(encoding='utf-8'))
    source = (args.reference or MODULES / 'section-solar-timeline.js').read_text(encoding='utf-8')
    url = module_url(source.replace('./terrain-solar-windows.js', dependency))
    with sync_playwright() as pw:
        browser = launch_chromium(pw)
        try:
            page = browser.new_page()
            page.route('**/*', lambda route: route.abort())
            for locale in ['ru', 'en-GB', 'de']:
                page.set_content('<!doctype html><meta charset="utf-8"><body></body>')
                result = page.evaluate(CHECK, {'reference': bool(args.reference), 'benchmark': args.benchmark and locale=='ru', 'locale': locale, 'moduleURL': url})
                print('VEDA_SECTION_SOLAR_DOM=' + json.dumps(result))
            print('VEDA_SECTION_SOLAR_DOM=PASS Chromium ' + browser.version)
        finally:
            browser.close()


if __name__ == '__main__':
    main()
