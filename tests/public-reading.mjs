import assert from 'node:assert/strict';
import fs from 'node:fs';
const code=fs.readFileSync(new URL('../templates/sps-expert/reading.js',import.meta.url),'utf8');
const {readingLink,requisitesText,headingId}=await import('data:text/javascript;base64,'+Buffer.from(code).toString('base64'));
const base='https://example.test/news?id-news=123';
for(const [input,expected] of [
    ['/files/documents/a%20b.pdf','https://example.test/files/documents/a%20b.pdf'],
    ['#part',base+'#part'],['https://other.test/report.pdf','https://other.test/report.pdf'],
    ['javascript:alert(1)',''],['data:text/html,abc',''],['https://user:pass@example.test/',''],['http://[','']
])assert.equal(readingLink(input,base),expected);
assert.equal(requisitesText(' Компания  ',[['ИНН','00123'],['КПП',''],['','ignore'],['Адрес','улица\n  1']]),'Компания\nИНН: 00123\nАдрес: улица 1');
assert.equal(requisitesText('',[]),'');
const ids=new Set(['sps-reading-1','sps-reading-1-section']);
assert.equal(headingId(0,ids),'sps-reading-1-section-section');
assert.equal(headingId(1,ids),'sps-reading-2');
assert.equal(headingId(1,ids),'sps-reading-2-section');
assert.equal(ids.size,5);
console.log('PASS: 13 reading link, requisite text and heading identity assertions.');
