import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const source = readFileSync(new URL('../system/core/webmcp/public-search.js', import.meta.url), 'utf8');
const origin = 'https://example.test';
let tool, calls = [], payload, status = 200, failure = false;
const ok = {ok: true, api_version: 1, operation: 'search.query', operation_version: 1,
    result: {items: [{url: origin + '/item', title: '<script>text</script>', excerpt: 'Public', kind: 'page', private: 'never'}], number: 1, pages: 1, total: 1, secret: 'never'}};
const fetch = async (url, options) => {
    calls.push({url, options});
    if (failure) throw Error('private error');
    return {ok: status === 200, status, json: async () => payload};
};
const registerTool = async t => {tool = t;};
async function load({secure=true, framed=false, api='document', protocol='https:'}={}) {
    tool = null;
    const window = {isSecureContext: secure}; window.top = framed ? {} : window;
    const document = {documentElement: {lang: 'ru'}, currentScript: {dataset: {label: 'Поиск'}}};
    const navigator = {};
    if (api === 'document') document.modelContext = {registerTool};
    if (api === 'navigator') navigator.modelContext = {registerTool};
    await vm.runInNewContext(source, {window, document, navigator, location: {protocol, origin}, URL, URLSearchParams, AbortSignal, fetch});
}
for (const opts of [{secure:false},{framed:true},{api:'none'},{protocol:'http:'}]) {await load(opts); assert.equal(tool, null);}
await load({api:'navigator'}); assert.equal(tool.name, 'cms_public_search');
await load(); assert.equal(tool.title, 'Поиск'); assert.equal(tool.annotations.readOnlyHint, true);
assert.equal(tool.annotations.untrustedContentHint, true);
payload = ok;
const result = await tool.execute({q: 'a & b', page: 1});
assert.equal(result.items[0].title, '<script>text</script>');
assert.equal(Object.hasOwn(result.items[0], 'private'), false); assert.equal(Object.hasOwn(result, 'secret'), false);
const {url, options} = calls[0]; assert.equal(url.origin, origin); assert.equal(url.pathname, '/api/v1/search');
assert.equal(url.searchParams.get('q'), 'a & b'); assert.equal(url.searchParams.get('size'), '12');
assert.equal(url.searchParams.get('lang'), 'ru'); assert.equal(options.credentials, 'omit');
assert.equal(options.redirect, 'error'); assert.equal(options.method, 'GET'); assert.equal(options.mode, 'same-origin');
for (const input of [{q:'a', token:'secret'},{q:'a',page:0},{q:'x'.repeat(121)},{q:'a\n'},{q:' '},{q:[]},null]) assert.equal((await tool.execute(input)).error, 'invalid_argument');
assert.equal(calls.length, 1);
payload = structuredClone(ok); payload.result.items[0].url = 'https://other.test/x';
assert.equal((await tool.execute({q:'x'})).error,'search_unavailable');
payload = structuredClone(ok); payload.operation = 'private.write';
assert.equal((await tool.execute({q:'x'})).error,'search_unavailable');
status=429; assert.equal((await tool.execute({q:'x'})).error,'rate_limited');
status=400; assert.equal((await tool.execute({q:'x'})).error,'invalid_argument');
status=200; failure=true; assert.equal((await tool.execute({q:'x'})).error,'search_unavailable');
const controller = new AbortController(); controller.abort();
assert.equal((await tool.execute({q:'x'},{signal:controller.signal})).error,'cancelled');
console.log('PASS: WebMCP registration, anonymous read transport, result projection, validation and fallback.');
