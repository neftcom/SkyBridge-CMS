import assert from 'node:assert/strict';
import fs from 'node:fs';
const code=fs.readFileSync(new URL('../modules/site-editor/preview-dialog.js',import.meta.url),'utf8');
const {previewImagePath,previewWidth,previewStyle}=await import('data:text/javascript;base64,'+Buffer.from(code).toString('base64'));
const origin='https://example.test';
const cases=[
  ['/files/news/a.png','/vid/media-preview.php?path=%2Ffiles%2Fnews%2Fa.png'],
  ['/files/news/a%20b.jpg?variant=card','/vid/media-preview.php?path=%2Ffiles%2Fnews%2Fa%2520b.jpg'],
  ['https://example.test/files/editor/page/a.webp','/vid/media-preview.php?path=%2Ffiles%2Feditor%2Fpage%2Fa.webp'],
  ['/templates/sps-expert/assets/images/cover.webp','/templates/sps-expert/assets/images/cover.webp'],
  ['/templates/sps-expert/assets/images/news/order-rtn.svg','/templates/sps-expert/assets/images/news/order-rtn.svg'],
  ['/templates/sps-expert/assets/images/news/unapproved.svg',''],
  ['/templates/sps-expert/assets/images/scientific/shaft.svg','/templates/sps-expert/assets/images/scientific/shaft.svg'],
  ['/templates/sps-expert/assets/images/scientific/tunnel-natural-v4.webp','/templates/sps-expert/assets/images/scientific/tunnel-natural-v4.webp'],
  ['/templates/sps-expert/assets/images/scientific/unapproved.svg',''],
  ['https://other.test/files/a.jpg',''],['//other.test/files/a.png',''],['javascript:alert(1)',''],
  ['/vid/pages.php',''],['/data/private/a.png',''],['/files/news/%2e%2e/%2e%2e/data/private/a.png',''],
  ['/files/news/%2fsecret.png',''],['/files/news/a%00.png',''],['/files/news/a.svg',''],
  ['https://user:pass@example.test/files/a.png',''],['data:image/png;base64,abc','']
];
for(const [value,want] of cases)assert.equal(previewImagePath(value,origin),want,value);
assert.equal(previewWidth('phone'),'375px');assert.equal(previewWidth('tablet'),'820px');assert.equal(previewWidth('unknown'),'100%');
assert.equal(previewStyle('text-align','center'),'center');assert.equal(previewStyle('color','rgb(1, 2, 3)'),'rgb(1, 2, 3)');
for(const [property,value] of [['background-image','url(/private)'],['color','var(--x)'],['width','expression(1)'],['color','red;display:none'],['position','fixed']])
  assert.equal(previewStyle(property,value),'');
console.log('PASS: 30 preview URL, viewport and inline-style checks.');
