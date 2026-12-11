// SPDX-License-Identifier: MIT
// One position button follows the active view. Analytical magnification is
// independent of the Earth camera and of the physical observation.
export function attachDiagramControls(root,terrainPlan,signal){
    const dock=root.querySelector('[data-diagram-controls]');
    if(!dock)return;
    const slider=dock.querySelector('[data-diagram-zoom]');
    const gps=root.querySelector('[data-observer-position]');
    const cameraField=gps?.parentElement;
    const body=dock.parentElement;
    const levels=new Map();
    const scales=[1,1.25,1.5,2,3,4];
    const plot=()=>{
        const panel=root.querySelector('[data-view-panel]:not([hidden])');
        return [...panel?.querySelectorAll('[data-diagram-scroll],[data-gradient-scroll],[data-solar-map-scroll],[data-visualizer-canvas]')??[]]
            .find(node=>node.clientWidth>0&&node.querySelector('svg'));
    };
    const sync=()=>{
        const view=root.dataset.activeView;
        dock.hidden=view==='sphere';
        if(gps){
            const parent=dock.hidden?cameraField:dock;
            if(gps.parentElement!==parent)parent.prepend(gps);
        }
        if(dock.hidden){
            if(dock.parentElement!==body)body.append(dock);
            return;
        }
        const level=view==='ground'?(terrainPlan?.view().zoom??0):(levels.get(view)??0);
        const area=plot();
        if(area)area.dataset.diagramLevel=String(level);
        const anchor=view==='ground'?root.querySelector('[data-terrain-plan-svg]'):area;
        if(anchor&&anchor.nextElementSibling!==dock)anchor.after(dock);
        else if(!anchor&&dock.parentElement!==body)body.append(dock);
        slider.value=String(level);
        slider.disabled=view==='ground'?!terrainPlan:!area;
        const factor=view==='ground'?1.5**level:scales[level];
        slider.setAttribute('aria-valuetext',Math.round(factor*100)+'%');
    };
    slider.addEventListener('input',()=>{
        const level=Number(slider.value),view=root.dataset.activeView;
        if(view==='ground')terrainPlan?.setZoom(level);
        else levels.set(view,level);
        sync();
    },{signal});
    root.addEventListener('veda:analysis-view',sync,{signal});
    root.addEventListener('veda:terrain-plan-view',sync,{signal});
    root.addEventListener('toggle',event=>{
        if(event.target.matches('[data-section-profile]'))sync();
    },{capture:true,signal});
    signal.addEventListener('abort',()=>{
        if(gps&&gps.parentElement===dock)cameraField.prepend(gps);
        for(const area of root.querySelectorAll('[data-diagram-level]'))delete area.dataset.diagramLevel;
        body.append(dock);dock.hidden=true;
    },{once:true});
    sync();
}
