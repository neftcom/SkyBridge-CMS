import assert from 'node:assert/strict';
import {coverPhotoUrl,bindCoverPreview} from '../templates/admin/assets/media-preview.js';
const origin='https://staging.example.test';
for(const path of ['/files/news/a.webp','files/news/a.webp',origin+'/files/news/a.webp'])
  assert.equal(coverPhotoUrl(path,origin),'/vid/media-preview.php?path=%2Ffiles%2Fnews%2Fa.webp');
assert.equal(coverPhotoUrl('https://example.test/a.jpg',origin),'https://example.test/a.jpg');
assert.equal(coverPhotoUrl('https://former.example.test/files/news/a.webp',origin),'https://former.example.test/files/news/a.webp');
for(const value of ['','javascript:alert(1)','//example.test/a.jpg','/data/private/a.jpg','/files/a.svg','https://x:y@example.test/a.jpg','/files/a.pdf','https://example.test/a.svg','https://staging.example.test/data/a.jpg','/modules/newstape/default.jpg','/templates/unregistered-theme/assets/images/sample.svg','data:image/png;base64,AAAA','/files/a%00.png'])
  assert.equal(coverPhotoUrl(value,origin),'',value);
let failures=0;
const img={src:'',hidden:true,removeAttribute(){this.src='';},addEventListener(event,fn){this.fail=fn;}};
const show=bindCoverPreview(img,()=>failures++);
show('broken');assert.equal(img.hidden,false);img.fail();assert.equal(img.src,'');assert.equal(img.hidden,true);assert.equal(failures,1);
img.fail();assert.equal(failures,1);
show('new');assert.equal(img.src,'new');assert.equal(img.hidden,false);
show('');assert.equal(img.src,'');assert.equal(img.hidden,true);
console.log('PASS: user photo URLs, no preset images, no fallback requests, error recovery.');
