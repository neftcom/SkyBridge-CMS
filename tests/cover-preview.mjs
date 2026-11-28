import assert from 'node:assert/strict';
import {automaticCover,coverPhotoUrl,bindCoverPreview} from '../modules/publication/cover-preview.js';
const origin='https://staging.example.test', choices=new Set(['/templates/sps-expert/assets/images/news/law.svg']);
assert.equal(automaticCover([{pattern:'^приказ\\s',image:'order'}],' Приказ\u00a0РТН ','default'),'order');
assert.equal(automaticCover([],'','default'),'default');
assert.equal(coverPhotoUrl([...choices][0],choices,origin),[...choices][0]);
for(const path of ['/files/news/a.webp','files/news/a.webp',origin+'/files/news/a.webp'])
  assert.equal(coverPhotoUrl(path,choices,origin),'/vid/media-preview.php?path=%2Ffiles%2Fnews%2Fa.webp');
assert.equal(coverPhotoUrl('https://example.test/a.jpg',choices,origin),'https://example.test/a.jpg');
assert.equal(coverPhotoUrl('https://former.example.test/files/news/a.webp',choices,origin),'https://former.example.test/files/news/a.webp');
for(const value of ['javascript:alert(1)','//example.test/a.jpg','/data/private/a.jpg','/files/a.svg','https://x:y@example.test/a.jpg','/files/a.pdf','https://example.test/a.svg','https://staging.example.test/data/a.jpg'])
  assert.equal(coverPhotoUrl(value,choices,origin),'',value);
let fallback='auto1', failures=0;
const img={src:'',getAttribute(){return this.src;},removeAttribute(){this.src='';},addEventListener(event,fn){this.fail=fn;}};
const show=bindCoverPreview(img,()=>fallback,()=>failures++);
show('broken');img.fail();assert.equal(img.src,'auto1');assert.equal(failures,1);
img.fail();assert.equal(failures,1);
fallback='auto2';show('broken2');img.fail();assert.equal(img.src,'auto2');assert.equal(failures,2);
show('');assert.equal(img.src,'auto2');img.fail();assert.equal(failures,3);assert.equal(img.hidden,true);
fallback='';show('');assert.equal(img.src,'');assert.equal(img.hidden,true);
show('missing');assert.equal(img.hidden,false);img.fail();assert.equal(img.src,'');assert.equal(img.hidden,true);
console.log('PASS: automatic cover, safe photo URLs, one retry and changed fallback.');
