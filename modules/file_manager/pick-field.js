import {pickFile} from './choose.js';
for (const button of document.querySelectorAll('[data-file-field]')) {
  button.addEventListener('click', async () => {
    const file = await pickFile('file');
    if (file) document.getElementById(button.dataset.fileField).value = file.path;
  });
}
