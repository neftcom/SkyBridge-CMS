// SPDX-License-Identifier: MIT
// Clock display never modifies the admitted UTC timeline or section epoch.
// Reuse the formatter for the current locale and exact time zone. The
// active device zone is still resolved on each device-clock request.
export function createObservationTimeFormatter(locale='en'){
    let lastZone=null,formatter=null;
    return (epoch,mode,zone,deviceZone=undefined)=>{
        const instant=new Date(epoch*1000);
        if(!Number.isFinite(instant.getTime()))return '';
        if(mode!=='observer'&&mode!=='device')return instant.toISOString();
        try{
            const timeZone=mode==='observer'?zone:deviceZone??Intl.DateTimeFormat().resolvedOptions().timeZone;
            if(typeof timeZone!=='string'||!timeZone)return instant.toISOString();
            if(lastZone!==timeZone){
                lastZone=timeZone;formatter=null;
                formatter=new Intl.DateTimeFormat(locale,{timeZone,year:'numeric',month:'2-digit',day:'2-digit',
                    hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'shortOffset'});
            }
            return formatter?formatter.format(instant)+' · '+timeZone:instant.toISOString();
        }catch{return instant.toISOString();}
    };
}
export function observationTimeText(epoch,mode,zone,locale='en',deviceZone=undefined){
    return createObservationTimeFormatter(locale)(epoch,mode,zone,deviceZone);
}
export function observationInitialFrame(frames,now=Math.floor(Date.now()/1000)){
    if(!Array.isArray(frames)||!frames.length||!Number.isFinite(now)||
        now<frames[0].epoch||now>frames.at(-1).epoch)return 0;
    let best=0;
    for(let i=1;i<frames.length;i++)if(Math.abs(frames[i].epoch-now)<Math.abs(frames[best].epoch-now))best=i;
    return best;
}
export function observationDayFields(day,minutes,bodyCount){
    if(typeof day!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(day)||day<'1600-01-01'||day>'2400-12-31'||
        !Number.isInteger(bodyCount)||bodyCount<1||bodyCount>10)return null;
    const instant=new Date(day+'T00:00:00Z');
    if(!Number.isFinite(instant.getTime())||instant.toISOString().slice(0,10)!==day)return null;
    const steps=['10','15','30','60'];
    const first=steps.indexOf(minutes);
    const step=steps.slice(Math.max(0,first)).find(m=>(Math.ceil(86399/(Number(m)*60))+1)*bodyCount<=512);
    return step?{start:day+'T00:00',hours:'24',minutes:step}:null;
}
export function attachObservationTime(root,models,clock,locale,signal,stop){
    const scope=root.closest('[data-veda-observer]'),form=scope?.querySelector('form[data-veda-location]'),
        mode=form?.querySelector('[data-veda-clock-mode]'),zone=form?.querySelector('[data-veda-clock-zone]'),
        date=root.querySelector('[data-sky-date]'),today=root.querySelector('[data-sky-today]');
    let epoch=null,submitting=false;
    const formatTime=createObservationTimeFormatter(locale);
    const update=value=>{
        epoch=value;
        const text=formatTime(epoch,mode?.value,zone?.value),title=new Date(epoch*1000).toISOString();
        if(clock.textContent!==text)clock.textContent=text;
        if(clock.title!==title)clock.title=title;
    };
    for(const field of [mode,zone])field?.addEventListener('change',()=>{if(epoch!==null)update(epoch);},{signal});
    if(date&&today&&form){
        const start=form.elements.namedItem('sky_start'),hours=form.elements.namedItem('sky_hours'),
            minutes=form.elements.namedItem('sky_minutes');
        if(start&&hours&&minutes){
            const original=new Date(models.timeline.frames[0].epoch*1000).toISOString().slice(0,10);
            date.value=original;
            const submit=()=>{
                if(signal.aborted||submitting)return;
                const count=form.querySelectorAll('input[name="sky_bodies[]"]:checked').length;
                const fields=observationDayFields(date.value,minutes.value,count);
                if(!fields){date.value=original;return;}
                for(const [field,value] of [[start,fields.start],[hours,fields.hours],[minutes,fields.minutes]]){
                    field.value=value;field.dispatchEvent(new Event('change',{bubbles:true}));
                }
                stop();
                if(form.reportValidity()){submitting=true;form.requestSubmit();}
            };
            date.addEventListener('change',submit,{signal});
            today.addEventListener('click',()=>{date.value=new Date().toISOString().slice(0,10);submit();},{signal});
        }
    }
    return {update,initial:()=>date?observationInitialFrame(models.timeline.frames):0};
}
