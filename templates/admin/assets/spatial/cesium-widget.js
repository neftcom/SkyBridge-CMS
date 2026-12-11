// SPDX-License-Identifier: MIT
export function createGlobeWidget(C,host,widgetOptions){
    const existing=new Set(host.children);
    try{return new C.CesiumWidget(host,widgetOptions);}
    catch(error){
        // Some mobile browsers expose WebGL2 but cannot create that context.
        // Retry only the vendor's failed context request, using its WebGL1 path.
        if(!/webgl.*initialization failed/i.test(String(error?.message)))throw error;
        for(const child of [...host.children])if(!existing.has(child))child.remove();
        return new C.CesiumWidget(host,{...widgetOptions,contextOptions:{
            requestWebgl1:true,webgl:{alpha:true,antialias:false,powerPreference:'default'}}});
    }
}
