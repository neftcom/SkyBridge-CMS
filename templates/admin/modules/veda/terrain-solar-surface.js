// SPDX-License-Identifier: MIT
// Presentation of the exact native cell-centre results on the already
// admitted terrain faces. No interpolation, reprojecting or shadow math.
import {nativeSolarPacket,solarFrameAt,solarCellColor} from './terrain-solar.js';

export function nativeSolarFaceBinding(models){
    const packet=nativeSolarPacket(models),b=packet?.surface_binding,m=models?.native_terrain_metrics;
    if(packet?.state!=='ready'||b?.format!==1||b.source_sha256!==packet.source_sha256||
        models.observation.terrain_surface.stride!==1)return null;
    const {columns,rows,node_indices:nodes,cell_indices:indices}=b,v=packet.viewport;
    const local=models.local.surface,earth=models.earth.surface;
    if(!Number.isSafeInteger(columns)||!Number.isSafeInteger(rows)||columns<2||rows<2||columns>1024||rows>1024||
        v.column_end>=columns||v.row_end>=rows||!Array.isArray(nodes)||!Array.isArray(indices)||
        !Array.isArray(local.vertices)||!Array.isArray(earth.vertices)||!Array.isArray(local.faces)||!Array.isArray(earth.faces)||
        nodes.length!==local.vertices.length||nodes.length!==earth.vertices.length||
        new Set(nodes).size!==nodes.length||nodes.some(n=>!Number.isSafeInteger(n)||n<0||n>=columns*rows)||
        !indices.length||indices.length!==local.faces.length||indices.length!==earth.faces.length||
        indices.length!==models.observation.terrain_surface.faces)return null;
    const width=v.column_end-v.column_start,faces=new Map(),cells=new Map(),parts=new Map();
    for(const [i,f] of local.faces.entries()){
        const other=earth.faces[i],id='face-'+i;
        if(f?.id!==id||other?.id!==id||!['a','b','c'].every(k=>Number.isSafeInteger(f[k])&&f[k]>=0&&f[k]<nodes.length&&f[k]===other[k]))return null;
        const n=[nodes[f.a],nodes[f.b],nodes[f.c]].sort((a,b)=>a-b),sw=n[0],row=Math.floor(sw/columns),column=sw%columns;
        if(row<v.row_start||row>=v.row_end||column<v.column_start||column>=v.column_end)return null;
        const part=n[1]===sw+1&&n[2]===sw+columns+1?1:n[1]===sw+columns&&n[2]===sw+columns+1?2:0;
        const cell=(row-v.row_start)*width+column-v.column_start,c=m.cells[cell];
        if(!part||((parts.get(cell)??0)&part)||indices[i]!==cell||c?.state!=='ok'||c.row!==row||c.column!==column)return null;
        parts.set(cell,(parts.get(cell)??0)|part);
        faces.set(id,cell);if(!cells.has(cell))cells.set(cell,[]);cells.get(cell).push(id);
    }
    if(m.cells.some((c,i)=>(parts.get(i)??0)!==(c.state==='ok'?3:0)))return null;
    return {packet,faces,cells};
}
export function nativeSolarSurfaceColors(binding,epoch,mode){
    if(!binding||!['frames','duration'].includes(mode))return null;
    const {packet,faces}=binding,period=mode==='duration',f=period?packet.duration:solarFrameAt(packet,epoch);
    if(!f)return null;
    return new Map([...faces].map(([id,i])=>{
        const c=f.cells[i],value=period?c.sampled_lit_fraction:c.sampled_direct_factor;
        return [id,solarCellColor(value,period?(value===null?'unknown':'sampled-clear'):c.shadow_state)];
    }));
}

export function attachNativeSolarSurface(root,binding,timeline,panels,plan,signal){
    const toggle=root.querySelector('input[data-solar-surface]'),status=root.querySelector('[data-native-solar-surface-status]');
    if(!toggle||!status||signal.aborted)return null;
    const time=status.querySelector('[data-solar-surface-time]'),mode=root.querySelector('[data-solar-map-mode]'),
        frameLegend=status.querySelector('[data-solar-surface-frame]'),durationLegend=status.querySelector('[data-solar-surface-duration]');
    if(!time||!frameLegend||!durationLegend||!mode||!timeline)return null;
    const targets=[...panels.slice(0,2).filter(a=>!a.analysisOnly),...(plan?[plan]:[])];
    toggle.disabled=!binding||targets.some(a=>typeof a?.setTerrainColors!=='function');
    toggle.checked=!toggle.disabled&&root.dataset.solarSurfaceVisible==='on';
    status.hidden=true;let last=null,active=false;
    const apply=colors=>{
        try{if(targets.every(a=>a.setTerrainColors(colors)))return true;}catch{}
        for(const a of targets)try{a.setTerrainColors(null);}catch{}
        return false;
    };
    const sync=()=>{
        if(signal.aborted)return;
        const epoch=binding?.packet.epochs[timeline.index()],period=mode.value==='duration',
            key=toggle.checked&&!toggle.disabled?(period?'duration':epoch):null;
        if(key!==last){
            const colors=key===null?null:nativeSolarSurfaceColors(binding,epoch,mode.value);
            active=apply(colors)&&colors!==null;last=key;
            if(key!==null&&!active){toggle.checked=false;last=null;}
        }
        status.hidden=!active||!['sphere','ground'].includes(root.dataset.activeView)||panels[1].spatialLayers().terrain!==true;
        if(!status.hidden){
            const p=binding.packet,date=t=>new Date(t*1000).toISOString();
            time.textContent=period?status.dataset.durationLabel+' · '+date(p.start_utc)+' – '+date(p.end_utc_exclusive):
                status.dataset.frameLabel+' · '+date(epoch);
            frameLegend.hidden=period;durationLegend.hidden=!period;
        }
    };
    toggle.addEventListener('change',()=>{root.dataset.solarSurfaceVisible=toggle.checked?'on':'off';sync();},{signal});
    for(const event of ['veda:timeline','veda:solar-map-mode','veda:analysis-view','veda:spatial-presentation'])
        root.addEventListener(event,sync,{signal});
    signal.addEventListener('abort',()=>{toggle.checked=false;toggle.disabled=true;status.hidden=true;},{once:true});
    sync();return {active:()=>active,update:sync};
}
