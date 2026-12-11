// SPDX-License-Identifier: MIT
export async function mountObservationResult(scope=document){
    const root=scope.querySelector('[data-visualizer-workspace]'),template=scope.querySelector('template[data-visualizer-model]'),
        fallback=scope.querySelector('[data-visualizer-fallback]'),status=scope.querySelector('[data-visualizer-status]');
    if(!root||root.dataset.ownerMounted)return;
    root.dataset.ownerMounted='1';
    let state=null,orbit=null,leaving=false,mountVisualizerWorkspace,fetchViewport,viewportSelection;
    function fail(reason='renderer-startup'){
        if(root){
            root.dataset.rendererState='error';root.dataset.rendererError=reason;
            const inline=Boolean(fallback&&root.contains(fallback));
            root.hidden=Boolean(fallback)&&!inline;
            if(inline){
                for(const panel of root.querySelectorAll('[data-view-panel]'))panel.hidden=panel.dataset.viewPanel!=='sphere';
                const earth=root.querySelector('[data-spatial-panel="earth"]');
                if(earth)earth.hidden=false;
                const field=root.querySelector('.veda-camera-field'),position=root.querySelector('[data-observer-position]');
                if(field&&position)field.append(position);
            }
            const terrain=root.querySelector('[data-result-panel="terrain"]'),holder=scope.querySelector('[data-veda-terrain-fallback]');
            const section=root.querySelector('[data-view-panel="terrain"]');
            if(fallback&&holder&&(terrain||section)){
                if(section)holder.append(...section.childNodes);
                if(terrain)holder.append(...terrain.childNodes);
                holder.hidden=false;
            }
        }
        if(fallback){fallback.hidden=false;fallback.open=true;}
        if(status){status.hidden=false;status.dataset.rendererError=reason;status.textContent=status.dataset.failure;}
    }
    async function recover(model,error,reason='renderer-startup'){
        if(leaving)return;
        fail(reason);
        if(model&&root.hasAttribute('data-site-sky')&&root.contains(fallback)){
            try{
                const {mountOrbitSphere,sphereFailure}=await import('./orbit-sphere.js');
                if(leaving)return;
                const field=root.querySelector('.veda-camera-field'),host=root.querySelector('[data-renderer="cesium"]');
                orbit=mountOrbitSphere(root,host,model,root.querySelector('[data-view-tab="sphere"]').getAttribute('aria-label'));
                field.after(fallback);
                root.dataset.rendererState='orbit';
                root.dataset.rendererError=status.dataset.rendererError=reason==='asset-import'?reason:sphereFailure(error);
                status.textContent=status.dataset.orbit;
            }catch{orbit?.dispose();fail();}
        }
    }
    const dispose=()=>{leaving=true;state?.dispose();orbit?.dispose();window.removeEventListener('pagehide',hide);};
    const hide=event=>{if(!event.persisted)dispose();};
    window.addEventListener('pagehide',hide);
    root.addEventListener('veda:dispose',dispose,{once:true});
    async function updateViewport(request){
        const {form,view,region,button,orbit,context,signal,stillCurrent}=request;
        const response=await fetchViewport(form,view,button.dataset.viewportPhysical,region,signal);
        if(leaving||!stillCurrent())return;
        const current=state;if(!current)return;
        const selection=viewportSelection(current.selection?.key,JSON.parse(button.dataset.regionCameraFit),
            response.faces,response.model.binding.groups);
        const epoch=current.models.timeline?.frames[current.timeline?.index()]?.epoch;
        const presentation=current.presentation?.snapshot()??null;
        const pose=current.adapters.cesium.cameraPose?.()??null;
        current.dispose();state=null;
        button.dataset.sourceSha256=response.source;button.dataset.regionCameraFit=JSON.stringify(response.faces);
        form.elements.namedItem('region_viewport').value=JSON.stringify(response.viewport);
        form.elements.namedItem('region_stride').value='0';
        form.elements.namedItem('region_camera_state').value=orbit?JSON.stringify({context,orbit}):'';
        form.elements.namedItem('region_spec').dispatchEvent(new Event('input'));
        for(const node of form.querySelectorAll('[data-viewport-detail]'))node.textContent=String(response.detail[Number(node.dataset.viewportDetail)]);
        try {
            const next=await mountVisualizerWorkspace(root,response.model,{onViewport:updateViewport,presentation});
            if(leaving){next.dispose();return;}state=next;
            if(pose)next.adapters.cesium.restoreCameraPose?.(pose);
            const panel=selection?next.panels[selection.panel]:null;
            if(panel)next.controller.select(selection.panel,{observation_sha256:response.model.binding.observation_sha256,
                scene_sha256:panel.scene_sha256,selected:selection.object_id});
            const frame=response.model.timeline?.frames.findIndex(f=>f.epoch===epoch)??-1;
            if(frame>=0&&frame!==next.timeline?.index())next.timeline?.setFrame(frame);
        }catch(error){await recover(response.model,error);}
    }
    if(root&&template&&status&&fallback){
        // Loading the dependency graph inside the guarded path also catches
        // missing, outdated or invalid JS modules before renderer initialization.
        try{
            const [workspace,transport]=await Promise.all([import('./workspace.js'),import('./viewport-transport.js')]);
            mountVisualizerWorkspace=workspace.mountVisualizerWorkspace;
            ({fetchViewport,viewportSelection}=transport);
            if(typeof mountVisualizerWorkspace!=='function'||typeof fetchViewport!=='function'||typeof viewportSelection!=='function')
                throw Error('Workspace asset contract');
        }catch(error){
            let model;
            try{model=JSON.parse(template.content.textContent);}catch{}
            await recover(model,error,'asset-import');return;
        }
        if(!leaving&&mountVisualizerWorkspace!==null){
            let model;
            try{
                model=JSON.parse(template.content.textContent);template.remove();
                state=await mountVisualizerWorkspace(root,model,{onViewport:updateViewport});
                if(leaving)state.dispose();
                else {status.hidden=true;fallback.open=false;fallback.hidden=true;}
            }catch(error){
                await recover(model,error);
            }
        }
    }else fail('markup-missing');
}
await mountObservationResult();
