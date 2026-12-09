// SPDX-License-Identifier: MIT
import {loadEarthPlaces,earthPlaceName,searchEarthPlaces} from './earth-places.js';
// A city selection is an explicit local form edit, not a calculation or
// network geocoding query. No geographic search text is submitted.
export async function attachPlaceSearch(form,choose,language=document.documentElement.lang){
    const root=form.querySelector('[data-place-search]');
    if(!root||typeof choose!=='function')return;
    const field=root.querySelector('input'),list=root.querySelector('[data-place-results]'),status=root.querySelector('output');
    if(!field||!list||!status)return;
    const places=await loadEarthPlaces();
    if(!places){status.textContent=root.dataset.unavailable;return;}
    field.disabled=false;
    const render=()=>{
        list.replaceChildren();status.textContent='';
        const query=field.value.trim();
        if(query.length<2)return;
        const found=searchEarthPlaces(places,query,language);
        if(!found.length){status.textContent=root.dataset.noMatch;return;}
        for(const p of found){
            const b=document.createElement('button');
            b.type='button';b.dataset.placeId=String(p.id);
            b.textContent=earthPlaceName(p,language)+' · '+p.region;
            b.addEventListener('click',()=>{
                if(!choose(p))return;
                field.value=earthPlaceName(p,language);list.replaceChildren();
                status.textContent=root.dataset.selected+' '+b.textContent;
            });
            list.append(b);
        }
    };
    field.addEventListener('input',render);
    field.addEventListener('keydown',e=>{if(e.key==='Enter')e.preventDefault();});
}
