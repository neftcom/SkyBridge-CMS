// SPDX-License-Identifier: MIT
// Native language resources are separate from CMS positional dictionaries.
// Tests literal data, language choice and registerLocale wiring, not browser UI.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {join} from 'node:path';
import vm from 'node:vm';
const root=fileURLToPath(new URL('../',import.meta.url));
const read=p=>readFileSync(join(root,p),'utf8');
const lang=['en','ru','be','de','fr','it'];
for(const engine of ['jodit','suneditor']){
    const dir='templates/admin/assets/wysiwyg/vendor-i18n/'+engine+'/';
    assert.ok(read(dir+'LICENSE.txt').includes('Permission is hereby granted'));
    for(const l of lang){
        const c=vm.createContext(Object.create(null));
        new vm.Script(read(dir+l+'.js'),{filename:engine+'/'+l+'.js'}).runInContext(c,{timeout:1000});
        const data=c.CMS_EDITOR_VENDOR_LOCALE;
        assert.ok(data&&Object.keys(data).length>0,engine+'/'+l);
        assert.ok(Object.values(data).every(v=>typeof v==='string'&&v.length>0),engine+'/'+l);
        if(engine==='suneditor')assert.equal(data.code,l);
        if(l==='be')assert.ok(engine==='jodit'?data.Bold:data.bold);
    }
}
const dir='templates/admin/modules/veda/';
const load=async file=>import('data:text/javascript;base64,'+Buffer.from(read(file)).toString('base64'));
// Substitute only the local static dictionary imports with data URLs so this
// fixture is independent of the site's Node package/module classification.
let source=read(dir+'vendor-locale.js');
source=source.replace(/from '(\.\/vendor-i18n\/[^']+)'/g,(_,p)=>
    "from 'data:text/javascript;base64,"+Buffer.from(read(dir+p.slice(2))).toString('base64')+"'");
const api=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
assert.equal(api.vedaLocale('de-DE'),'de');assert.equal(api.vedaLocale('be_BY'),'be');
assert.equal(api.vedaLocale('unknown'),'en');assert.equal(api.vedaLocale('../ru'),'en');
const registered=new Map();
const E={registerLocale:(k,v)=>registered.set(k,v)};
assert.equal(api.vedaLocale('sa-Deva'),'sa');
for(const l of [...lang,'sa']){
    const locale=api.vedaChartLocale(E,l);
    assert.equal(locale,l==='en'?'EN':'CMS-'+l.toUpperCase());
    if(l!=='en'){
        const data=registered.get(locale);
        assert.equal(data.time.month.length,12);assert.equal(data.time.dayOfWeek.length,7);
        assert.ok(data.legend.selector.all&&data.toolbox.restore.title);
    }
}
assert.equal(registered.size,6);
const frame=read('templates/admin/assets/wysiwyg/alternate-frame.js');
assert.ok(frame.includes('event.origin!==origin')&&frame.includes('languages.has(requestedLanguage)'));
assert.ok(frame.includes('i18n:{[language]:locale}')&&frame.includes('lang:locale'));
// The admitted workspace graph is deliberately imported inside the
// existing guarded startup path so a missing module falls back safely.
const owner=read(dir+'owner.js');
assert.ok(/try\s*\{\s*const \[workspace,transport\]=await Promise\.all\(\[import\('\.\/workspace\.js'\),import\('\.\/viewport-transport\.js'\)\]\)/.test(owner));
assert.ok(read(dir+'workspace.js').includes('vedaChartLocale(E,lang)'));
console.log('VENDOR_LOCALE_CONTRACT=PASS');
