import assert from 'node:assert/strict';
import {brandingPreview} from '../templates/admin/assets/branding.js';
assert.equal(brandingPreview('/files/logo%20test.png'),'/vid/media-preview.php?path=%2Ffiles%2Flogo%2520test.png');
for(const value of ['',null,'https://other.test/logo.png','/files/%2e%2e/a.png','/files/a%2fb.png','/files/a%00.png','/files/a%25.png'])assert.equal(brandingPreview(value),'');
console.log('PASS: 8 local branding preview URL checks.');
