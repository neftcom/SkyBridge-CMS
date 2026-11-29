import assert from 'node:assert/strict';
import {libraryPath} from '../templates/admin/assets/core/file_manager/choose.js';
for(const path of ['/files/notes.txt','/files/Документы/Отчет 1.pdf','/files/news/a%20b.webp'])
  assert.equal(libraryPath(path),true,path);
for(const path of [null,{},'/files/','/files/../data/config.dat','/files/%2e%2e/private.txt','/files/a%2fb.txt','/files/a%5Cb.txt','/files/a%00.txt','/files/a%252f.txt','/files/a.txt?variant=card','/files/a.txt#fragment','/files/.hidden','/files/a.lock','/files//a.txt','/files/%zz.txt','https://other.test/files/a.txt'])
  assert.equal(libraryPath(path),false,String(path));
console.log('PASS: 19 file picker path checks.');
