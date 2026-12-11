// SPDX-License-Identifier: MIT
// Read-only public overview. Heights are display offsets above sea level.
const columns=2160,rows=1080,tileSize=33,lastLevel=5;
const resource='/templates/admin/assets/position/gebco-2025-10m.bin';
let cached=null;

async function readBytes(stream,length){
    const reader=stream.getReader(),bytes=new Uint8Array(length);
    let offset=0;
    try{
        for(;;){
            const {done,value}=await reader.read();
            if(done)break;
            if(offset+value.length>length)throw Error('Oversized relief grid');
            bytes.set(value,offset);offset+=value.length;
        }
    }finally{await reader.cancel().catch(()=>{});reader.releaseLock();}
    if(offset!==length)throw Error('Incomplete relief grid');
    return bytes;
}

async function loadGrid(receipt){
    const abort=new AbortController(),timeout=setTimeout(()=>abort.abort(),10000);
    try{
        const response=await fetch(resource,{credentials:'same-origin',redirect:'error',signal:abort.signal});
        if(!response.ok||!response.body)throw Error('Relief grid unavailable');
        const packed=await readBytes(response.body,receipt.bytes);
        const digest=new Uint8Array(await crypto.subtle.digest('SHA-256',packed));
        if(Array.from(digest,b=>b.toString(16).padStart(2,'0')).join('')!==receipt.sha256)throw Error('Stale relief grid');
        const stream=new Blob([packed]).stream().pipeThrough(new DecompressionStream('gzip'));
        const raw=await readBytes(stream,columns*rows*2);
        // The wire representation is little-endian on all devices.
        const view=new DataView(raw.buffer),heights=new Uint16Array(columns*rows);
        for(let i=0;i<heights.length;i++)heights[i]=view.getUint16(2*i,true);
        return heights;
    }finally{clearTimeout(timeout);}
}
function sample(grid,x,y){
    x=(x%columns+columns)%columns;
    y=Math.min(rows-1,Math.max(0,y));
    return grid[y*columns+x];
}
function sampler(grid){
    const polarMean=y=>grid.subarray(y*columns,(y+1)*columns).reduce((a,b)=>a+b,0)/columns;
    const north=polarMean(0),south=polarMean(rows-1);
    return (lon,lat)=>{
        const x=(lon+180)*6-.5,y=(90-lat)*6-.5;
        const col=Math.floor(x),row=Math.floor(y),fx=x-col,fy=y-row;
        const linear=r=>sample(grid,col,r)*(1-fx)+sample(grid,col+1,r)*fx;
        if(y<0)return linear(0)*(1+2*y)-2*y*north;
        if(y>rows-1){const f=2*(y-rows+1);return linear(rows-1)*(1-f)+f*south;}
        return linear(row)*(1-fy)+linear(row+1)*fy;
    };
}

function terrainProvider(C,grid,credit){
    const tilingScheme=new C.GeographicTilingScheme(),height=sampler(grid);
    const availability=new C.TileAvailability(tilingScheme,lastLevel);
    for(let i=0;i<=lastLevel;i++)availability.addAvailableTileRange(i,0,0,
        tilingScheme.getNumberOfXTilesAtLevel(i)-1,tilingScheme.getNumberOfYTilesAtLevel(i)-1);
    const error=C.TerrainProvider.getEstimatedLevelZeroGeometricErrorForAHeightmap(
        tilingScheme.ellipsoid,tileSize,tilingScheme.getNumberOfXTilesAtLevel(0));
    return {tilingScheme,availability,credit,errorEvent:new C.Event(),hasWaterMask:false,hasVertexNormals:false,
        getLevelMaximumGeometricError:level=>error/2**level,
        getTileDataAvailable:(x,y,level)=>availability.isTileAvailable(level,x,y),
        loadTileDataAvailability:()=>undefined,
        requestTileGeometry(x,y,level){
            const box=tilingScheme.tileXYToRectangle(x,y,level),buffer=new Float32Array(tileSize*tileSize);
            for(let j=0;j<tileSize;j++){
                const lat=C.Math.toDegrees(box.north-box.height*j/(tileSize-1));
                for(let i=0;i<tileSize;i++){
                    const lon=C.Math.toDegrees(box.west+box.width*i/(tileSize-1));
                    buffer[j*tileSize+i]=height(lon,lat);
                }
            }
            return Promise.resolve(new C.HeightmapTerrainData({buffer,width:tileSize,height:tileSize,
                childTileMask:level<lastLevel?15:0}));
        }};
}

// A static shaded tint makes regional height differences legible from space.
// Lighting here is cartographic, independent of the observation's UTC.
function reliefImage(grid){
    const canvas=document.createElement('canvas');
    canvas.width=columns/2;canvas.height=rows/2;
    const ctx=canvas.getContext('2d'),image=ctx.createImageData(canvas.width,canvas.height);
    for(let j=0;j<canvas.height;j++){
        const y=2*j+1,lat=(90-(y+.5)/6)*Math.PI/180,lonScale=Math.max(.1,Math.cos(lat));
        for(let i=0;i<canvas.width;i++){
            const x=2*i+1,h=sample(grid,x,y);
            if(!h)continue;
            const gradient=(sample(grid,x+1,y)-sample(grid,x-1,y))/lonScale+sample(grid,x,y+1)-sample(grid,x,y-1);
            const shade=Math.max(-65,Math.min(65,gradient/16)),k=4*(j*canvas.width+i);
            image.data[k]=148+shade;image.data[k+1]=119+shade;image.data[k+2]=86+shade;
            image.data[k+3]=Math.min(210,30+h/20+Math.abs(shade));
        }
    }
    ctx.putImageData(image,0,0);
    const png=canvas.toDataURL('image/png');canvas.width=canvas.height=0;
    return png;
}

export async function loadGlobeRelief(C,receipt){
    if(receipt?.format!==1||receipt.id!=='gebco-2025-10m-land'||receipt.columns!==columns||
        receipt.rows!==rows||!Number.isInteger(receipt.bytes)||receipt.bytes<1||receipt.bytes>2*1024*1024||
        typeof receipt.sha256!=='string'||!/^[0-9a-f]{64}$/.test(receipt.sha256))return null;
    try{
        if(!cached||cached.sha!==receipt.sha256||cached.bytes!==receipt.bytes){
            const entry={sha:receipt.sha256,bytes:receipt.bytes,promise:loadGrid(receipt),png:null};
            cached=entry;
            entry.promise.catch(()=>{if(cached===entry)cached=null;});
        }
        const entry=cached,grid=await entry.promise,credit=new C.Credit('GEBCO 2025 · GMT · 10′',true);
        const terrain=terrainProvider(C,grid,credit);
        let imagery=null;
        try{
            entry.png??=reliefImage(grid);
            imagery=await C.SingleTileImageryProvider.fromUrl(entry.png,{credit});
        }catch{}
        return {terrain,imagery};
    }catch{return null;}
}

// A reviewed regional mesh owns its own elevation datum and geometry.
export function attachGlobeRelief(C,scene,relief,visible=true){
    const flat=scene.globe.terrainProvider;
    const tint=relief?.imagery?scene.imageryLayers.addImageryProvider(relief.imagery):null;
    function setVisible(show){
        const provider=show&&relief?relief.terrain:flat;
        if(scene.globe.terrainProvider!==provider)scene.globe.terrainProvider=provider;
        if(tint)tint.show=show;
        scene.requestRender();
    }
    if(relief)setVisible(visible);
    return setVisible;
}

// Optional overview data must never hold up the initial geometric scene.
// Keep pending choices and refuse updates to retired widgets.
export function prepareGlobeOverview(C,widget,host,receipt,regional,load=loadGlobeRelief){
    const wanted=!regional&&receipt!==null;
    host.dataset.reliefSource=regional?'regional':wanted?'pending':'unavailable';
    let visible=true,apply=()=>{};
    const ready=wanted?new Promise(resolve=>setTimeout(resolve,0)).then(()=>{
        if(widget.isDestroyed())return null;
        return load(C,receipt);
    }).then(overview=>{
        if(widget.isDestroyed())return false;
        if(overview){
            apply=attachGlobeRelief(C,widget.scene,overview,visible);
            host.dataset.reliefSource='overview';return true;
        }
        host.dataset.reliefSource='unavailable';return false;
    }).catch(()=>{
        if(!widget.isDestroyed())host.dataset.reliefSource='unavailable';
        return false;
    }):Promise.resolve(regional);
    return {ready,available:()=>host.dataset.reliefSource!=='unavailable',
        setVisible(value){visible=value;if(!widget.isDestroyed())apply(value);}};
}
