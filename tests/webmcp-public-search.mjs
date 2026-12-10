import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const source = readFileSync(new URL('../system/core/webmcp/public-search.js', import.meta.url), 'utf8');
const origin = 'https://example.test';
let tools = [], calls = [], payload, status = 200, failure = false;
const searchWire = {ok: true, api_version: 1, operation: 'search.query', operation_version: 1,
    result: {items: [{url: origin + '/item', title: '<script>text</script>', excerpt: 'Public', kind: 'page', private: 'never'}],
        number: 1, pages: 1, total: 1, secret: 'never'}};
const addressesWire = {ok: true, api_version: 1, operation: 'public_addresses.page', operation_version: 1,
    result: {items: [{url: origin + '/item', title: 'Public', modified: 1700000000, child: true, private: 'never'}],
        number: 2, pages: 3, secret: 'never'}};
const fetch = async (url, options) => {
    calls.push({url, options});
    if (failure) throw Error('private error');
    return {ok: status === 200, status, json: async () => payload};
};
async function load({secure=true, framed=false, api='document', protocol='https:', addresses=false, failTool=null}={}) {
    tools = [];
    const registerTool = async t => {if(t.name===failTool) throw Error('unsupported tool');tools.push(t);};
    const window = {isSecureContext: secure}; window.top = framed ? {} : window;
    const document = {documentElement: {lang: 'ru'}, currentScript: {dataset: {label: 'Search RU', searchDescription: 'Search description RU',
        queryDescription: 'Query RU', pageDescription: 'Page RU', ...(addresses ? {addresses:'1',addressesLabel:'Addresses RU',addressesDescription:'Addresses description RU'} : {})}}};
    const navigator = {};
    if (api === 'document') document.modelContext = {registerTool};
    if (api === 'navigator' || api === 'fallback') navigator.modelContext = {registerTool};
    if (api === 'fallback') document.modelContext = {};
    await vm.runInNewContext(source, {window, document, navigator, location: {protocol, origin}, URL, URLSearchParams, AbortSignal, fetch});
}
for (const opts of [{secure:false},{framed:true},{api:'none'},{protocol:'http:'}]) {await load(opts); assert.equal(tools.length, 0);}
for (const api of ['navigator','fallback','document']) {await load({api}); assert.equal(tools.length,1);assert.equal(tools[0].name, 'cms_public_search');}
await load({addresses:true});
assert.equal(tools.length,2);
const [search, addresses] = tools;
assert.equal(search.title, 'Search RU');assert.equal(search.description,'Search description RU');
assert.equal(search.inputSchema.properties.q.description,'Query RU');assert.equal(search.inputSchema.properties.page.description,'Page RU');
assert.equal(addresses.title,'Addresses RU');assert.equal(addresses.description,'Addresses description RU');
for (const tool of tools) {assert.equal(tool.annotations.readOnlyHint, true);assert.equal(tool.annotations.untrustedContentHint, true);}
payload = searchWire;
const result = await search.execute({q: 'a & b', page: 1});
assert.equal(result.items[0].title, '<script>text</script>');
assert.equal(Object.hasOwn(result.items[0], 'private'), false); assert.equal(Object.hasOwn(result, 'secret'), false);
const {url, options} = calls[0]; assert.equal(url.origin, origin); assert.equal(url.pathname, '/api/v1/search');
assert.equal(url.searchParams.get('q'), 'a & b'); assert.equal(url.searchParams.get('size'), '12');
assert.equal(url.searchParams.get('lang'), 'ru'); assert.equal(options.credentials, 'omit');
assert.equal(options.redirect, 'error'); assert.equal(options.method, 'GET'); assert.equal(options.mode, 'same-origin');
for (const input of [{q:'a', token:'secret'},{q:'a',page:0},{q:'x'.repeat(121)},{q:'a\n'},{q:' '},{q:[]},null]) assert.equal((await search.execute(input)).error, 'invalid_argument');
assert.equal(calls.length, 1);
payload = addressesWire;
const catalog = await addresses.execute({page:2});
assert.equal(catalog.items[0].modified,1700000000);assert.equal(catalog.items[0].child,true);
assert.equal(catalog.page,2);assert.equal(catalog.pages,3);
assert.equal(Object.hasOwn(catalog.items[0],'private'),false);assert.equal(Object.hasOwn(catalog,'secret'),false);assert.equal(Object.hasOwn(catalog,'total'),false);
const request = calls.at(-1);assert.equal(request.url.pathname,'/api/v1/addresses');assert.equal(request.url.searchParams.get('number'),'2');
assert.equal(request.url.searchParams.get('size'),'12');assert.equal(request.url.searchParams.get('operation_version'),'1');
assert.equal(request.url.searchParams.get('lang'),'ru');assert.equal(request.options.credentials,'omit');assert.equal(request.options.redirect,'error');
const count = calls.length;
for(const input of [{page:0},{page:1.5},{page:Number.MAX_SAFE_INTEGER+1},{url:'https://other.test'},{operation:'private.write'},{q:'foo'},[],null]) {
    assert.equal((await addresses.execute(input)).error,'invalid_argument');
}
assert.equal(calls.length,count);
for(const [tool,wire,error] of [[search,searchWire,'search_unavailable'],[addresses,addressesWire,'addresses_unavailable']]) {
    const input=tool===search?{q:'x'}:{};
    for(const bad of ['https://other.test/x','https://user:pass@example.test/x','blob:https://example.test/id']) {
        payload=structuredClone(wire);payload.result.items[0].url=bad;
        assert.equal((await tool.execute(input)).error,error);
    }
    for(const mutate of [w=>w.operation='private.write',w=>w.operation_version=2,w=>w.result.number=w.result.pages+1,w=>w.result.items=Array(13).fill(w.result.items[0])]) {
        payload=structuredClone(wire);mutate(payload);assert.equal((await tool.execute(input)).error,error);
    }
    status=429; assert.equal((await tool.execute(input)).error,'rate_limited');
    status=400; assert.equal((await tool.execute(input)).error,'invalid_argument');
    status=200; failure=true; assert.equal((await tool.execute(input)).error,error);failure=false;
    const controller = new AbortController(); controller.abort();
    const before=calls.length;assert.equal((await tool.execute(input,{signal:controller.signal})).error,'cancelled');assert.equal(calls.length,before);
}
payload=structuredClone(addressesWire);payload.result.items[0].modified=-1;assert.equal((await addresses.execute({})).error,'addresses_unavailable');
payload=structuredClone(addressesWire);payload.result.items[0].child='true';assert.equal((await addresses.execute({})).error,'addresses_unavailable');
await load({addresses:true,failTool:'cms_public_search'});assert.equal(tools.length,1);assert.equal(tools[0].name,'cms_public_addresses');
await load({addresses:true,failTool:'cms_public_addresses'});assert.equal(tools.length,1);assert.equal(tools[0].name,'cms_public_search');
console.log('PASS: closed WebMCP catalogue, independent opt-in, localized descriptions, anonymous routes, projection, validation and cancellation.');
