// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const raw=readFileSync(new URL('../templates/admin/modules/veda/observer-location.js',import.meta.url),'utf8');
const {observerDeviceLocation,attachObserverLocation,observerLocationPoint,setObserverGlobeReady,attachObserverHeightMode}=await import('data:text/javascript;base64,'+Buffer.from(raw).toString('base64'));
assert.deepEqual(observerDeviceLocation({latitude:52.123456789,longitude:-5.2,altitude:null,accuracy:4.7}),
    {latitude:'52.12345679',longitude:'-5.20000000',height:null,accuracy:5});
assert.equal(observerDeviceLocation({latitude:91,longitude:0}),null);
assert.equal(observerDeviceLocation({latitude:0,longitude:Infinity}),null);
assert.equal(observerDeviceLocation({latitude:0,longitude:0,altitude:0}).height,'0.00');
assert.equal(observerDeviceLocation({latitude:0,longitude:0,altitude:Infinity}).height,null);
assert.equal(observerLocationPoint('',''),null);
assert.equal(observerLocationPoint('0',''),null);
assert.equal(observerLocationPoint('91','0'),null);
assert.equal(observerLocationPoint('0','180.00000001'),null);
assert.equal(observerLocationPoint('1e1','0'),null);
assert.deepEqual(observerLocationPoint('0','0'),{latitude:0,longitude:0,x:360,y:180});
assert.deepEqual(observerLocationPoint('90','-180'),{latitude:90,longitude:-180,x:24,y:24});
assert.deepEqual(observerLocationPoint('-90','180'),{latitude:-90,longitude:180,x:696,y:336});
const node=(value='')=>({value,events:{},disabled:false,textContent:'',addEventListener(k,fn){this.events[k]=fn;}});
const lat=node(),lon=node(),height=node('300'),button=node(),status=node(),pending=[];
height.required=true;
const form={elements:{namedItem(k){return {sky_latitude:lat,sky_longitude:lon,sky_height_m:height}[k];}},
    querySelector:k=>k.includes('request')?button:status,dataset:{autoLocation:'1',locationReady:'ok',locationPending:'pending',
        locationDenied:'denied',locationUnavailable:'unavailable',locationNoHeight:'no height'}};
const geo={getCurrentPosition(ok,fail,options){assert.deepEqual(options,{enableHighAccuracy:true,maximumAge:0,timeout:15000});pending.push({ok,fail});}};
let changes=0;
attachObserverLocation(form,geo,true,()=>++changes);
assert.equal(pending.length,1);assert.equal(button.disabled,true);
pending[0].ok({coords:{latitude:0,longitude:0,altitude:null}});
assert.equal(changes,1,'Location receipt refreshes the view without submitting');
assert.equal(lat.value,'0.00000000');assert.equal(lon.value,'0.00000000');assert.equal(height.value,'');assert.equal(status.textContent,'no height');
button.events.click();pending[1].fail({code:1});assert.equal(status.textContent,'denied');
button.events.click();lat.value='7';lat.events.input();pending[2].ok({coords:{latitude:5,longitude:5,altitude:1}});
assert.equal(lat.value,'7');assert.equal(button.disabled,false);assert.equal(changes,2,'Only the current manual edit refreshes the view');
attachObserverLocation(form,geo,true);assert.equal(pending.length,3,'No repeated automatic location on a filled form');
attachObserverLocation(form,geo,false);button.events.click();assert.equal(status.textContent,'unavailable');
height.required=false;attachObserverLocation(form,geo,true);button.events.click();pending[3].ok({coords:{latitude:0,longitude:0,altitude:null}});
assert.equal(status.textContent,'ok','Automatic reviewed terrain can resolve missing device altitude');
const svgNode=()=>({attributes:{},setAttribute(k,v){this.attributes[k]=v;},removeAttribute(k){delete this.attributes[k];}});
const fallbackGrid=svgNode(),fallbackMarker=svgNode();
fallbackMarker.setAttribute('visibility','visible');
const previewView={dataset:{},querySelector:k=>k.includes('marker')?fallbackMarker:fallbackGrid};
setObserverGlobeReady(previewView,true);
assert.equal(previewView.dataset.globeReady,'1');
assert.equal(fallbackGrid.attributes['aria-hidden'],'true');
assert.equal(fallbackMarker.attributes.visibility,'hidden');
setObserverGlobeReady(previewView,false);
assert.equal(previewView.dataset.globeReady,undefined);
assert.equal(fallbackGrid.attributes['aria-hidden'],undefined);
const css=readFileSync(new URL('../templates/admin/modules/veda/workspace.css',import.meta.url),'utf8');
assert.ok(css.includes('[data-globe-ready="1"] [data-observer-coordinate-grid]{display:none!important}'));
const choose=attachObserverLocation(form,geo,true,()=>++changes);
button.events.click();const oldFix=pending.at(-1);
assert.equal(choose({latitude:'55.754110',longitude:'37.613577'}),true);
oldFix.ok({coords:{latitude:0,longitude:0,altitude:400}});
assert.equal(lat.value,'55.754110');assert.equal(lon.value,'37.613577');assert.equal(height.value,'');
assert.equal(choose({latitude:'91.000000',longitude:'0.000000'}),false);
assert.equal(lat.value,'55.754110');
const hm=node('ellipsoid'),alt=node('20'),hint={hidden:true};
const sectionChoice=node(),solarChoice=node('off');
const heightFields={sky_height_mode:hm,sky_height_m:alt,sky_section_solar_timeline:sectionChoice,sky_terrain_solar:solarChoice};
hm.dispatchEvent=event=>hm.events[event.type]();
attachObserverHeightMode({elements:{namedItem:k=>heightFields[k]},querySelector:()=>hint});
assert.equal(alt.required,false);assert.equal(alt.disabled,true);assert.equal(hint.hidden,false);
sectionChoice.checked=true;sectionChoice.events.change();
assert.equal(hm.value,'terrain');assert.equal(hint.hidden,true);
hm.value='ellipsoid';hm.events.change();
assert.equal(sectionChoice.checked,false);
solarChoice.value='frames';solarChoice.events.change();assert.equal(hm.value,'terrain');
hm.value='absolute';hm.events.change();
sectionChoice.checked=true;sectionChoice.events.change();assert.equal(hm.value,'absolute');
assert.equal(alt.required,true);assert.equal(alt.disabled,false);assert.equal(alt.value,'20');assert.equal(hint.hidden,true);
hm.value='terrain';hm.events.change();
assert.equal(alt.required,false);assert.equal(alt.disabled,true);
console.log('VEDA_DEVICE_LOCATION=PASS');

const {earthResolutionScale,earthViewHeight,earthOverviewFitDistance,earthOverviewZoomHeight,earthOverviewPinchDelta,attachEarthOverviewZoom,earthEnuTransform,localCameraOrbit,earthSliderHeight,earthSliderValue,referenceSphereLines}=await import('../templates/admin/modules/veda/renderer-location.js');
assert.equal(earthResolutionScale(1500,900,2),1);
assert.equal(earthResolutionScale(1000,700,2.5),1);
for(const [w,h,dpr] of [[3000,2400,3],[5000,1000,4],[720,900,3]]){
    const ratio=earthResolutionScale(w,h,dpr)*dpr;
    assert.ok(ratio<=3&&Math.max(w,h)*ratio<=4096+1e-8&&w*h*ratio*ratio<=8*1024*1024+1e-6);
}
const frustum={fovy:Math.PI/3,aspectRatio:1.6},earthRadius=6378137,outerRadius=earthRadius*2.35;
assert.equal(earthViewHeight(frustum,earthRadius,'overview',outerRadius),earthOverviewFitDistance(frustum,outerRadius)-earthRadius);
assert.equal(earthViewHeight(frustum,earthRadius,'local',outerRadius),20000);
console.log('VEDA_INITIAL_FIT_NATIVE_RESOLUTION=PASS');

// A real Earth surface bound replaces the old outer-sphere clamp.
assert.ok(earthOverviewZoomHeight(30000000,120,50,1e9)<26000000);
assert.equal(earthOverviewZoomHeight(51,900,50,1e9),50);
assert.equal(earthOverviewZoomHeight(1e9,-900,50,1e9),1e9);
assert.equal(earthOverviewZoomHeight(10,Infinity,50,1e9),null);
assert.equal(earthOverviewPinchDelta({startPosition:{y:50},endPosition:{y:100}}),600*Math.log(2));
assert.equal(earthOverviewPinchDelta({startPosition:{y:0},endPosition:{y:100}}),null);
{
    const listeners=new Map(),inputs=new Map(),canvas={clientHeight:800,
        addEventListener:(k,fn)=>listeners.set(k,fn),removeEventListener:(k,fn)=>{assert.equal(listeners.get(k),fn);listeners.delete(k);}};
    class Cart {
        constructor(x=0,y=0,z=0){Object.assign(this,{x,y,z});}
        static magnitude(p){return Math.hypot(p.x,p.y,p.z);}
        static multiplyByScalar(p,k,r){Object.assign(r,{x:p.x*k,y:p.y*k,z:p.z*k});return r;}
        static clone(p){return new Cart(p.x,p.y,p.z);}
    }
    let destroyed=false,requests=0,enabled=true,cancelled=0,prevented=0;
    const native={Cartesian3:Cart,Matrix4:{IDENTITY:'identity'},ScreenSpaceEventType:{PINCH_MOVE:'pinch'},
        ScreenSpaceEventHandler:class {constructor(e){assert.equal(e,canvas);}setInputAction(fn,k){inputs.set(k,fn);}destroy(){destroyed=true;inputs.clear();}}};
    const camera={positionWC:new Cart(earthRadius+30000000,0,0),directionWC:new Cart(-1,0,0),upWC:new Cart(0,0,1),
        cancelFlight(){cancelled++;},setView(v){assert.deepEqual(v.orientation,{direction:this.directionWC,up:this.upWC});this.positionWC=v.destination;}};
    const scene={canvas,camera,globe:{ellipsoid:{scaleToGeocentricSurface(p,r){return Cart.multiplyByScalar(p,earthRadius/Cart.magnitude(p),r);}}},requestRender(){requests++;}};
    const controller={enableInputs:true,minimumZoomDistance:50,maximumZoomDistance:1e9};
    const remove=attachEarthOverviewZoom(native,scene,controller,()=>enabled);
    const wheel=deltaY=>listeners.get('wheel')({deltaY,deltaMode:0,preventDefault(){prevented++;}});
    const original=camera.positionWC.x;
    wheel(-120);assert.ok(camera.positionWC.x<original*.95);
    wheel(120);assert.ok(Math.abs(camera.positionWC.x-original)<1e-6);
    inputs.get('pinch')({distance:{startPosition:{y:50},endPosition:{y:100}}});
    const pinched=camera.positionWC.x;assert.ok(pinched<original*.8);
    enabled=false;wheel(-120);assert.equal(camera.positionWC.x,pinched);
    enabled=true;controller.enableInputs=false;wheel(-120);assert.equal(camera.positionWC.x,pinched);
    assert.equal(requests,3);assert.equal(cancelled,3);assert.equal(prevented,2);
    remove();remove();assert.ok(destroyed);assert.equal(listeners.size,0);
}
console.log('VEDA_OVERVIEW_ZOOM_INPUT=PASS');

// Coordinate conversion remains exact even at the poles and antimeridian.
const eqVector=(a,b)=>assert.ok(a.every((v,i)=>Math.abs(v-b[i])<1e-7),a+' != '+b);
const localFrame=earthEnuTransform([earthRadius,0,0],[0,0,0],0,0);
eqVector(localFrame.worldPoint([100,200,300]),[earthRadius+300,100,200]);
eqVector(localFrame.localPoint([earthRadius+300,100,200]),[100,200,300]);
for(const [lat,lon] of [[52,5],[-90,120],[90,-170],[-35,179.9]]){
    const frame=earthEnuTransform([1e6,2e6,3e6],[10,20,30],lat,lon);
    eqVector(frame.localPoint(frame.worldPoint([50,-80,150])),[50,-80,150]);
    eqVector(frame.localVector(frame.worldVector([1,0,0])),[1,0,0]);
}
const eye=localFrame.worldPoint([0,0,500]),down=localFrame.worldVector([0,0,-1]);
const localOrbit=localCameraOrbit(eye,down,localFrame,0);
eqVector(localOrbit.position,[0,0,500]);eqVector(localOrbit.target,[0,0,0]);
assert.equal(localCameraOrbit(eye,localFrame.worldVector([0,0,1]),localFrame,0),null);
assert.throws(()=>earthEnuTransform([earthRadius,0,0],[0,0,0],91,0));
console.log('VEDA_UNIFIED_CAMERA_FRAME=PASS');

for(const value of [0,100,250,500,750,900,1000])
    assert.equal(earthSliderValue(earthSliderHeight(value,1,1e8),1,1e8),value);
assert.equal(earthSliderHeight(0,10,1e8),1e8);
assert.equal(earthSliderHeight(1000,10,1e8),10);
assert.equal(earthSliderHeight(1001,10,1e8),null);
assert.equal(earthSliderValue(-1,10,1e8),null);
assert.equal(earthResolutionScale(1000,700,1,1.25),1.25);
for(const [w,h,dpr] of [[3000,2400,3],[5000,1000,4],[720,900,3]]){
    const ratio=earthResolutionScale(w,h,dpr,1.25)*dpr;
    assert.ok(ratio<=3&&Math.max(w,h)*ratio<=4096+1e-8&&w*h*ratio*ratio<=8*1024*1024+1e-6);
}
assert.ok(referenceSphereLines([0,0,0],1,144).every(line=>line.length===145));

{
    // Independent original scalar grid implementation, preserving operation
    // order, signed zero, repeated endpoints and output ownership.
    function scalarGrid(center,radius,segments=72){
        if(!Array.isArray(center)||center.length!==3||!center.every(Number.isFinite)||!Number.isFinite(radius)||radius<=0)return [];
        const point=(a,b)=>[center[0]+radius*Math.cos(b)*Math.cos(a),
            center[1]+radius*Math.cos(b)*Math.sin(a),center[2]+radius*Math.sin(b)];
        if(!Number.isInteger(segments)||segments<72||segments>144)return [];
        const circle=fn=>Array.from({length:segments+1},(_,i)=>fn(i*2*Math.PI/segments));
        const lines=[-60,-30,0,30,60].map(lat=>circle(a=>point(a,lat*Math.PI/180)));
        for(let lon=0;lon<180;lon+=30){
            const a=lon*Math.PI/180;
            lines.push(circle(b=>point(a,b)));
        }
        return lines;
    }
    let seed=6217,comparisons=0,vertices=0;
    const random=()=>((seed=(Math.imul(seed,1664525)+1013904223)>>>0)/2**32);
    for(let n=72;n<=144;n++)for(const [center,radius] of [
        [[0,0,0],1],[[6378137,0,0],6378137*1.65],[[1e12,-1e12,0],1e-8],
        [[-0,0,-0],Number.MIN_VALUE],[[0,0,0],Number.MAX_VALUE],
        ...Array.from({length:9},()=>[Array.from({length:3},()=>(random()-.5)*1e9),10**(random()*18-9)])
    ]){
        const expected=scalarGrid(center,radius,n),actual=referenceSphereLines(center,radius,n);
        assert.deepEqual(actual,expected);comparisons++;vertices+=actual.length*(n+1);
    }
    for(const args of [[null,1,72],[[0,0,0],0,72],[[0,0,Infinity],1,72],
        [[0,0,0],1,71],[[0,0,0],1,145],[[0,0,0],1,72.5],[[0,0,0],NaN,72]])
        assert.deepEqual(referenceSphereLines(...args),scalarGrid(...args));
    const a=referenceSphereLines([0,0,0],1),b=referenceSphereLines([0,0,0],1);
    a[0][0][0]=42;assert.deepEqual(b,scalarGrid([0,0,0],1));
    assert.notEqual(a[0][1][0],42);
    console.log('VEDA_REFERENCE_GRID_PARITY=PASS comparisons='+comparisons+' vertices='+vertices);
    if(process.argv.includes('--benchmark-grid')){
        const median=values=>[...values].sort((a,b)=>a-b)[Math.floor(values.length/2)];
        for(const n of [72,108,144]){
            let sink=0;
            const run=(fn,rounds)=>{
                const start=performance.now();
                for(let i=0;i<rounds;i++){
                    const lines=fn([6378137,i%31,0],1e7,n);
                    sink+=lines[0][i%(n+1)][0];
                }
                return performance.now()-start;
            };
            run(scalarGrid,400);run(referenceSphereLines,400);
            const before=[],after=[];
            for(let i=0;i<7;i++){
                if(i%2){after.push(run(referenceSphereLines,2000));before.push(run(scalarGrid,2000));}
                else{before.push(run(scalarGrid,2000));after.push(run(referenceSphereLines,2000));}
            }
            assert.ok(Number.isFinite(sink));
            const x=median(before),y=median(after);
            console.log('VEDA_REFERENCE_GRID_BENCHMARK='+JSON.stringify({segments:n,rounds:2000,repetitions:7,
                node:process.version,before_ms:x,after_ms:y,reduction_percent:100*(1-y/x),
                scalar_trig_calls:55*(n+1),optimized_trig_calls:2*(n+1)+22}));
        }
    }
}

const timeSource=readFileSync(new URL('../templates/admin/modules/veda/time-display.js',import.meta.url),'utf8');
const {observationTimeText,createObservationTimeFormatter,observationInitialFrame,observationDayFields}=await import('data:text/javascript;base64,'+Buffer.from(timeSource).toString('base64'));
const winter=Date.parse('2026-01-15T12:00:00Z')/1000,summer=Date.parse('2026-07-15T12:00:00Z')/1000;
assert.equal(observationTimeText(winter,'utc','Europe/Berlin'),'2026-01-15T12:00:00.000Z');
assert.match(observationTimeText(winter,'observer','Europe/Berlin','en-GB'),/13:00:00.*GMT\+1.*Europe\/Berlin/);
assert.match(observationTimeText(summer,'observer','Europe/Berlin','en-GB'),/14:00:00.*GMT\+2.*Europe\/Berlin/);
assert.match(observationTimeText(winter,'device','UTC','en-GB','Asia/Tokyo'),/21:00:00.*GMT\+9.*Asia\/Tokyo/);
assert.equal(observationTimeText(winter,'observer','not/a/zone'),'2026-01-15T12:00:00.000Z');
const frames=[0,1800,3600].map(epoch=>({epoch}));
assert.equal(observationInitialFrame(frames,1900),1);
assert.equal(observationInitialFrame(frames,5000),0);
assert.deepEqual(observationDayFields('2026-12-10','10',10),{start:'2026-12-10T00:00',hours:'24',minutes:'30'});
assert.deepEqual(observationDayFields('2024-02-29','10',1),{start:'2024-02-29T00:00',hours:'24',minutes:'10'});
assert.equal(observationDayFields('2026-02-30','30',10),null);
console.log('VEDA_CAMERA_CLOCK_CONTROLS=PASS');
// Compare the prepared clock to the former scalar formatting contract,
// including UTC, invalid zones and offset changes at DST boundaries.
const oldClock=(epoch,mode,zone,locale,deviceZone)=>{
    const instant=new Date(epoch*1000);
    if(!Number.isFinite(instant.getTime()))return '';
    if(mode!=='observer'&&mode!=='device')return instant.toISOString();
    try{
        const timeZone=mode==='observer'?zone:deviceZone??Intl.DateTimeFormat().resolvedOptions().timeZone;
        if(typeof timeZone!=='string'||!timeZone)return instant.toISOString();
        return new Intl.DateTimeFormat(locale,{timeZone,year:'numeric',month:'2-digit',day:'2-digit',
            hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'shortOffset'}).format(instant)+' · '+timeZone;
    }catch{return instant.toISOString();}
};
let clockChecks=0;
for(const locale of ['en-GB','ru','de','fr','it','be','sa']){
    const prepared=createObservationTimeFormatter(locale);
    for(const mode of ['utc','observer','device'])for(const zone of ['Europe/Berlin','Asia/Kathmandu','America/New_York','not/a/zone','']){
        for(const epoch of [winter,summer,Date.parse('2026-03-29T00:59:59Z')/1000,Date.parse('2026-03-29T01:00:00Z')/1000,NaN]){
            assert.equal(prepared(epoch,mode,zone,zone),oldClock(epoch,mode,zone,locale,zone));
            clockChecks++;
        }
    }
}
const originalDateTimeFormat=Intl.DateTimeFormat;let constructions=0;
try{
    Intl.DateTimeFormat=function(...args){constructions++;return new originalDateTimeFormat(...args);};
    const prepared=createObservationTimeFormatter('en-GB');
    for(let i=0;i<512;i++)prepared(winter+i*60,'observer','Europe/Berlin');
    assert.equal(constructions,1);
    prepared(summer,'observer','Asia/Kathmandu');assert.equal(constructions,2);
    prepared(winter,'utc','UTC');assert.equal(constructions,2);
}finally{Intl.DateTimeFormat=originalDateTimeFormat;}
console.log('VEDA_CLOCK_FORMAT_REUSE=PASS comparisons='+clockChecks+' frames=512 formatters=1');


// Independent pre-optimization reference for exact label placement.
// Optional timing report: node tests/veda-observer-location.mjs --benchmark-labels
function referenceLayout(items,width,height,avoidOverlap=false){
    const used=[],out=new Map(),pad=3;
    if(!Array.isArray(items)||!(width>0&&height>0))return out;
    for(const p of items){
        if(![p.x,p.y,p.width,p.height].every(Number.isFinite)||p.width<=0||p.height<=0||
            p.x<0||p.x>width||p.y<0||p.y>height)continue;
        const w=Math.min(p.width,width-2*pad),h=Math.min(p.height,height-2*pad);
        if(w<=0||h<=0)continue;
        const gap=p.id==='observer'?36:14;
        if(p.id==='observer')used.push([p.x-14,p.y-34,p.x+14,p.y+2]);
        let best=null,score=Infinity;
        for(const [dx,dy] of [[0,-gap],[0,h+14],[-w/2-12,0],[w/2+12,0],
            [0,-h-18],[0,2*h+18],[-w/2-16,-h-14],[w/2+16,-h-14],
            [-w/2-16,2*h+14],[w/2+16,2*h+14],[0,-2*h-24],[0,3*h+24]]){
            const x=Math.max(pad+w/2,Math.min(width-pad-w/2,p.x+dx));
            const y=Math.max(pad+h,Math.min(height-pad,p.y+dy));
            const box=[x-w/2,y-h,x+w/2,y];
            let overlap=0;
            for(const q of used)overlap+=Math.max(0,Math.min(box[2]+pad,q[2])-Math.max(box[0]-pad,q[0]))*
                Math.max(0,Math.min(box[3]+pad,q[3])-Math.max(box[1]-pad,q[1]));
            const cost=overlap*10000+(x-p.x)**2+(y-p.y+gap)**2;
            if(cost<score){score=cost;best={box,overlap,offset:[x-p.x,y-p.y]};}
        }
        if(best&&(!avoidOverlap||p.id==='observer'||p.important===true||best.overlap===0)){used.push(best.box);out.set(p.id,best.offset);}
    }
    return out;
}
{
    const {earthLabelLayout:optimized}=await import('../templates/admin/modules/veda/renderer-location.js');
    let seed=6217;
    const random=()=>((seed=(Math.imul(seed,1664525)+1013904223)>>>0)/2**32);
    function fixture(n,w,h,dense=false){
        return Array.from({length:n},(_,i)=>({id:i===0?'observer':'point-'+i,
            x:dense?w*(.35+.3*random()):w*random(),y:dense?h*(.35+.3*random()):h*random(),
            width:18+130*random(),height:12+20*random(),important:i%11===0}));
    }
    let comparisons=0,labels=0;
    for(let i=0;i<1000;i++){
        const w=i%31===0?5:60+2000*random(),h=i%29===0?5:60+1200*random();
        const items=fixture(i%127,w,h,i%2===0);
        if(items.length>6){
            items[1].x=-1;items[2].width=0;items[3].x=w;items[3].y=h;
            items[4].y=NaN;items[5].width=w*2;items[6].id=items[0].id;
        }
        for(const avoid of [false,true]){
            assert.deepEqual([...optimized(items,w,h,avoid)],[...referenceLayout(items,w,h,avoid)]);
            comparisons++;labels+=items.length;
        }
    }
    console.log('VEDA_LABEL_LAYOUT_PARITY=PASS comparisons='+comparisons+' labels='+labels);
    if(process.argv.includes('--benchmark-labels')){
        const median=a=>[...a].sort((a,b)=>a-b)[Math.floor(a.length/2)];
        for(const [n,dense,avoid,rounds] of [[20,false,true,1000],[128,false,true,100],[128,true,true,100],[512,false,true,25],[512,true,false,10]]){
            const cases=Array.from({length:10},()=>fixture(n,1280,800,dense));
            for(const items of cases)
                assert.deepEqual([...optimized(items,1280,800,avoid)],[...referenceLayout(items,1280,800,avoid)]);
            const run=(fn,count)=>{
                let visible=0;const start=performance.now();
                for(let i=0;i<count;i++)visible+=fn(cases[i%cases.length],1280,800,avoid).size;
                return {ms:performance.now()-start,visible};
            };
            run(referenceLayout,Math.min(rounds,25));run(optimized,Math.min(rounds,25));
            const before=[],after=[];
            for(let i=0;i<5;i++){
                const first=run(i%2?optimized:referenceLayout,rounds),second=run(i%2?referenceLayout:optimized,rounds);
                assert.equal(first.visible,second.visible);
                before.push((i%2?second:first).ms);after.push((i%2?first:second).ms);
            }
            const x=median(before),y=median(after);
            console.log('VEDA_LABEL_LAYOUT_BENCHMARK='+JSON.stringify({labels:n,dense,avoid_overlap:avoid,rounds,
                repetitions:5,viewport:[1280,800],node:process.version,before_ms:x,after_ms:y,
                speedup:x/y,reduction_percent:(1-y/x)*100}));
        }
    }
}
