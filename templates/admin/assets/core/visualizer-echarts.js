// SPDX-License-Identifier: MIT
import {validId,validDigest,selectionState} from './visualizer.js';
export function visualizerECharts(E,host,model,onSelect=()=>{},locale='EN',numberLocale='en'){
    if(E.version!=='6.1.0'||model?.format!==1||!['line','scatter'].includes(model.kind)||!validDigest(model.scene_sha256)||!validDigest(model.dataset_sha256)) throw new Error('Invalid chart model');
    const known=new Map();let total=0;
    const series=model.series.map((s,i)=>{
        if(!/^#[a-f0-9]{6}$/i.test(s.color)) throw new Error('Invalid chart color');
        total+=s.points.length;if(total>850)throw new Error('Chart budget');
        return {type:model.kind,name:s.label,connectNulls:false,showSymbol:true,itemStyle:{color:s.color},lineStyle:{color:s.color},
            data:s.points.map((p,j)=>{
                if(p.object_id===null)return [p.x===null?null:Number(p.x),null];
                if(!validId(p.object_id)||known.has(p.object_id)||p.x===null||p.y===null||!Number.isFinite(Number(p.x))||!Number.isFinite(Number(p.y)))throw new Error('Invalid chart point');
                known.set(p.object_id,[i,j]);return {id:p.object_id,value:[Number(p.x),Number(p.y)]};
            })};
    });
    const numberFormat=new Intl.NumberFormat(numberLocale,{maximumFractionDigits:6});
    const axis=b=>({type:'value',min:Number(b.min),max:Number(b.max),axisLabel:{formatter:v=>numberFormat.format(v)}});
    const chart=E.init(host,null,{renderer:'canvas',locale});
    chart.setOption({animation:false,title:{text:model.title},tooltip:{show:false},xAxis:{...axis(model.x_bounds),name:model.x_label},yAxis:axis(model.y_bounds),
        dataZoom:[{type:'inside',xAxisIndex:0}],series});
    chart.on('click',e=>{const id=e.data?.id,where=known.get(id);if(where&&where[0]===e.seriesIndex&&where[1]===e.dataIndex)onSelect({scene_sha256:model.scene_sha256,object_id:id});});
    // Time marks depend only on their exact ordered x coordinates. Selection
    // remains independent, including different objects at the same epoch.
    let marked=null;
    const selection=selectionState(model.scene_sha256,new Set(known.keys()),(old,next)=>{
        for(const [id,type] of [[old,'downplay'],[next,'highlight']]){
            const where=known.get(id);if(where)chart.dispatchAction({type,seriesIndex:where[0],dataIndex:where[1]},{silent:true});
        }
    },(old,next)=>{
        const values=[...new Set([...next].map(id=>{const [i,j]=known.get(id);return series[i].data[j].value[0];}))];
        if(marked&&marked.length===values.length&&values.every((v,i)=>Object.is(v,marked[i])))return;
        chart.setOption({series:[{markLine:{silent:true,animation:false,symbol:'none',label:{show:false},
            lineStyle:{color:'#64748b',width:2},data:values.map(xAxis=>({xAxis}))}}]});
        marked=values;
    });
    return {...selection,project(id){const where=known.get(id);if(!where)return null;return chart.convertToPixel({seriesIndex:where[0]},series[where[0]].data[where[1]].value);},
        resize(){chart.resize();},dispose(){selection.endSelection();chart.dispose();}};
}
