// SPDX-License-Identifier: MIT
import de from './vendor-i18n/echarts-de.js';
import fr from './vendor-i18n/echarts-fr.js';
import it from './vendor-i18n/echarts-it.js';
import ru from './vendor-i18n/echarts-ru.js';
import be from './vendor-i18n/echarts-be.js';
import sa from './vendor-i18n/echarts-sa.js';
const dictionaries={de,fr,it,ru,be,sa};
export function vedaLocale(value){
    const lang=typeof value==='string'?value.toLowerCase().split(/[-_]/,1)[0]:'';
    return (lang==='en'||Object.hasOwn(dictionaries,lang))?lang:'en';
}
export function vedaChartLocale(E,value){
    const lang=vedaLocale(value);
    if(lang==='en')return 'EN';
    const name='CMS-'+lang.toUpperCase();
    E.registerLocale(name,dictionaries[lang]);
    return name;
}
