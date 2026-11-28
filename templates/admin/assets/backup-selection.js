// A large inventory is submitted as one JSON value instead of depending on
// PHP's max_input_vars. Without JavaScript the trailing marker detects truncation.
for(const form of document.querySelectorAll('[data-backup-selection]')){
  form.addEventListener('submit',()=>{
    const fields=[...form.querySelectorAll('input[name="scope[]"]')];
    form.querySelector('input[name="scope_json"]').value=JSON.stringify(fields.filter(f=>f.checked).map(f=>f.value));
    for(const field of fields)field.removeAttribute('name');
  },{once:true});
}
