import {pickFile} from '/modules/file_manager/choose.js?v=20261126-2';

const editor = document.querySelector('.expert-doc-editor');
const rows = editor.querySelector('[data-document-rows]');
editor.addEventListener('click', async event => {
  const button = event.target.closest('button');
  if (!button) return;
  if (button.hasAttribute('data-add-document')) {
    const row = editor.querySelector('template').content.firstElementChild.cloneNode(true);
    rows.append(row);
    row.querySelector('input').focus();
  } else if (button.hasAttribute('data-remove-document')) {
    button.closest('fieldset').remove();
  } else if (button.hasAttribute('data-pick-document')) {
    const row = button.closest('fieldset');
    const selected = await pickFile('file');
    if (selected) row.querySelector('[name="credential_file[]"]').value = selected.path;
  }
  editor.querySelector('summary').textContent = 'Документы специалиста (' + rows.children.length + ')';
});
const photo = document.querySelector('[name="link_img"]');
const preview = document.querySelector('#img');
function updatePhoto() {
  preview.hidden = !photo.value || photo.value === '/modules/experts/avatar.png';
  if (preview.hidden) preview.removeAttribute('src');
  else preview.src = photo.value;
}
document.querySelector('[data-pick-portrait]').onclick = async () => {
  const file = await pickFile('image','portrait');
  if (file) { photo.value = file.path; updatePhoto(); }
};
document.querySelector('[data-clear-portrait]').onclick = () => {photo.value = ''; updatePhoto();};
photo.addEventListener('input',updatePhoto);
updatePhoto();
