import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const code=fs.readFileSync(new URL('../templates/sps-expert/reading.js',import.meta.url),'utf8');
const {readingLink,requisitesText,headingId}=await import('data:text/javascript;base64,'+Buffer.from(code).toString('base64'));
const base='https://example.test/news?id-news=123';
for(const [input,expected] of [
    ['/files/documents/a%20b.pdf','https://example.test/files/documents/a%20b.pdf'],
    ['#part',base+'#part'],['https://other.test/report.pdf','https://other.test/report.pdf'],
    ['', ''],['   ',''],[null,''],[undefined,''],[123,''],
    ['javascript:alert(1)',''],['data:text/html,abc',''],['https://user:pass@example.test/',''],['http://[','']
])assert.equal(readingLink(input,base),expected);
assert.equal(requisitesText(' Компания  ',[['ИНН','00123'],['КПП',''],['','ignore'],['Адрес','улица\n  1']]),'Компания\nИНН: 00123\nАдрес: улица 1');
assert.equal(requisitesText('',[]),'');
const ids=new Set(['sps-reading-1','sps-reading-1-section']);
assert.equal(headingId(0,ids),'sps-reading-1-section-section');
assert.equal(headingId(1,ids),'sps-reading-2');
assert.equal(headingId(1,ids),'sps-reading-2-section');
assert.equal(ids.size,5);
const tabCode=fs.readFileSync(new URL('../templates/sps-expert/tab-links.js',import.meta.url),'utf8');
class Details {open=false;}
function bookmark(path,{target=null,named=[],reviews=false,foreign=false}={}) {
    const href='https://example.test'+path;
    const location=new URL(href), redirects=[];
    location.replace=value=>redirects.push(value);
    const document={
        getElementById:()=>target,
        getElementsByName:()=>named,
        querySelector:()=>reviews?{dataset:{reviewsUrl:'/reviews'}}:null,
        querySelectorAll:()=>[
            {dataset:{pageTab:'methods'},href:'https://example.test/company?tab=methods'},
            {dataset:{pageTab:'тест'},href:'https://example.test/company?tab=test'},
            {dataset:{pageTab:'foreign'},href:'https://else.test/company?tab=foreign'}
        ]
    };
    vm.runInNewContext(tabCode,{URL,location,document,HTMLDetailsElement:Details,window:{addEventListener(){}}});
    return redirects;
}
const detail=new Details();
assert.deepEqual(bookmark('/company#methods'),['https://example.test/company?tab=methods']);
assert.deepEqual(bookmark('/company?utm=a&utm=b#methods'),['https://example.test/company?tab=methods&utm=a&utm=b']);
assert.deepEqual(bookmark('/company#methods',{target:detail}),[]);
assert.equal(detail.open,true);
assert.deepEqual(bookmark('/company#methods',{named:[{tagName:'A'}]}),[]);
assert.deepEqual(bookmark('/company?tab=other#methods'),[]);
assert.deepEqual(bookmark('/company?tab%5B%5D=other#methods'),[]);
assert.deepEqual(bookmark('/company#%D1%82%D0%B5%D1%81%D1%82'),['https://example.test/company?tab=test']);
assert.deepEqual(bookmark('/company#%FF'),[]);
assert.deepEqual(bookmark('/company#foreign'),[]);
assert.deepEqual(bookmark('/company#reviews',{reviews:true}),['/reviews']);
console.log('PASS: 29 reading, link and legacy bookmark assertions.');

