// SPDX-License-Identifier: MIT
// Only selectors of already admitted numerical rows. The site controller
// recomputes the receipt and selected projection; JS sends no result values.
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const kinds=['metrics','solar-frame','solar-duration','section'];
export function evidenceRows(raw,count){
    if(typeof raw!=='string'||raw.length>160||!raw.trim()||!Number.isSafeInteger(count)||count<1||count>256)return null;
    const set=new Set();
    for(const part of raw.split(',')){
        if(!/^\s*[1-9][0-9]{0,2}\s*$/.test(part))return null;
        const i=Number(part);if(i>count||set.has(i)||set.size>=32)return null;set.add(i);
    }
    return [...set].sort((a,b)=>a-b);
}
export function terrainEvidenceChoices(models){
    const p=models?.terrain_evidence,obs=models?.binding?.observation_sha256,metric=models?.native_terrain_metrics,
        solar=models?.native_terrain_solar,section=models?.section_solar_timeline;
    if(p?.format!==1||!digest(obs)||p.observation_sha256!==obs||!Array.isArray(p.choices)||!p.choices.length||p.choices.length>1026)return [];
    const seen=new Set(),out=[];
    for(const c of p.choices){
        if(!c||!kinds.includes(c.kind)||!digest(c.selection_sha256)||!digest(c.result_sha256)||
            !digest(c.plan_sha256)||!digest(c.dataset_sha256)||c.observation_sha256!==obs||
            !Number.isSafeInteger(c.count)||c.count<1||c.count>256)return [];
        const timed=['solar-frame','section'].includes(c.kind);
        if(timed?!Number.isSafeInteger(c.epoch):c.epoch!==null)return [];
        if(timed&&!models.timeline?.frames?.some(f=>f.epoch===c.epoch))return [];
        const source=c.kind==='section'?section:c.kind==='metrics'?metric:solar;
        const result=c.kind==='metrics'?metric:c.kind==='solar-duration'?source?.duration:source?.frames?.find(f=>f.epoch===c.epoch);
        const count=c.kind==='section'?source?.points?.length:metric?.cells?.length;
        if(!source||!result||(c.kind!=='metrics'&&source.state!=='ready')||
            source.plan_sha256!==c.plan_sha256||source.dataset_sha256!==c.dataset_sha256||
            (c.kind!=='metrics'&&source.observation_sha256!==obs)||
            result.result_sha256!==c.result_sha256||count!==c.count||
            (c.kind==='section'?result.rows?.length!==count:c.kind!=='metrics'&&result.cells?.length!==count))return [];
        const key=c.kind+'/'+(c.epoch??'');
        if(seen.has(key))return [];seen.add(key);out.push(c);
    }
    return out;
}
export function terrainEvidenceCellIndex(metrics,key){
    if(!Array.isArray(metrics?.cells)||typeof key!=='string'||!/^(0|[1-9][0-9]{0,3})\/(0|[1-9][0-9]{0,3})$/.test(key))return null;
    const [row,column]=key.split('/').map(Number);
    const i=metrics.cells.findIndex(c=>c.row===row&&c.column===column);
    return i<0?null:i+1;
}
export function attachTerrainEvidence(root,models,timeline,link,signal){
    const host=root.querySelector('[data-terrain-evidence]'),scope=root.closest('[data-veda-observer]'),
        form=scope?.querySelector('#veda-observer-form');
    if(!host||!form||signal.aborted||!timeline)return null;
    const kind=host.querySelector('[data-evidence-kind]'),epoch=host.querySelector('[data-evidence-epoch]'),
        expected=host.querySelector('[data-evidence-expected]'),rows=host.querySelector('[data-evidence-rows]'),
        status=host.querySelector('[data-evidence-status]'),context=host.querySelector('[data-evidence-context]'),
        add=host.querySelector('[data-evidence-add]'),submit=host.querySelector('[data-evidence-submit]');
    if(!kind||!epoch||!expected||!rows||!status||!context||!add||!submit)return null;
    const choices=terrainEvidenceChoices(models),metrics=models.native_terrain_metrics;
    let picked=null,stale=false,closed=false;
    const physical=()=>JSON.stringify([...new FormData(form)].filter(([k])=>!k.startsWith('veda_evidence_')&&
        !['region_viewport','region_stride','region_camera_state','region_camera_auto','sky_section_time'].includes(k)));
    const initial=physical();
    const current=()=>choices.find(c=>c.kind===kind.value&&
        (c.epoch===null||c.epoch===models.timeline.frames[timeline.index()]?.epoch))??null;
    const active=()=>['sphere','ground','gradients','solar','terrain'].includes(root.dataset.activeView);
    const preferred=()=>root.dataset.activeView==='terrain'?'section':root.dataset.activeView==='solar'?
        (root.dataset.solarMapMode==='duration'?'solar-duration':'solar-frame'):'metrics';
    const setKind=value=>{
        if(kind.value===value)return;
        kind.value=value;rows.value='';picked=null;
    };
    const sync=()=>{
        if(signal.aborted||closed)return;
        stale||=physical()!==initial;
        const valid=choices.filter(c=>c.epoch===null||c.epoch===models.timeline.frames[timeline.index()]?.epoch);
        for(const option of kind.options)option.disabled=!valid.some(c=>c.kind===option.value);
        if(!valid.some(c=>c.kind===kind.value)&&valid.length)setKind(valid.find(c=>c.kind===preferred())?.kind??valid[0].kind);
        const c=current();host.hidden=!active()||!choices.length;kind.disabled=stale||!valid.length;
        epoch.value=c?.epoch===null||!c?'':String(c.epoch);
        expected.value=c&&!stale?c.selection_sha256:'';
        context.textContent=c?(c.epoch===null?'':new Date(c.epoch*1000).toISOString()+' · ')+
            '# 1–'+c.count+' · SHA-256 '+c.result_sha256:'';
        const chosen=c?evidenceRows(rows.value,c.count):null;
        const ready=!!c&&!stale&&!host.hidden;
        rows.disabled=!ready;submit.disabled=!ready||!chosen;
        add.disabled=!ready||!Number.isInteger(picked)||picked<1||picked>c.count||
            (rows.value.trim()!==''&&(!chosen||chosen.length>=32||chosen.includes(picked)));
        status.textContent=stale||!c||rows.value.trim()!==''&&!chosen?host.dataset.unavailable:'';
    };
    const choose=(value,index)=>{
        if(!host.open||stale||!Number.isSafeInteger(index)||index<1)return;
        if(!choices.some(c=>c.kind===value))return;
        setKind(value);picked=index;sync();
    };
    const preferredKind=choices.find(c=>c.kind===preferred())?.kind??choices[0]?.kind;
    if(preferredKind)kind.value=preferredKind;
    kind.addEventListener('change',()=>{rows.value='';picked=null;sync();},{signal});
    rows.addEventListener('input',sync,{signal});
    add.addEventListener('click',()=>{
        const c=current(),previous=rows.value.trim()===''?[]:evidenceRows(rows.value,c?.count);
        if(!previous||add.disabled)return;
        rows.value=[...previous,picked].sort((a,b)=>a-b).join(',');sync();
    },{signal});
    root.addEventListener('click',e=>{
        const target=e.target.closest?.('[data-native-solar-cell],[data-gradient-cell],[data-section-sample],[data-solar-cell-rows] tr,[data-native-metrics-rows] tr,[data-section-shadow-rows] tr');
        if(!target)return;
        if(target.dataset.nativeSolarCell)choose(root.dataset.solarMapMode==='duration'?'solar-duration':'solar-frame',terrainEvidenceCellIndex(metrics,target.dataset.nativeSolarCell));
        else if(target.dataset.gradientCell)choose('metrics',terrainEvidenceCellIndex(metrics,target.dataset.gradientCell));
        else if(/^section-point-[0-9]+$/.test(target.dataset.sectionSample??''))choose('section',Number(target.dataset.sectionSample.slice(14))+1);
        else if(target.parentNode?.hasAttribute('data-section-shadow-rows'))choose('section',[...target.parentNode.children].indexOf(target)+1);
        else if(target.parentNode?.hasAttribute('data-native-metrics-rows'))choose('metrics',[...target.parentNode.children].indexOf(target)+1);
        else if(target.parentNode?.hasAttribute('data-solar-cell-rows'))choose(root.dataset.solarMapMode==='duration'?'solar-duration':'solar-frame',[...target.parentNode.children].indexOf(target)+1);
    },{signal});
    root.addEventListener('veda:selection',()=>{
        if(!host.open||!link)return;
        const i=link.faces.get(link.selected());
        if(Number.isSafeInteger(i)&&i>=0&&kind.value!=='section'){picked=i+1;sync();}
    },{signal});
    for(const event of ['veda:timeline','veda:analysis-view','veda:solar-map-mode'])root.addEventListener(event,sync,{signal});
    host.addEventListener('toggle',sync,{signal});
    for(const event of ['input','change'])form.addEventListener(event,e=>{
        if(e.target.name==='sky_section_time')stale=true;sync();
    },{signal});
    form.addEventListener('submit',e=>{
        if(e.submitter===submit){sync();if(submit.disabled)e.preventDefault();}
    },{signal});
    // A previous preview is bound to the exact result. A viewport remount
    // must not silently turn its confirmation into a different selection.
    const preview=scope.querySelector('[data-veda-evidence-preview]'),confirm=preview?.querySelector('input[name="veda_evidence_confirm"]'),
        save=preview?.querySelector('button[value="save"]');
    if(confirm&&save)try{
        const input=JSON.parse(confirm.value);
        if(!choices.some(c=>c.selection_sha256===input.expected))save.disabled=true;
        const invalidate=()=>{if(stale||physical()!==initial)save.disabled=true;};
        for(const event of ['input','change'])form.addEventListener(event,invalidate,{signal});
    }catch{save.disabled=true;}
    signal.addEventListener('abort',()=>{closed=true;host.hidden=true;expected.value='';submit.disabled=add.disabled=true;},{once:true});
    sync();return {sync};
}
