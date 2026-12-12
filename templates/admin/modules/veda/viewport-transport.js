// SPDX-License-Identifier: MIT
import {regionalViewportTransform,prepareRegionalFaceViewport} from '../../assets/core/terrain-region-selection.js';
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
// Position retains whole stride-aligned boundary patches. Their projected
// triangles may extend outside a requested rectangle, but never by a full
// stride, and each patch must intersect that rectangle.
export function prepareViewportFaceBounds(faces,region,view,stride){
    if(![1,2,4,8,16,32,64,128,256].includes(stride)||!view||!Array.isArray(faces))return null;
    const columns=region.columns,rows=region.rows;
    const visible=prepareRegionalFaceViewport(faces,columns,rows);
    if(!visible)return null;
    const bounds=visible(faces.map((_,i)=>'face-'+i));
    if(!bounds)return null;
    if(stride===1)return bounds.column_start>=view.column_start&&bounds.column_end<=view.column_end&&
        bounds.row_start>=view.row_start&&bounds.row_end<=view.row_end?{bounds,visible}:null;
    const pairs=new Map();
    for(const f of faces){
        const xs=f.map(n=>n%columns),ys=f.map(n=>Math.floor(n/columns)),x=Math.min(...xs),X=Math.max(...xs),y=Math.min(...ys),Y=Math.max(...ys);
        if(X<=x||Y<=y||X-x>stride||Y-y>stride||x>=view.column_end||X<=view.column_start||
            y>=view.row_end||Y<=view.row_start)return null;
        const a=y*columns+x,b=y*columns+X,c=Y*columns+x,d=Y*columns+X,sorted=[...f].sort((a,b)=>a-b);
        const part=sorted[0]===a&&sorted[2]===d?(sorted[1]===b?1:sorted[1]===c?2:0):0,key=a+'/'+d;
        if(!part||((pairs.get(key)??0)&part))return null;
        pairs.set(key,(pairs.get(key)??0)|part);
    }
    return [...pairs.values()].every(v=>v===3)?{bounds,visible}:null;
}
export function viewportFaceBounds(faces,region,view,stride){
    return prepareViewportFaceBounds(faces,region,view,stride)?.bounds??null;
}
export function viewportResponse(raw,plan,physical,region,wanted){
    if(raw?.format!==1||!digest(plan)||!digest(physical)||raw.plan!==plan||raw.physical!==physical||!digest(raw.source))return null;
    const view=regionalViewportTransform(raw.viewport,region.columns-1,region.rows-1);
    if(!view||JSON.stringify(view)!==JSON.stringify(wanted))return null;
    const surface=raw.model?.observation?.terrain_surface;
    if(surface?.source_sha256!==raw.source||!Array.isArray(raw.faces)||surface.faces!==raw.faces.length||raw.faces.length>1000)return null;
    const stride=surface.stride??raw.detail?.[0];
    if(!viewportFaceBounds(raw.faces,region,view,stride))return null;
    for(const panel of [raw.model?.local,raw.model?.earth]){
        const s=panel?.surface;
        if(s?.source_sha256!==raw.source||!Array.isArray(s.faces)||s.faces.length!==raw.faces.length||
            s.faces.some((f,i)=>f?.id!=='face-'+i))return null;
    }
    if(!digest(raw.model?.binding?.observation_sha256)||!Array.isArray(raw.detail)||raw.detail.length!==5||
        raw.detail.some(v=>!Number.isInteger(v)||v<0)||raw.detail[0]!==stride)return null;
    const detail=raw.model.terrain_detail;
    if(detail!==undefined&&(detail?.format!==1||detail.plan_sha256!==plan||detail.source_sha256!==raw.source||
        detail.dataset_sha256!==surface.dataset_sha256||detail.observation_sha256!==raw.model.binding.observation_sha256||
        detail.region?.columns!==region.columns||detail.region?.rows!==region.rows||
        JSON.stringify(detail.viewport)!==JSON.stringify(view)||detail.stride!==raw.detail[0]||
        detail.represented_cells!==raw.detail[3]||detail.total_cells!==raw.detail[4]||detail.faces!==raw.faces.length))return null;
    return raw;
}
export async function fetchViewport(form,wanted,physical,region,signal){
    const url=new URL(form.action,location.href);if(url.origin!==location.origin)throw Error('Viewport origin');
    const body=new FormData(form),plan=body.get('sky_region_plan');
    for(const key of [...body.keys()])if(key.startsWith('veda_evidence_'))body.delete(key);
    body.set('region_viewport',JSON.stringify(wanted));body.set('region_stride','0');body.set('region_physical',physical);
    const response=await fetch(url,{method:'POST',body,signal,credentials:'same-origin',redirect:'error',cache:'no-store',
        headers:{'X-Veda-Viewport':'1','Accept':'application/json'}});
    if(!response.ok||!/^application\/json(?:;|$)/i.test(response.headers.get('Content-Type')??''))throw Error('Viewport response');
    const reader=response.body.getReader(),decoder=new TextDecoder('utf-8',{fatal:true});let text='',bytes=0;
    try {for(;;){const {done,value}=await reader.read();if(done)break;
        bytes+=value.byteLength;if(bytes>4194304)throw Error('Viewport size');text+=decoder.decode(value,{stream:true});}
        text+=decoder.decode();}
    finally {await reader.cancel().catch(()=>{});reader.releaseLock();}
    const value=viewportResponse(JSON.parse(text),plan,physical,region,wanted);
    if(!value)throw Error('Viewport identity');return value;
}

// A face index is local to one display mesh. Retain only the exact native
// triangle (independent of vertex order), never a different coarser face.
export function viewportSelection(key,oldFaces,nextFaces,groups){
    if(typeof key!=='string'||!Array.isArray(groups))return null;
    if(/^face-(0|[1-9][0-9]{0,2})$/.test(key)){
        const signature=f=>Array.isArray(f)&&f.length===3&&new Set(f).size===3&&f.every(n=>Number.isSafeInteger(n)&&n>=0)
            ? [...f].sort((a,b)=>a-b).join(','):null;
        const before=signature(oldFaces?.[Number(key.slice(5))]);if(!before||!Array.isArray(nextFaces))return null;
        const matches=nextFaces.map((f,i)=>signature(f)===before?i:-1).filter(i=>i>=0);
        if(matches.length!==1)return null;key='face-'+matches[0];
    }
    const group=groups.filter(g=>g.key===key);
    if(group.length!==1||!Array.isArray(group[0].members)||!group[0].members.length)return null;
    return group[0].members[0];
}
