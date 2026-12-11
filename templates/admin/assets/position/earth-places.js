// SPDX-License-Identifier: MIT
// One public, local geographic overview. Coordinates are CRS84/WGS84
// source points, never elevation measurements or live geocoder responses.
export const EARTH_PLACES_URL='/templates/admin/assets/position/earth-places.json';
const BYTES=57743;
const SHA256='896b7aee10856f6db8ffb44f45bbe8233eb017c5398a9469b891a5680bc7bfea';
const languages=['source','en','ru','de','fr','it'];
const plain=s=>typeof s==='string'&&s.length>0&&s.length<=128&&!/[\x00-\x1f\x7f]/.test(s);
const coordinate=(s,max)=>typeof s==='string'&&/^-?(?:0|[1-9][0-9]{0,2})\.[0-9]{6}$/.test(s)&&Math.abs(Number(s))<=max;
export async function decodeEarthPlaces(bytes,cryptography=globalThis.crypto){
    if(!(bytes instanceof Uint8Array)||bytes.byteLength!==BYTES||!cryptography?.subtle)throw Error('Place catalogue bytes');
    const hash=new Uint8Array(await cryptography.subtle.digest('SHA-256',bytes));
    if(Array.from(hash,b=>b.toString(16).padStart(2,'0')).join('')!==SHA256)throw Error('Place catalogue digest');
    const d=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(bytes));
    if(d.format!==1||d.source!=='Natural Earth 5.1.2 · 1:110m'||d.crs!=='OGC:CRS84'||
        !Array.isArray(d.places)||d.places.length!==243)throw Error('Place catalogue identity');
    let previous=0;
    for(const p of d.places){
        if(!Number.isSafeInteger(p.id)||p.id<=previous||!coordinate(p.latitude,90)||!coordinate(p.longitude,180)||
            !Number.isInteger(p.rank)||p.rank<0||p.rank>8||!plain(p.region)||!p.names||
            Object.keys(p.names).length!==languages.length||!languages.every(k=>plain(p.names[k]))||
            !Array.isArray(p.aliases)||p.aliases.length>12||!p.aliases.every(plain))throw Error('Place catalogue entry');
        previous=p.id;Object.freeze(p.names);Object.freeze(p.aliases);Object.freeze(p);
    }
    return Object.freeze(d.places);
}
// One bounded revalidation attempt on a successful but invalid response.
// Never accept unverified bytes, follow redirects or switch catalogue source.
async function readPlacesResponse(r){
    if(!r.ok||!r.body)return null;
    const reader=r.body.getReader(),bytes=new Uint8Array(BYTES);let offset=0;
    try{
        for(;;){
            const {done,value}=await reader.read();if(done)break;
            if(offset+value.byteLength>BYTES)throw Error('Oversized place catalogue');
            bytes.set(value,offset);offset+=value.byteLength;
        }
    }finally{await reader.cancel().catch(()=>{});reader.releaseLock();}
    if(offset!==BYTES)throw Error('Incomplete place catalogue');
    return await decodeEarthPlaces(bytes);
}
let pending=null;
export function loadEarthPlaces(){
    if(pending)return pending;
    const attempt=(async()=>{
        const abort=new AbortController(),timeout=setTimeout(()=>abort.abort(),8000);
        try{
            for(const cache of ['no-cache','reload']){
                const r=await fetch(EARTH_PLACES_URL,{credentials:'same-origin',redirect:'error',cache,signal:abort.signal});
                if(!r.ok||!r.body)return null;
                try{return await readPlacesResponse(r);}
                catch{if(abort.signal.aborted)return null;}
            }
            return null;
        }catch{return null;}finally{clearTimeout(timeout);}
    })();
    pending=attempt;
    // Do not permanently poison the catalogue on a transient failed load.
    attempt.then(value=>{if(value===null&&pending===attempt)pending=null;});
    return attempt;
}
export function earthPlaceName(p,lang){
    const l=typeof lang==='string'?lang.toLowerCase().split(/[-_]/,1)[0]:'';
    return p.names[languages.includes(l)?l:'source'];
}
const folded=s=>s.normalize('NFKD').replace(/\p{M}/gu,'').toLowerCase().trim().replace(/\s+/g,' ');
export function searchEarthPlaces(places,query,lang,limit=12){
    if(!Array.isArray(places)||typeof query!=='string'||query.length>128||!Number.isInteger(limit)||limit<1||limit>243)return [];
    const q=folded(query);if(q.length<2)return [];
    const out=[];
    for(const p of places){
        const names=[...Object.values(p.names),...p.aliases].map(folded);
        const score=names.includes(q)?0:names.some(n=>n.startsWith(q))?1:
            names.some(n=>n.includes(q))?2:
            names.some(n=>folded(n+' '+p.region).includes(q))?3:Infinity;
        if(Number.isFinite(score))out.push({p,score});
    }
    const label=p=>earthPlaceName(p,lang);
    return out.sort((a,b)=>a.score-b.score||a.p.rank-b.p.rank||label(a.p).localeCompare(label(b.p))||a.p.id-b.p.id).slice(0,limit).map(r=>r.p);
}
export function earthPlaceRank(height){
    if(!Number.isFinite(height))return 0;
    return height<500000?8:height<2000000?3:height<6000000?1:0;
}
export function createEarthPlaceLayer(C,scene,places,lang){
    if(!Array.isArray(places))return null;
    const points=scene.primitives.add(new C.PointPrimitiveCollection());
    const labels=scene.primitives.add(new C.LabelCollection());
    let enabled=false,count=0,last=null;
    const rows=places.map(p=>{
        const position=C.Cartesian3.fromDegrees(Number(p.longitude),Number(p.latitude),0);
        const normal=scene.globe.ellipsoid.geodeticSurfaceNormal(position,new C.Cartesian3());
        const marker=points.add({position,pixelSize:5,color:C.Color.fromCssColorString('#344b55'),
            outlineColor:C.Color.WHITE,outlineWidth:1,show:false,disableDepthTestDistance:Infinity});
        const label=labels.add({position,text:earthPlaceName(p,lang),font:'600 12px Roboto, "Noto Sans", "DejaVu Sans", sans-serif',fillColor:C.Color.fromCssColorString('#344b55'),
            outlineColor:C.Color.WHITE,outlineWidth:1,style:C.LabelStyle.FILL_AND_OUTLINE,
            pixelOffset:new C.Cartesian2(0,-8),verticalOrigin:C.VerticalOrigin.BOTTOM,show:false,disableDepthTestDistance:Infinity});
        return {position,normal,rank:p.rank,marker,label};
    });
    function update(){
        // Cesium preUpdate can run even when no render is requested. Avoid
        // scanning the catalogue when hidden or when camera/rank are unchanged.
        if(!enabled){
            if(count)for(const r of rows)if(r.marker.show)r.marker.show=r.label.show=false;
            count=0;last=null;return;
        }
        const eye=scene.camera.positionWC,rank=earthPlaceRank(scene.camera.positionCartographic?.height);
        const next=eye?[eye.x,eye.y,eye.z,rank]:null;
        if(next&&last&&next.every((v,i)=>v===last[i]))return;
        last=next;count=0;
        for(const r of rows){
            const p=r.position,n=r.normal;
            const show=!!(eye&&r.rank<=rank&&((eye.x-p.x)*n.x+(eye.y-p.y)*n.y+(eye.z-p.z)*n.z>0));
            if(r.marker.show!==show)r.marker.show=r.label.show=show;
            if(show)++count;
        }
    }
    scene.preUpdate.addEventListener(update);
    update();
    return {setVisible(value){const next=!!value;if(next!==enabled){enabled=next;update();scene.requestRender();}return enabled;},
        visibleCount:()=>count,count:()=>rows.length};
}

// The independently verified catalogue may arrive after the globe. Preserve
// visibility choices and do not attach late resources to a retired widget.
export function prepareEarthPlaces(C,widget,host,lang,load=loadEarthPlaces){
    let layer=null,visible=false,status='pending';
    host.dataset.earthPlaces=status;
    const finish=value=>{host.dataset.earthPlaces=status=value;return value==='ready';};
    const settled=new Promise(resolve=>setTimeout(resolve,0)).then(()=>{
        if(!widget.isDestroyed())return load();
    }).then(places=>{
        if(widget.isDestroyed())return false;
        layer=createEarthPlaceLayer(C,widget.scene,places,lang);
        if(!layer)return finish('unavailable');
        layer.setVisible(visible);return finish('ready');
    }).catch(()=>widget.isDestroyed()?false:finish('unavailable'));
    return {get status(){return status;},settled,
        setVisible(value){visible=value===true;return !widget.isDestroyed()&&(layer?.setVisible(visible)??false);},
        count:()=>layer?.count()??0,visibleCount:()=>layer?.visibleCount()??0};
}
