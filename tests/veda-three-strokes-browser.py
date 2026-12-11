#!/usr/bin/env python3
"""Real WebGL strokes and local adapter, using only the pinned local Three bundle."""
from pathlib import Path
from playwright.sync_api import sync_playwright
from browser_runtime import executable

ROOT=Path(__file__).resolve().parents[1]
UI='/templates/admin/modules/veda/'
VENDOR='/vendor/threejs/library/'
HTML='<!doctype html><meta charset="utf-8"><div id="host" style="width:400px;height:300px"></div>'
JS=r'''
import * as T from '/vendor/threejs/library/build/three.module.js';
import {createThreeStrokes,polylineSegments,spatialStrokeWidth} from '/templates/admin/modules/veda/renderer-strokes.js';
import {visualizerThree} from '/templates/admin/modules/veda/renderer-three.js';
import {OrbitControls} from '/controls.js';
const host=document.querySelector('#host');
const check=(condition,msg)=>{if(!condition)throw Error(msg);};
function pixels(renderer,x){
    const gl=renderer.getContext(),w=gl.drawingBufferWidth,h=gl.drawingBufferHeight;
    const rgba=new Uint8Array(h*4);gl.readPixels(Math.round(x*w),0,1,h,gl.RGBA,gl.UNSIGNED_BYTE,rgba);
    let solid=0,edge=0;for(let i=3;i<rgba.length;i+=4){if(rgba[i]>=180)solid++;if(rgba[i]>8)edge++;}
    return [solid/renderer.getPixelRatio(),edge/renderer.getPixelRatio()];
}
const vector=(x,y,z)=>new T.Vector3(x,y,z),ray=new T.Raycaster();
const renderer=new T.WebGLRenderer({alpha:true,antialias:true,preserveDrawingBuffer:true});host.append(renderer.domElement);
renderer.setClearColor(0,0);renderer.setPixelRatio(devicePixelRatio);renderer.setSize(400,300);
const camera=new T.PerspectiveCamera(45,4/3,.1,100),scene=new T.Scene();
camera.position.set(0,0,10);camera.lookAt(0,0,0);camera.updateMatrixWorld();
const strokes=createThreeStrokes(T,camera);strokes.resize(400,300);
const points=[vector(-2,0,0),vector(2,0,0)],saved=points.map(p=>p.toArray());
const line=strokes.create(polylineSegments(points),'#ff0000',4);scene.add(line.mesh);
function render(){camera.updateMatrixWorld();renderer.render(scene,camera);return pixels(renderer,.5);}
const first=render();check(first[0]>=3&&first[0]<=5&&first[1]<=6,'4px width '+first);
camera.position.z=20;const distant=render();check(Math.abs(distant[0]-first[0])<=1,'camera distance '+distant);
line.style('#ff0000',7);const thick=render();check(thick[0]>=6&&thick[0]<=8&&thick[0]>distant[0],'selected width '+thick);
renderer.setSize(250,220);strokes.resize(250,220);camera.aspect=250/220;camera.updateProjectionMatrix();
const resized=render();check(Math.abs(resized[0]-thick[0])<=1,'resize width '+resized);
ray.setFromCamera(new T.Vector2(0,0),camera);
check(Number.isFinite(line.hit(125,110,ray.ray)),'centre hit');
ray.setFromCamera(new T.Vector2(0,-2*4/220),camera);check(Number.isFinite(line.hit(125,114,ray.ray)),'wide hit');
ray.setFromCamera(new T.Vector2(0,-2*15/220),camera);check(line.hit(125,125,ray.ray)===Infinity,'outside hit');
line.mesh.visible=false;check(line.hit(125,110,ray.ray)===Infinity&&render()[0]===0,'hidden');line.mesh.visible=true;
// One point crosses the near plane: finite clipped visible segment, not a flipped quad.
line.replace([[vector(-1,0,21),vector(1,0,0)]]);const crossing=render();check(crossing[0]>=6&&crossing[0]<=8,'near crossing '+crossing);
line.replace([[vector(-1,0,21),vector(1,0,22)]]);check(render()[1]===0,'behind camera');
line.replace([[vector(-2,0,-200),vector(2,0,-200)]]);check(render()[1]===0,'beyond far plane');
line.replace([[vector(-1e7,0,0),vector(1e7,0,0)]]);check(render()[0]>=6,'viewport clipping');
line.replace([[vector(-1,0,0),vector(-1,0,0)]]);check(render()[1]===0,'zero length');
check(JSON.stringify(points.map(p=>p.toArray()))===JSON.stringify(saved),'source mutated');
line.dispose();renderer.dispose();renderer.domElement.remove();
// Exercise the real Veda adapter, not just the shader in isolation.
const hash='a'.repeat(64),point=(id,xyz)=>({id,position:xyz.map(String)});
const model={format:1,frame:'local-ENU-m',model_sha256:hash,dataset_sha256:hash,
 camera:{position:['0','-100','0'],target:['0','0','0'],up:['0','0','1']},
 points:[point('observer',[0,0,0]),point('sky-point-0-0',[-20,0,10]),point('sky-point-1-0',[20,0,10]),
 point('grid-horizon-0',[50,0,0])],paths:[{id:'sky-track-0',points:['sky-point-0-0','sky-point-1-0']}],
 appearance:{points:[{id:'grid-horizon-0',marker:false,timed:false,label:'',color:'#ffffff',size:2}],paths:[{id:'sky-track-0',color:'#123456',width:4}]}};
const snapshot=JSON.stringify(model),adapter=visualizerThree(T,host,model,OrbitControls);
const select=id=>adapter.setSelection({scene_sha256:hash,selected:id});
check(adapter.pathStrokeWidth('sky-track-0')===4,'path base width');
check(select('sky-track-0')&&adapter.pathStrokeWidth('sky-track-0')===5.5,'path selected width');
check(select(null)&&adapter.pathStrokeWidth('sky-track-0')===4,'selection reset');
const a=adapter.project('sky-point-0-0'),b=adapter.project('sky-point-1-0'),mid=a.map((v,i)=>(v+b[i])/2);
check(adapter.pick(...mid)?.object_id==='sky-track-0','path centre pick');
// The enlarged observer icon overlaps the original midpoint. Its
// painted silhouette wins, but transparent padding never steals a path.
const observer=adapter.project('observer');
check(adapter.pick(mid[0]+20,mid[1]+2)?.object_id==='sky-track-0','visible edge pick outside observer');
check(adapter.pick(mid[0]+12,mid[1]+2)?.object_id==='sky-track-0','transparent observer padding');
check(adapter.pick(mid[0],mid[1]+2)?.object_id==='observer','painted observer above overlapping path');
check(adapter.pick(observer[0],observer[1]-29.5)?.object_id==='observer','visible observer head');
check(adapter.pick(observer[0],observer[1]-17)?.object_id==='observer','visible observer body');
const mask=adapter.spatialLayers();adapter.setSpatialLayers({...mask,tracks:false});
check(adapter.pick(...mid)?.object_id!=='sky-track-0'&&!adapter.isSpatialObjectVisible('sky-track-0'),'hidden path pick');
adapter.setSpatialLayers(mask);
check(adapter.setTimeObjects({scene_sha256:hash,objects:['sky-point-0-0','sky-point-1-0']}),'time objects');
check(adapter.setAspectLinks([{a:'sky-point-0-0',b:'sky-point-1-0'}])&&adapter.aspectLinkCount()===1,'aspect');
check(adapter.setAspectLinks([])&&adapter.aspectLinkCount()===0,'clear aspects');
const basis=[['1','0','0'],['0','1','0']];check(adapter.setZodiacRing(basis)&&adapter.zodiacSectorCount()===12,'zodiac');
check(adapter.setZodiacRing([['0','1','0'],['-1','0','0']])&&adapter.zodiacSectorCount()===12,'zodiac update');
check(adapter.setZodiacRing(null)&&adapter.zodiacSectorCount()===0,'zodiac hide');
check(JSON.stringify(model)===snapshot,'model mutated');adapter.dispose();check(host.querySelectorAll('canvas').length===0,'disposed');
// Native-detail culling against the real Three.js camera and static mesh.
const vertices=[],faces=[];
for(let y=0;y<=25;y++)for(let x=0;x<=20;x++)vertices.push([50*x-500,50*y-625,10+x+y].map(String));
for(let y=0;y<25;y++)for(let x=0;x<20;x++){
    const a=y*21+x,b=a+1,c=a+21,d=c+1;
    for(const [i,j,k] of [[a,b,c],[b,d,c]])faces.push({id:'face-'+faces.length,a:i,b:j,c:k,color:'#668b63'});
}
const ground={...model,camera:{position:['0','-1500','1000'],target:['0','0','0'],up:['0','0','1']},
    surface:{frame:'local-ENU-m',source_sha256:hash,vertices,faces}};
const boxes=faces.map(f=>new T.Box3().setFromPoints([f.a,f.b,f.c].map(i=>{
    const [x,y,z]=vertices[i].map(Number);return new T.Vector3(x,z,-y);
})));
const terrainAdapter=visualizerThree(T,host,ground,OrbitControls);
let tests=0,allocations=0,volume=null;
const intersect=T.Frustum.prototype.intersectsBox,box=T.Box3.prototype.setFromPoints;
T.Frustum.prototype.intersectsBox=function(v){++tests;volume=this;return intersect.call(this,v);};
T.Box3.prototype.setFromPoints=function(v){++allocations;return box.call(this,v);};
const same=(a,b)=>JSON.stringify(a)===JSON.stringify(b);
try{
    const query=()=>terrainAdapter.visibleSurfaceFaces(),expected=()=>faces.filter((_,i)=>intersect.call(volume,boxes[i])).map(f=>f.id);
    const initial=query();check(tests===1000&&allocations===1000&&same(initial,expected()),'initial culling');
    tests=0;allocations=0;
    for(let i=0;i<1000;i++)check(same(query(),initial),'idle culling');
    check(tests===0&&allocations===0,'idle recomputation');query().length=0;check(same(query(),initial),'mutable result');
    check(terrainAdapter.restoreOrbit({position:[0,-600,300],target:[0,0,0]}),'changed orbit');
    tests=0;allocations=0;const moved=query();
    check(tests===1000&&allocations===0&&same(moved,expected())&&!same(moved,initial),'changed camera');
    host.style.width='360px';terrainAdapter.resize();tests=0;
    const narrowed=query();check(tests===1000&&same(narrowed,expected()),'changed projection');
    const m=terrainAdapter.spatialLayers();terrainAdapter.setSpatialLayers({...m,terrain:false});check(query().length===0,'hidden terrain');
    terrainAdapter.setSpatialLayers(m);check(same(query(),narrowed),'restored terrain');
}finally{T.Frustum.prototype.intersectsBox=intersect;T.Box3.prototype.setFromPoints=box;terrainAdapter.dispose();}
check(host.querySelectorAll('canvas').length===0,'terrain disposed');
window.result={first,distant,thick,resized,crossing,terrainFaces:1000,idleQueries:1000,idleCullingTests:0};
'''


def check_three_strokes():
    # Load the exact local module graph via blob URLs. This fixture has no
    # server, network, or vendor modifications. Full CSP/admission remains
    # covered by the staged Veda browser qualification.
    rows=[]
    def add(name,path,imports=None):
        rows.append([name,path.read_text(),imports or {}])
    v=ROOT/VENDOR[1:];ui=ROOT/UI[1:];core=ROOT/'templates/admin/assets/core'
    add('core',v/'build/three.core.js')
    add('three',v/'build/three.module.js',{'./three.core.js':'core'})
    add('controls',v/'examples/jsm/controls/OrbitControls.js',{'three':'three'})
    add('visualizer',core/'visualizer.js');add('terrain',core/'terrain-region-selection.js')
    add('shared',core.parent/'spatial/renderer-shared.js',{'../core/visualizer.js':'visualizer'})
    add('style',core.parent/'astrology/chart-style.json')
    add('zodiac',core.parent/'astrology/zodiac-renderer.js',{'./chart-style.json':'style'});add('houses',core.parent/'astrology/house-renderer.js',{'./zodiac-renderer.js':'zodiac'})
    add('cesium-camera',core/'visualizer-cesium-camera.js')
    add('three-camera',core/'visualizer-three-camera.js',{'./terrain-region-selection.js':'terrain'})
    add('location',core.parent/'spatial/renderer-location.js',{'../core/visualizer-cesium-camera.js':'cesium-camera'});add('strokes',core.parent/'spatial/renderer-strokes.js');add('solar',core.parent/'astronomy/solar-display.js')
    add('adapter',core.parent/'spatial/renderer-three.js',{'./renderer-shared.js':'shared','../core/visualizer-three-camera.js':'three-camera',
        '../astrology/zodiac-renderer.js':'zodiac','../astrology/house-renderer.js':'houses','./renderer-location.js':'location','./renderer-strokes.js':'strokes','../astronomy/solar-display.js':'solar'})
    rows.append(['fixture',JS,{VENDOR+'build/three.module.js':'three',UI+'renderer-strokes.js':'strokes',UI+'renderer-three.js':'adapter','/controls.js':'controls'}])
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage','--use-gl=angle','--use-angle=swiftshader','--enable-unsafe-swiftshader'])
        try:
            for dpr in (1,2):
                page=browser.new_page(viewport={'width':430,'height':650},device_scale_factor=dpr);errors=[]
                page.on('pageerror',lambda e:errors.append(str(e)))
                page.on('console',lambda msg:errors.append(msg.text) if msg.type=='error' else None)
                page.route('**/*',lambda route:route.abort());page.set_content(HTML)
                page.evaluate("""async rows=>{
                    const urls=new Map();
                    for(const [name,raw,imports] of rows){let source=raw;
                        for(const [key,target] of Object.entries(imports))source=source.replaceAll("'"+key+"'","'"+urls.get(target)+"'");
                        urls.set(name,URL.createObjectURL(new Blob([source],{type:name==='style'?'application/json':'text/javascript'})));
                    }
                    try{await import(urls.get('fixture'));}finally{for(const url of urls.values())URL.revokeObjectURL(url);}
                }""",rows)
                assert not errors,errors
                print(f'VEDA_THREE_SCREEN_STROKES=PASS dpr={dpr} {page.evaluate("window.result")}');page.close()
        finally:browser.close()

if __name__=='__main__':check_three_strokes()
