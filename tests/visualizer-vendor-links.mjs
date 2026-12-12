// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
const base=new URL('../templates/admin/assets/spatial/',import.meta.url);
const shared=new URL('renderer-shared.js',base);
const location=new URL('renderer-location.js',base);
const {defaultSpatialLayers,spatialLayerKeys,spatialLayerMask,spatialLayer,spatialObjectVisible,terrainColorMap}=await import(shared);
const palette=new Map([['face-0','#d7b85c'],['face-1','#465c91']]);
const paletteIds=['face-0','face-1'];
assert.deepEqual(terrainColorMap(palette,paletteIds),palette);assert.notEqual(terrainColorMap(palette,paletteIds),palette);
assert.equal(terrainColorMap(null,paletteIds),null);
for(const bad of [{},new Map([['face-0','#d7b85c']]),new Map([['face-0','#d7b85c'],['other','#465c91']]),new Map([['face-0','red'],['face-1','#465c91']])])
    assert.equal(terrainColorMap(bad,paletteIds),false);
console.log('VEDA_TERRAIN_PALETTE=PASS complete, immutable, closed colours');
const fullMask=defaultSpatialLayers(),noHistory={...fullMask,tracks:false},active=new Set(['sky-point-0-1']);
assert.deepEqual(Object.keys(fullMask),spatialLayerKeys);
assert.deepEqual(spatialLayerMask(fullMask),fullMask);
assert.notEqual(spatialLayerMask(fullMask),fullMask);
for(const invalid of [null,[],{...fullMask,extra:true},{...fullMask,bodies:1},{tracks:true}])assert.equal(spatialLayerMask(invalid),null);
for(const [id,layer] of [['sky-point-1-2','bodies'],['sky-track-1','tracks'],['grid-horizon','horizon'],
    ['grid-east-west-10','horizon'],['cardinal-2','horizon'],['reference-equator','equator'],['reference-ecliptic-3','ecliptic'],
    ['terrain-horizon-run-2','terrain'],['terrain-section-1','terrain'],['face-0','terrain'],['observer',null],['unknown',null]])
    assert.equal(spatialLayer(id),layer);
assert.equal(spatialObjectVisible('sky-point-0-0',fullMask,active),true);
assert.equal(spatialObjectVisible('sky-point-0-0',noHistory,active),false);
assert.equal(spatialObjectVisible('sky-point-0-1',noHistory,active),true);
assert.equal(spatialObjectVisible('sky-point-0-1',{...noHistory,bodies:false},active),false);
assert.equal(spatialObjectVisible('face-0',{...fullMask,terrain:false},active),false);
assert.equal(spatialObjectVisible('observer',Object.fromEntries(spatialLayerKeys.map(k=>[k,false])),active),true);
console.log('VEDA_SPATIAL_LAYER_MASK=PASS');
const {visualizerVendorController,visualizerVendorTimeline,visualizerActiveLinks}=await import(new URL('renderer-adapters.js',base));
const linkPoints=new Map([['a',[1,0,0]],['b',[0,1,0]],['old',[0,0,1]]]);
assert.deepEqual(visualizerActiveLinks([{a:'a',b:'b'}],['a','b'],linkPoints),[[[1,0,0],[0,1,0]]]);
assert.equal(visualizerActiveLinks([{a:'a',b:'old'}],['a','b'],linkPoints),null);
assert.equal(visualizerActiveLinks([{a:'a',b:'b'},{a:'b',b:'a'}],['a','b'],linkPoints),null);
assert.equal(visualizerActiveLinks([null],['a','b'],linkPoints),null);
const {createLocationPreview,createEarthNavigation,earthViewHeight,attachEarthControls,earthDisplayShells,earthSkyProjection,earthOverviewOrientation,earthOverviewFitDistance,earthResolutionScale,earthSurfaceVisible,earthLabelLayout,observerIconCanvas,observerIconHit,referenceSphereLines,spatialLabelInk}=await import(location);
const point={show:false,disableDepthTestDistance:Infinity};let camera=null,renders=0,update=null,flights=0,cancels=0;
class Cartesian3 {
    constructor(x=0,y=0,z=0){Object.assign(this,{x,y,z});}
    static fromDegrees(lon,lat,height){return {lon,lat,height,x:6378137+height,y:0,z:0};}
}
const C={Cartesian3,Color:{WHITE:'white',fromCssColorString:s=>s},Matrix4:{IDENTITY:'identity'}};
const widget={scene:{requestRender(){++renders;},preUpdate:{addEventListener(fn){update=fn;}},
    globe:{ellipsoid:{maximumRadius:6378137,geodeticSurfaceNormal(){return {x:1,y:0,z:0};}}}},
    camera:{positionWC:null,frustum:{fovy:.6,aspectRatio:2},setView(v){camera=v;this.positionWC=v.destination;},
        cancelFlight(){++cancels;},flyTo(v){++flights;this.setView(v);}}};
const nav=createEarthNavigation(C,widget);
const preview=createLocationPreview(C,widget,point,nav);
assert.equal(point.show,false,'No fabricated observer position');
assert.equal(point.disableDepthTestDistance,Infinity);
assert.equal(nav.hasObserver(),false);assert.equal(nav.navigate('region'),false);
assert.equal(nav.navigate('local'),false);assert.equal(nav.navigate('overview',false),true);
assert.equal(point.show,false);assert.equal(nav.hasObserver(),false);
assert.equal(earthViewHeight(widget.camera.frustum,6378137,'other'),null);
assert.equal(earthViewHeight(widget.camera.frustum,6378137,'region'),500000);
assert.equal(earthViewHeight(widget.camera.frustum,6378137,'local'),20000);
assert.ok(earthViewHeight({fovy:.6,aspectRatio:.5},6378137,'overview')>earthViewHeight(widget.camera.frustum,6378137,'overview'));
assert.equal(preview({latitude:52,longitude:6}),true);
assert.equal(nav.hasObserver(),true);
assert.equal(point.position.height,0);assert.equal(point.position.lon,6);assert.equal(point.position.lat,52);
assert.equal(camera.destination.height,earthViewHeight(widget.camera.frustum,6378137,'overview'));
assert.equal(point.show,true);
const originalPoint=point.position;
assert.equal(nav.navigate('region',false),true);assert.equal(camera.destination.height,500000);
assert.equal(nav.navigate('local'),true);assert.equal(flights,1);assert.equal(camera.destination.height,20000);
assert.equal(point.position,originalPoint,'Camera navigation cannot mutate the observer marker');
assert.equal(nav.navigate('unknown'),false);assert.equal(preview({latitude:91,longitude:0}),false);
assert.equal(nav.hasObserver(),true);
widget.camera.positionWC={x:-20000000,y:0,z:0};update();
assert.equal(point.show,false,'Far-side marker is occluded even with depth-free drawing');
widget.camera.positionWC={x:20000000,y:0,z:0};update();assert.equal(point.show,true);
const abort=new AbortController();
const buttons=['overview','region','local'].map(earthView=>({dataset:{earthView},disabled:true,addEventListener(_,fn){this.click=fn;}}));
const missing={hidden:true},tools={hidden:true,querySelectorAll:key=>key==='button[data-earth-view]'?buttons:[],
    querySelector:key=>key==='[data-earth-basemap-missing]'?missing:null};
const diagnostic={hidden:true,textContent:''};
const sync=attachEarthControls({querySelector:s=>s==='[data-earth-controls]'?tools:s==='[data-earth-basemap-diagnostic]'?diagnostic:null},
    {earthView:nav.navigate,hasEarthObserver:nav.hasObserver,basemapReady:false,basemapStatus:'map-texture'},abort.signal);
assert.equal(diagnostic.hidden,false);assert.equal(diagnostic.textContent,'map-texture');
assert.equal(tools.hidden,false);assert.equal(missing.hidden,false);assert.ok(buttons.every(x=>!x.disabled));
buttons[1].click();assert.equal(camera.destination.height,500000);
assert.equal(preview(null),true);assert.equal(point.show,false);assert.equal(nav.hasObserver(),false);sync();
assert.deepEqual(buttons.map(b=>b.disabled),[false,true,true]);
const oldCamera=camera;buttons[2].click();assert.equal(camera,oldCamera);
abort.abort();assert.equal(tools.hidden,true);
assert.ok(renders>=5&&cancels>=5);
console.log('VISUALIZER_LOCATION_PREVIEW=PASS');

// Independent, selector-accurate unified camera controls fixture.
{
    const abort=new AbortController();let value=370,mode='overview',changed=null,released=0;
    const element=()=>({dataset:{},disabled:false,attrs:{},events:{},value:'',
        setAttribute(k,v){this.attrs[k]=v;},addEventListener(k,f){this.events[k]=f;}});
    const buttons=['overview','local'].map(earthView=>{const b=element();b.dataset.earthView=earthView;return b;});
    const zoom=element(),steps=['-1','1'].map(earthZoomStep=>{const b=element();b.dataset.earthZoomStep=earthZoomStep;return b;});
    const tools={hidden:true,querySelectorAll:key=>key==='button[data-earth-view]'?buttons:
        key==='button[data-earth-zoom-step]'?steps:[],
        querySelector:key=>key==='input[data-earth-zoom]'?zoom:null};
    const adapter={hasEarthObserver:()=>true,basemapReady:true,overviewFit:()=>mode==='overview',
        zoomValue:()=>value,setZoom:v=>{value=v;return true;},earthView:m=>{mode=m;value=m==='overview'?370:820;return true;},
        onCameraChange:callback=>{changed=callback;return ()=>released++;}};
    attachEarthControls({querySelector:key=>key==='[data-earth-controls]'?tools:null},adapter,abort.signal);
    assert.equal(zoom.value,'370');assert.ok(buttons.every(b=>!b.disabled&&!('aria-pressed' in b.attrs)));
    assert.ok(steps.every(b=>!b.disabled));
    zoom.value='500';zoom.events.input();assert.equal(value,500);
    buttons[1].events.click();assert.equal(zoom.value,'820');assert.equal(mode,'local');
    steps[1].events.click();assert.equal(value,920);assert.equal(zoom.value,'920');
    steps[1].events.click();assert.equal(value,1000);assert.equal(steps[1].disabled,true);
    steps[1].events.click();assert.equal(value,1000);
    steps[0].events.click();assert.equal(value,900);assert.equal(steps[1].disabled,false);
    value=0;changed();assert.equal(steps[0].disabled,true);
    steps[0].events.click();assert.equal(value,0);
    value=650;changed();assert.equal(zoom.value,'650');assert.ok(steps.every(b=>!b.disabled));
    buttons[0].events.click();assert.equal(zoom.value,'370');
    abort.abort();assert.equal(released,1);assert.equal(tools.hidden,true);
    console.log('VEDA_CAMERA_CONTROL_BINDING=PASS');
}
const radius=6378137,shells=earthDisplayShells(radius);
const o=[radius,0,0],raw=new Map([['observer',o],['sky-point-0-0',[radius,100,0]],
    ['reference-equator-0',[radius,100,0]],['grid-horizon-0',[radius,0,100]],['section-point-0',[radius,2,3]]]);
for(const mode of ['topocentric-geometric','geocentric']){
    const mapped=earthSkyProjection(raw,radius,mode),p=mapped.get('sky-point-0-0');
    for(const id of ['sky-point-0-0','reference-equator-0','grid-horizon-0'])
        assert.ok(Math.abs(Math.hypot(...mapped.get(id))-shells.body)<1e-6);
    assert.deepEqual(mapped.get('reference-equator-0'),[0,shells.body,0]);
    assert.deepEqual(mapped.get('observer'),o);
    assert.equal(mapped.get('section-point-0'),raw.get('section-point-0'));
    assert.equal(p[0],mode==='geocentric'?0:radius);
    assert.deepEqual(raw.get('sky-point-0-0'),[radius,100,0]);
}
assert.ok(shells.zodiac>shells.body&&shells.body>radius);
assert.throws(()=>earthSkyProjection(raw,radius,'invalid'));
for(const [v,lon] of [[{x:1,y:0,z:0},0],[{x:0,y:0,z:1},0],[{x:0,y:0,z:-1},90],[{x:2,y:3,z:4},56.31]]){
    const {direction,up}=earthOverviewOrientation(v,lon);
    assert.ok(Math.abs(Math.hypot(...direction)-1)<1e-12&&Math.abs(Math.hypot(...up)-1)<1e-12);
    assert.ok(Math.abs(direction.reduce((s,x,i)=>s+x*up[i],0))<1e-12);
    assert.ok(Math.abs(direction.reduce((s,x,i)=>s-x*[v.x,v.y,v.z][i],0)-Math.hypot(v.x,v.y,v.z))<1e-12);
}
assert.ok(earthViewHeight({fovy:.6,aspectRatio:1},radius,'overview',shells.zodiac)>
    earthViewHeight({fovy:.6,aspectRatio:1},radius,'overview'));
assert.equal(earthViewHeight({fovy:.6,aspectRatio:1},radius,'region',shells.zodiac),500000);
console.log('VEDA_EARTH_SHELL_PROJECTION=PASS');
const digests=['a','b','c'].map(x=>x.repeat(64)),observation='d'.repeat(64);
const binding={format:1,scene_sha256:digests,observation_sha256:observation,groups:[
    {key:'sample',members:[{panel:0,object_id:'a'},{panel:1,object_id:'b'},{panel:2,object_id:'c'}]},
    {key:'face',members:[{panel:0,object_id:'face-0'},{panel:1,object_id:'face-1'}]}
]};
let calls=0,changes=[],controller;
const panel=(i,objects)=>{
    let selected=null;
    return {scene_sha256:digests[i],objectIds:()=>new Set(objects),selected:()=>selected,
        setSelection(e){
            assert.equal(e.scene_sha256,digests[i]);assert.ok(e.selected===null||objects.includes(e.selected));
            selected=e.selected;++calls;
            // An adapter that attempts to echo its selection cannot recurse.
            assert.equal(controller.select(i,{observation_sha256:observation,scene_sha256:digests[i],selected}),false);
            return true;
        }};
};
const panels=[panel(0,['a','face-0','unlinked']),panel(1,['b','face-1']),panel(2,['c'])];
const select=(i,id,obs=observation,digest=digests[i])=>controller.select(i,{observation_sha256:obs,scene_sha256:digest,selected:id});
controller=visualizerVendorController(binding,panels,event=>changes.push(event));
const selected=()=>panels.map(p=>p.selected());
assert.equal(select(2,'c'),true);assert.deepEqual(selected(),['a','b','c']);
assert.equal(calls,3);assert.equal(changes.length,1);assert.deepEqual(changes[0],{observation_sha256:observation,key:'sample'});
assert.equal(select(0,'face-0'),true);assert.deepEqual(selected(),['face-0','face-1',null]);assert.equal(changes[1].key,'face');
assert.equal(select(1,'face-1','0'.repeat(64)),false);
assert.equal(select(1,'face-1',observation,'0'.repeat(64)),false);
assert.equal(select(2,'unknown'),false);
assert.equal(select(4,'a'),false);
assert.deepEqual(selected(),['face-0','face-1',null]);assert.equal(calls,6);
assert.equal(select(0,'unlinked'),true);assert.deepEqual(selected(),['unlinked',null,null]);assert.equal(changes[2].key,null);
assert.equal(select(0,null),true);assert.deepEqual(selected(),[null,null,null]);assert.equal(changes.length,4);
controller.dispose();assert.equal(select(2,'c'),false);assert.equal(calls,12);
assert.throws(()=>visualizerVendorController({...binding,scene_sha256:[digests[1],digests[0],digests[2]]},panels));
assert.throws(()=>visualizerVendorController({...binding,groups:[...binding.groups,binding.groups[0]]},panels));
assert.throws(()=>visualizerVendorController({...binding,observation_sha256:'bad'},panels));
console.log('VISUALIZER_VENDOR_LINKS=PASS');

const times=[[],[],[]];
for(let i=0;i<3;i++)panels[i].setTimeObjects=e=>{
    assert.equal(e.scene_sha256,digests[i]);assert.ok(e.objects.every(id=>panels[i].objectIds().has(id)));
    times[i]=e.objects;return true;
};
const timeline={format:1,scene_sha256:digests,frames:[
    {epoch:100,objects:[{panel:0,object_id:'a'},{panel:1,object_id:'b'},{panel:2,object_id:'c'}]},
    {epoch:200,objects:[{panel:0,object_id:'face-0'},{panel:1,object_id:'face-1'}]},
    {epoch:300,objects:[]}
]};
let ticks=[];const tc=visualizerVendorTimeline(timeline,panels,e=>ticks.push(e));
assert.equal(tc.setFrame(0),true);assert.deepEqual(times,[['a'],['b'],['c']]);
assert.equal(tc.selectObject(1,{scene_sha256:digests[1],selected:'face-1'}),true);
assert.equal(tc.index(),1);assert.deepEqual(times,[['face-0'],['face-1'],[]]);
assert.equal(tc.selectObject(1,{scene_sha256:digests[0],selected:'b'}),false);
assert.equal(tc.setFrame(3),false);assert.equal(tc.setFrame(2),true);assert.deepEqual(times,[[],[],[]]);
assert.deepEqual(ticks.map(t=>t.epoch),[100,200,300]);tc.dispose();assert.equal(tc.setFrame(0),false);
assert.throws(()=>visualizerVendorTimeline({...timeline,frames:[...timeline.frames,{epoch:400,objects:[{panel:0,object_id:'a'}]}]},panels));
console.log('VISUALIZER_VENDOR_TIMELINE=PASS');

// Chart cursor updates are independent from point selection and series
// order; equal x marks require no ECharts setOption call.
{
    const {visualizerECharts}=await import(new URL('renderer-echarts.js',base));
    const options=[],actions=[];let disposed=false;
    const engine={version:'6.1.0',init:()=>({setOption:v=>options.push(v),on(){},
        dispatchAction:v=>actions.push(v),dispose(){disposed=true;}})};
    const digest='a'.repeat(64),model={format:1,kind:'line',scene_sha256:digest,dataset_sha256:'b'.repeat(64),
        title:'Fixture',x_label:'UTC',x_bounds:{min:'0',max:'20'},y_bounds:{min:'0',max:'20'},
        series:[{label:'Sun',color:'#abcdef',points:[{object_id:'a',x:'10',y:'1'},{object_id:'b',x:'20',y:'2'}]},
            {label:'Moon',color:'#123456',points:[{object_id:'c',x:'10',y:'3'}]}]};
    const chart=visualizerECharts(engine,{},model),set=objects=>chart.setTimeObjects({scene_sha256:digest,objects});
    assert(set(['a','c']));assert.equal(options.length,2);
    for(let i=0;i<200;i++)assert(set(i%2?['a']:['c']));
    assert.equal(options.length,2);
    assert.deepEqual(options.at(-1).series[0].markLine.data,[{xAxis:10}]);
    assert(chart.setSelection({scene_sha256:digest,selected:'a'}));
    assert(chart.setSelection({scene_sha256:digest,selected:'c'}));
    assert.equal(actions.length,3);assert.equal(options.length,2);
    assert(set(['b','a']));assert.deepEqual(options.at(-1).series[0].markLine.data,[{xAxis:20},{xAxis:10}]);
    assert(set(['a','b']));assert.equal(options.length,4);
    assert(!set(['foreign']));assert.equal(options.length,4);
    assert(set([]));assert.deepEqual(options.at(-1).series[0].markLine.data,[]);
    assert(set([]));assert.equal(options.length,5);
    chart.dispose();assert(disposed);assert(!set(['a']));
}
console.log('CORE_CHART_TIME_MARK_REUSE=PASS idle_updates=200 idle_setOption=0');

// Fit the whole sphere only for the explicit overview/reset and keep
// native pixel resolution within the shared GPU drawing-buffer budget.
const fit=earthOverviewFitDistance({fovy:.6,aspectRatio:1},shells.zodiac);
assert.ok(fit>shells.zodiac);
assert.ok(earthOverviewFitDistance({fovy:.6,aspectRatio:.5},shells.zodiac)>fit);
assert.equal(earthViewHeight({fovy:.6,aspectRatio:1},radius,'overview',shells.zodiac),fit-radius);
assert.equal(earthResolutionScale(700,700,2),1);
assert.ok(Math.abs(earthResolutionScale(1500,1500,3)-Math.sqrt(8*1024*1024/(1500*1500))/3)<1e-12);
assert.equal(earthSurfaceVisible({x:2,y:0,z:0},{x:1,y:0,z:0},{x:1,y:0,z:0}),true);
assert.equal(earthSurfaceVisible({x:-2,y:0,z:0},{x:1,y:0,z:0},{x:1,y:0,z:0}),false);
console.log('VEDA_OVERVIEW_FIT_OBSERVER=PASS');

const laid=earthLabelLayout([{id:'observer',x:100,y:100,width:80,height:25},{id:'sun',x:100,y:100,width:60,height:25},{id:'moon',x:100,y:100,width:65,height:25}],240,240);
assert.equal(laid.size,3);assert.equal(new Set([...laid.values()].map(v=>v.join(','))).size,3);
for(const [id,[x,y]] of laid){assert.ok(100+x>0&&100+x<240&&100+y>0&&100+y<240,id);}
assert.equal(earthLabelLayout([{id:'off',x:-1,y:20,width:50,height:25}],240,240).size,0);
console.log('VEDA_SKY_LABEL_LAYOUT=PASS');

// Canvas drawing does not depend on glyphs, fonts, URLs or browser locale.
const strokes=[],ctx={beginPath(){},moveTo(){},lineTo(){},arc(){},fill(){strokes.push('fill');},stroke(){strokes.push('stroke');}};
const icon=observerIconCanvas(()=>({getContext:()=>ctx}));
assert.equal(icon.width,56);assert.equal(icon.height,72);assert.deepEqual(strokes,['stroke','stroke','fill','stroke']);
console.log('VEDA_OBSERVER_PERSON_ICON=PASS');

const sphereOrigin=[3,4,5],sphereLines=referenceSphereLines(sphereOrigin,10);
assert.equal(sphereLines.length,11);
for(const line of sphereLines){
    assert.equal(line.length,73);
    assert.ok(line.every(p=>Math.abs(Math.hypot(...p.map((v,i)=>v-sphereOrigin[i]))-10)<1e-10));
    assert.ok(Math.hypot(...line[0].map((v,i)=>v-line.at(-1)[i]))<1e-10);
}
assert.deepEqual(referenceSphereLines(null,10),[]);
assert.equal(spatialLabelInk('#ffffff'),'#9c9c9c');
assert.equal(spatialLabelInk('#ff0000'),'#9c0000');
assert.equal(spatialLabelInk('not a colour'),'#243746');
console.log('VEDA_COMMON_GRID_AND_LABEL_INK=PASS');

const alpha=new Uint8ClampedArray(16);alpha[3]=255;alpha[15]=31;
const alphaIcon={width:2,height:2,data:alpha};
assert(observerIconHit(alphaIcon,{x:.25,y:.75}));
assert(!observerIconHit(alphaIcon,{x:.75,y:.75}));
assert(!observerIconHit(alphaIcon,{x:.75,y:.25}));
alpha[15]=32;assert(observerIconHit(alphaIcon,{x:1,y:0}));
for(const uv of [null,{x:NaN,y:.5},{x:-.1,y:.5},{x:.5,y:1.1}])assert(!observerIconHit(alphaIcon,uv));
console.log('VEDA_OBSERVER_ALPHA_PICK=PASS');

// A scene remains operable while geographic layers settle independently.
// A saved/user choice is accepted during pending, and failures are local.
{
    const abort=new AbortController(),choices=[];
    const toggle={dataset:{placeVisible:'off'},addEventListener(_,fn){this.change=fn;}};
    const missingPlaces={hidden:true},missing={hidden:true},diagnostic={hidden:true};
    const tools={hidden:true,querySelectorAll:()=>[],querySelector:s=>s==='[data-earth-basemap-missing]'?missing:null};
    const nodes={'[data-earth-controls]':tools,'input[data-earth-places]':toggle,
        '[data-earth-places-missing]':missingPlaces,'[data-earth-basemap-diagnostic]':diagnostic};
    let mapDone,placesDone,mapStatus='pending',placeStatus='pending';
    const adapter={get basemapStatus(){return mapStatus;},get basemapReady(){return mapStatus==='ready';},
        get earthPlacesPending(){return placeStatus==='pending';},get earthPlacesReady(){return placeStatus==='ready';},
        basemapSettled:new Promise(r=>mapDone=r),earthPlacesSettled:new Promise(r=>placesDone=r),
        setEarthPlacesVisible:v=>choices.push(v)};
    attachEarthControls({querySelector:s=>nodes[s]??null},adapter,abort.signal);
    assert.equal(tools.hidden,false);assert.equal(toggle.disabled,false);assert.equal(toggle.checked,false);
    assert.equal(choices.at(-1),false);assert.equal(missing.hidden,true);assert.equal(missingPlaces.hidden,true);
    toggle.checked=true;toggle.change();assert.equal(choices.at(-1),true);
    mapStatus='map-fetch';mapDone(false);placeStatus='ready';placesDone(true);await Promise.resolve();
    assert.equal(missing.hidden,false);assert.equal(diagnostic.textContent,'map-fetch');assert.equal(diagnostic.hidden,false);
    assert.equal(toggle.checked,true);assert.equal(choices.at(-1),true);assert.equal(missingPlaces.hidden,true);
    abort.abort();assert.equal(tools.hidden,true);
    const stopped=new AbortController();let finish;
    const late={...adapter,basemapStatus:'pending',basemapReady:false,basemapSettled:new Promise(r=>finish=r)};
    attachEarthControls({querySelector:s=>nodes[s]??null},late,stopped.signal);stopped.abort();
    late.basemapStatus='map-integrity';finish(false);await Promise.resolve();
    assert.equal(missing.hidden,true,'Disposed controls must ignore a late map result');
}
console.log('CORE_PROGRESSIVE_GEOGRAPHIC_CONTROLS=PASS pending choices, independent failures and disposal');

// Exact keys may be reused by native matrices and planes. No stale result
// survives an invalid key, a failed computation or explicit invalidation.
{
    const {spatialViewMemo,createEarthLabelUpdater}=await import(location);
    const memo=spatialViewMemo(),key=[1,2,3];let work=0;
    const compute=()=>++work;
    assert.equal(memo.get(key,compute),1);
    for(let i=0;i<1000;i++)assert.equal(memo.get(key,compute),1);
    key[2]=4;assert.equal(memo.get(key,compute),2);
    assert.equal(memo.get([1,2,3],compute),3);
    assert.equal(memo.get([NaN],compute),4);assert.equal(memo.get([NaN],compute),5);
    assert.equal(memo.get([1,2,3],compute),6);
    assert.throws(()=>memo.get([9],()=>{throw Error('fixture');}));
    assert.equal(memo.get([1,2,3],compute),7);
    memo.invalidate();assert.equal(memo.get([1,2,3],compute),8);
    let projections=0,active=[];
    class Offset{constructor(x,y){this.x=x;this.y=y;}}
    const canvas={clientWidth:400,clientHeight:300},host={...canvas};
    const scene={canvas,frameState:{mode:3},camera:{viewMatrix:Array(16).fill(0),frustum:{projectionMatrix:Array(16).fill(0)}}};
    const runtime={SceneMode:{SCENE3D:3},Cartesian2:Offset,SceneTransforms:{worldToWindowCoordinates(_,p){++projections;return p;}}};
    const labels=new Map([['sun',{position:{x:120,y:120},show:true,pixelOffset:new Offset(0,0)}],
        ['moon',{position:{x:220,y:120},show:true,pixelOffset:new Offset(0,0)}]]);
    const markers=new Map([...labels.keys()].map(id=>[id,{show:true}])),appearance={point:id=>({timed:id==='moon'})};
    const updater=createEarthLabelUpdater(runtime,scene,host,labels,markers,appearance,new Map([['sun',60],['moon',60]]),()=>active,true);
    updater.update();assert.equal(projections,1);assert.equal(labels.get('moon').show,false);
    for(let i=0;i<1000;i++)updater.update();assert.equal(projections,1);
    active=['moon'];updater.invalidate();updater.update();assert.equal(projections,3);assert.equal(labels.get('moon').show,true);
    scene.camera.viewMatrix[7]=1;updater.update();assert.equal(projections,5);
    scene.camera.frustum.projectionMatrix[0]=1;updater.update();assert.equal(projections,7);
    canvas.clientWidth=420;updater.update();assert.equal(projections,9);
    host.clientHeight=320;updater.update();assert.equal(projections,11);
    markers.get('sun').show=false;updater.invalidate();updater.update();assert.equal(projections,12);assert.equal(labels.get('sun').show,false);
    scene.frameState.mode=2;updater.update();updater.update();assert.equal(projections,14);
    scene.frameState.mode=3;updater.update();assert.equal(projections,15);updater.update();assert.equal(projections,15);
    host.clientHeight=0;updater.update();updater.update();assert.equal(projections,17);
    host.clientHeight=320;updater.update();assert.equal(projections,18);
}
console.log('CORE_SPATIAL_VIEW_REUSE=PASS exact mutable keys, camera, projection, resize, timeline, visibility and non-3D fallback');

// Native visibility keeps exact plane coefficients, including planes that
// the vendor mutates in place. The caller cannot mutate the cached IDs.
{
    const {createCesiumFaceVisibility}=await import(location);
    let work=0;
    const plane={x:1,y:0,z:0,w:0},volume={planes:[plane],computeVisibility:bounds=>{++work;return bounds+plane.w<0?-1:1;}};
    const camera={frustum:{computeCullingVolume:()=>volume}};
    const bounds=new Map(Array.from({length:1000},(_,i)=>['face-'+i,i-500]));
    const query=createCesiumFaceVisibility({Intersect:{OUTSIDE:-1}},bounds);
    const expected=Array.from({length:500},(_,i)=>'face-'+(i+500));
    assert.deepEqual(query(camera),expected);assert.equal(work,1000);
    for(let i=0;i<1000;i++)assert.deepEqual(query(camera),expected);
    assert.equal(work,1000);query(camera).length=0;assert.deepEqual(query(camera),expected);
    plane.w=500;assert.deepEqual(query(camera),[...bounds.keys()]);assert.equal(work,2000);
    plane.w=0;assert.deepEqual(query(camera),expected);assert.equal(work,3000);
}
console.log('CORE_CESIUM_FACE_VIEW=PASS 1000 faces, zero repeated tests, exact plane changes and defensive results');


// Delta painting is exact for every layer mask, including empty frames,
// overlapping memberships, reordered IDs, and initialization after failure.
{
    const {createSpatialTimePainter,createActiveLinkUpdater}=await import(shared);
    const ids=Array.from({length:512},(_,i)=>'sky-point-'+i+'-0');
    const all=[...ids,'observer','grid-horizon','sky-track-0','face-0'];
    let old=new Set(),mask={...fullMask,tracks:false},painted=new Map(),calls=0,visits=0,fail=false;
    const paint=createSpatialTimePainter((next,changed,full)=>{
        calls++;
        if(fail){fail=false;throw Error('fixture paint');}
        for(const id of full?all:changed){
            visits++;
            painted.set(id,spatialObjectVisible(id,mask,next));
        }
    });
    const check=values=>{
        const next=new Set(values);paint(old,next);old=next;
        assert.deepEqual([...all].map(id=>painted.get(id)),all.map(id=>spatialObjectVisible(id,mask,next)));
    };
    check([]);assert.equal(calls,1);assert.equal(visits,all.length);
    check(ids.slice(0,10));
    let before=visits,draws=calls;
    for(let i=0;i<200;i++)check(i%2?ids.slice(0,10).reverse():ids.slice(0,10));
    assert.equal(calls,draws);assert.equal(visits,before);
    check(ids.slice(5,15));assert.equal(visits-before,10);
    check([]);assert.equal(visits-before,20);
    for(const tracks of [false,true])for(const bodies of [false,true]){
        mask={...fullMask,tracks,bodies};
        // Explicit layer changes still perform the full native visibility pass.
        for(const id of all)painted.set(id,spatialObjectVisible(id,mask,old));
        for(let i=0;i<512;i+=7)check(ids.slice(i,i+10));
    }
    fail=true;assert.throws(()=>paint(old,new Set(ids.slice(3,8))),/fixture paint/);
    before=visits;check(ids.slice(0,2));assert.equal(visits-before,all.length);
    let writes=0,applied=null,failLink=false;
    const updater=createActiveLinkUpdater(linkPoints,segments=>{
        writes++;
        if(failLink){failLink=false;throw Error('fixture link');}
        applied=segments;
    });
    const pair=[{a:'a',b:'b'}];
    assert(updater.set(pair,['a','b']));
    for(let i=0;i<200;i++)assert(updater.set([{a:'a',b:'b'}],['b','a']));
    assert.equal(writes,1);
    assert.deepEqual(applied,visualizerActiveLinks(pair,['a','b'],linkPoints));
    assert(!updater.set(pair,['a','old']));
    assert(!updater.set([...pair,{a:'b',b:'a'}],['a','b']));
    assert.equal(writes,1);
    pair[0].b='old';assert.deepEqual(updater.links(),[{a:'a',b:'b'}]);
    const snapshot=updater.links();snapshot[0].b='old';
    assert.deepEqual(updater.links(),[{a:'a',b:'b'}]);
    failLink=true;assert.throws(()=>updater.set(pair,['a','old']),/fixture link/);
    assert.deepEqual(updater.links(),[]);
    assert(updater.set(pair,['a','old']));assert.equal(writes,3);
    assert(updater.set([],[]));assert(updater.set([],[]));assert.equal(writes,4);
}
console.log('CORE_SPATIAL_DELTA_PAINT=PASS membership parity, full repair, exact links, 200 idle updates');
