// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const raw=readFileSync(new URL('../templates/admin/modules/veda/observer-location.js',import.meta.url),'utf8');
const {observerDeviceLocation,attachObserverLocation,observerLocationPoint}=await import('data:text/javascript;base64,'+Buffer.from(raw).toString('base64'));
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
console.log('VEDA_DEVICE_LOCATION=PASS');
