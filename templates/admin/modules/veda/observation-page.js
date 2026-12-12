// SPDX-License-Identifier: MIT
// Keep one visible observation stage while the server validates and recalculates.
export function attachObservationPage(doc){
    const menuSelector='[data-display-menu],[data-map-menu],[data-astrology-methods],[data-veda-observer-settings]';
    doc.addEventListener('toggle',event=>{
        const opened=event.target;
        const tools=opened.closest?.('[data-scene-tools]');
        if(!tools||!opened.open||!opened.matches(menuSelector))return;
        for(const menu of tools.querySelectorAll(menuSelector))if(menu!==opened)menu.open=false;
    },true);
    doc.addEventListener('keydown',event=>{
        if(event.defaultPrevented||event.key!=='Escape')return;
        const menu=event.target.closest?.(menuSelector);
        if(!menu?.open||!menu.closest('[data-scene-tools]'))return;
        event.preventDefault();menu.open=false;menu.querySelector('summary').focus();
    });
    doc.addEventListener('formdata',event=>{
        if(!event.target.matches('form[data-astro-method]'))return;
        const observer=doc.querySelector('form[data-veda-location]');
        if(!observer)return;
        // A failed WebGL startup can leave an inactive native clock in the
        // markup. Transfer the time from the actual displayed timeline.
        const workspace=doc.querySelector('[data-visualizer-workspace]');
        const clock=workspace?.dataset.rendererState==='ready'?workspace.querySelector('[data-sky-clock]'):
            doc.querySelector('[data-visualizer-fallback] [data-time-label]');
        const utc=clock?.title;
        event.formData.set('local_time',utc?utc.slice(0,19):observer.elements.sky_start.value);
        for(const key of ['latitude','longitude'])event.formData.set(key,observer.elements['sky_'+key].value);
    },true);
    let active=null;
    const cancel=()=>{
        const pending=active;
        active=null;
        pending?.abort();
    };
    window.addEventListener('pagehide',cancel);
    doc.addEventListener('input',event=>{
        if(event.target.form?.matches('[data-veda-location]'))cancel();
    });
    doc.addEventListener('submit',event=>{
        const form=event.target;
        const layout=form.closest('[data-veda-inline-observation]');
        if(event.defaultPrevented||!layout||!form.matches('[data-veda-location]')||
            form.method!=='post'||event.submitter?.name)return;
        const url=new URL(form.action,doc.baseURI);
        if(url.origin!==location.origin)return;
        event.preventDefault();
        cancel();
        const stage=layout.querySelector('[data-observer-stage]');
        const xhr=new XMLHttpRequest();
        active=xhr;
        const fail=()=>{
            if(active!==xhr)return;
            active=null;
            const status=stage.querySelector('[data-observer-progress]');
            if(status){status.hidden=false;status.textContent=form.dataset.requestFailed;}
            layout.querySelector('[data-veda-observer-settings]').open=true;
        };
        xhr.open('POST',url);
        xhr.responseType='document';
        xhr.onerror=xhr.ontimeout=fail;
        xhr.onload=async()=>{
            if(active!==xhr)return;
            try{
                const response=xhr.response;
                const next=response?.querySelector('[data-veda-inline-observation]');
                const nextStage=next?.querySelector('[data-observer-stage]');
                const nextForm=next?.querySelector('form[data-veda-location]');
                if(xhr.responseURL!==url.href||!nextForm||!nextStage||
                    (xhr.status!==200&&!next.querySelector('[data-observer-error]'))){fail();return;}
                for(const script of next.querySelectorAll('script'))script.remove();
                const visualizer=await import('../../assets/core/visualizer.js');
                const regional=await import('../../assets/core/terrain-region-selection.js');
                if(active!==xhr||!layout.isConnected)return;
                const sceneSelector='[data-visualizer-workspace],[data-observer-location-view]';
                const previous=stage.querySelector(sceneSelector);
                const replacement=nextStage.querySelector(sceneSelector);
                if(previous&&replacement){
                    for(const key of ['activeView','resultHistory','savedPlaneAzimuth','cameraHeight','orbitYaw','orbitPitch','orbitZoom']){
                        if(previous.dataset[key])replacement.dataset[key]=previous.dataset[key];
                    }
                    const zooms=new Map([...previous.querySelectorAll('[data-view-tab][data-view-zoom]')]
                        .map(tab=>[tab.dataset.viewTab,tab.dataset.viewZoom]));
                    for(const tab of replacement.querySelectorAll('[data-view-tab]')){
                        const level=zooms.get(tab.dataset.viewTab);
                        if(/^[0-5]$/.test(level))tab.dataset.viewZoom=level;
                    }
                }
                for(const old of stage.querySelectorAll('[data-observer-location-view],[data-visualizer-workspace]'))
                    old.dispatchEvent(new Event('veda:dispose'));
                // Import templates as well as their inert DocumentFragments into the active document.
                const fresh=doc.importNode(next,true);
                const incoming=fresh.querySelector('[data-observer-stage]');
                stage.replaceChildren(...incoming.childNodes);
                incoming.replaceWith(stage);
                layout.replaceWith(fresh);
                active=null;
                const form=fresh.querySelector('form[data-veda-location]');
                form.dispatchEvent(new CustomEvent('veda:form-loaded',{bubbles:true}));
                const root=stage.querySelector('[data-visualizer-workspace]');
                try{
                    visualizer.attachVisualizerDocument(fresh);
                    regional.attachRegionalSection(fresh);
                    if(root){
                        const build=root.dataset.workspaceBuild;
                        if(!/^\d+$/.test(build))throw Error('Missing workspace build');
                        const owner=await import('./owner.js?build='+build);
                        await owner.mountObservationResult(stage);
                    }
                }catch{
                    if(!fresh.isConnected)return;
                    if(root){root.dataset.rendererState='error';root.dataset.rendererError='asset-import';}
                    const status=stage.querySelector('[data-visualizer-status]');
                    if(status){status.hidden=false;status.textContent=status.dataset.failure;status.dataset.rendererError='asset-import';}
                    else {
                        const progress=stage.querySelector('[data-observer-progress]');
                        if(progress){progress.hidden=false;progress.textContent=form.dataset.requestFailed;}
                    }
                }
            }catch{if(active===xhr)fail();}
        };
        xhr.send(new FormData(form));
    });
}
