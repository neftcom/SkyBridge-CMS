// SPDX-License-Identifier: MIT
// Fixed, exact local vector data. Never load SVG through an image decoder,
// execute markup, or send coordinates to an imagery provider.
export const EARTH_VECTOR_URL='/templates/admin/assets/position/earth-land.svg';
const BYTES=70247;
const SHA256='1039da9f4f74177982082213ed5e12b0482f9c5fd6dbfb8f2b3475b4fcbb489f';
export async function earthLandPaths(bytes,cryptography=globalThis.crypto){
    if(!(bytes instanceof Uint8Array)||bytes.byteLength!==BYTES||!cryptography?.subtle)
        throw Error('Invalid map bytes');
    const digest=new Uint8Array(await cryptography.subtle.digest('SHA-256',bytes));
    if(Array.from(digest,b=>b.toString(16).padStart(2,'0')).join('')!==SHA256)
        throw Error('Invalid map digest');
    const text=new TextDecoder('utf-8',{fatal:true}).decode(bytes);
    // Only the M/L/Z land outlines in the pinned generated SVG are data.
    // No SVG DOM parsing, innerHTML, external resource or SVG image decode.
    const paths=Array.from(text.matchAll(/^    <path d="([MLZ0-9 ]+)"\/>$/gm),m=>m[1]);
    if(paths.length!==127)throw Error('Invalid map polygons');
    return paths;
}
export async function earthVectorBytes(response){
    const reader=response.body.getReader(),bytes=new Uint8Array(BYTES);
    let offset=0;
    try{
        for(;;){
            const {done,value}=await reader.read();
            if(done)break;
            if(offset+value.byteLength>BYTES)throw Error('Oversized map');
            bytes.set(value,offset);offset+=value.byteLength;
        }
    }finally{await reader.cancel().catch(()=>{});reader.releaseLock();}
    if(offset!==BYTES)throw Error('Incomplete map');
    return bytes;
}
export function renderEarthTexture(paths,makeCanvas=()=>document.createElement('canvas')){
    if(!Array.isArray(paths)||paths.length!==127)throw Error('Invalid map paths');
    const canvas=makeCanvas();canvas.width=2048;canvas.height=1024;
    const ctx=canvas.getContext('2d',{alpha:false});
    if(!ctx)throw Error('Canvas unavailable');
    ctx.fillStyle='#719eb4';ctx.fillRect(0,0,canvas.width,canvas.height);
    ctx.setTransform(canvas.width/360000,0,0,canvas.height/180000,0,0);
    ctx.fillStyle='#a5b88a';ctx.strokeStyle='#547c70';ctx.lineWidth=85;ctx.lineJoin='round';
    for(const outline of paths){
        if(typeof outline!=='string'||outline.length>20000)throw Error('Invalid polygon');
        ctx.beginPath();let end=0;
        for(const m of outline.matchAll(/([ML])([0-9]+) ([0-9]+)|(Z)/g)){
            if(m.index!==end)throw Error('Invalid polygon command');
            end+=m[0].length;
            if(m[4])ctx.closePath();
            else{
                const x=Number(m[2]),y=Number(m[3]);
                if(x>360000||y>180000)throw Error('Invalid map coordinate');
                if(m[1]==='M')ctx.moveTo(x,y);else ctx.lineTo(x,y);
            }
        }
        if(end!==outline.length||!outline.startsWith('M')||!outline.endsWith('Z'))
            throw Error('Invalid polygon path');
        ctx.fill('evenodd');ctx.stroke();
    }
    ctx.beginPath();
    for(let x=30000;x<360000;x+=30000){ctx.moveTo(x,0);ctx.lineTo(x,180000);}
    for(let y=30000;y<180000;y+=30000){ctx.moveTo(0,y);ctx.lineTo(360000,y);}
    ctx.strokeStyle='#274c59';ctx.globalAlpha=.24;ctx.lineWidth=65;ctx.stroke();
    ctx.beginPath();ctx.moveTo(0,90000);ctx.lineTo(360000,90000);
    ctx.moveTo(180000,0);ctx.lineTo(180000,180000);
    ctx.strokeStyle='#294f5e';ctx.globalAlpha=.58;ctx.lineWidth=110;ctx.stroke();
    ctx.globalAlpha=1;
    return canvas;
}
// Cesium receives an ordinary PNG image created locally in memory. Its
// pinned Resource implementation decodes data URIs without another network
// request. No raster file is shipped and the original SVG remains the source.
async function prepareEarthTexture({fetcher=globalThis.fetch,makeCanvas,cryptography=globalThis.crypto}={}){
    let status='map-fetch';
    const abort=new AbortController(),timeout=setTimeout(()=>abort.abort(),8000);
    try{
        // Only a successful HTTP response with invalid bytes may trigger
        // one reload. Both attempts share the original eight-second deadline.
        let paths=null;
        for(const cache of ['no-cache','reload']){
            status='map-fetch';
            const response=await fetcher(EARTH_VECTOR_URL,{credentials:'same-origin',redirect:'error',cache,signal:abort.signal});
            if(!response.ok||!response.body)throw Error('Map response unavailable');
            try{
                const bytes=await earthVectorBytes(response);
                status='map-integrity';
                paths=await earthLandPaths(bytes,cryptography);
                break;
            }catch(e){if(cache==='reload'||abort.signal.aborted)throw e;}
        }
        if(!paths||abort.signal.aborted)throw Error('Map verification unavailable');
        clearTimeout(timeout);
        status='map-canvas';
        const canvas=renderEarthTexture(paths,makeCanvas);
        const png=canvas.toDataURL('image/png');
        canvas.width=canvas.height=0;
        if(!png.startsWith('data:image/png;base64,')||png.length>8388608)
            throw Error('Invalid texture');
        return {png,status:'ready'};
    }catch{return {png:null,status};}
    finally{clearTimeout(timeout);}
}
let texture=null;
export async function loadEarthBasemap(C,options){
    // Explicit injection is isolated (including tests); production mounts share
    // only the verified derived PNG, never a scene-owned imagery layer.
    if(options===undefined&&!texture){
        const pending=prepareEarthTexture();texture=pending;
        pending.then(value=>{if(!value.png&&texture===pending)texture=null;});
    }
    const {png,status}=await (options===undefined?texture:prepareEarthTexture(options));
    if(!png)return {provider:null,status};
    try{
        const provider=await C.SingleTileImageryProvider.fromUrl(png,
            {credit:new C.Credit('Natural Earth · 1:110m',true)});
        if(!provider||provider.tileWidth!==2048||provider.tileHeight!==1024)
            throw Error('Invalid imagery provider');
        return {provider,status:'ready'};
    }catch{return {provider:null,status:'map-texture'};}
}

// Geometry and camera do not depend on the optional cartographic texture.
// A late base layer must remain below any already attached relief imagery.
export function prepareEarthBasemap(C,widget,host,load=loadEarthBasemap){
    let status='pending';
    host.dataset.basemap=host.dataset.basemapStatus=status;
    const finish=value=>{
        status=value;
        host.dataset.basemap=value==='ready'?'ready':'unavailable';
        host.dataset.basemapStatus=value;
        return value==='ready';
    };
    const settled=new Promise(resolve=>setTimeout(resolve,0)).then(()=>{
        if(!widget.isDestroyed())return load(C);
    }).then(result=>{
        if(widget.isDestroyed())return false;
        if(!result?.provider)return finish(result?.status??'map-fetch');
        widget.scene.imageryLayers.addImageryProvider(result.provider,0);
        widget.scene.requestRender();return finish('ready');
    }).catch(()=>widget.isDestroyed()?false:finish('map-texture'));
    return {get status(){return status;},settled};
}
