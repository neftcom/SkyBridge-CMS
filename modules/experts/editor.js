import {pickFile} from '/templates/admin/assets/core/file_manager/choose.js?v=20261126-3';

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
    if (selected && row.isConnected) {
      const field=row.querySelector('[name="credential_file[]"]');
      field.value=selected.path;field.dispatchEvent(new Event('input',{bubbles:true}));
    }
  }
  editor.querySelector('summary').textContent = 'Документы специалиста (' + rows.children.length + ')';
});
