#!/usr/bin/env python3
"""Verify the sole positional dictionary format and the stable slot ledger."""
import gzip,json,re,runpy
from pathlib import Path
root=Path(__file__).resolve().parents[1]
langs=['ru','en','de','fr','it','be']
packable=runpy.run_path(str(root/'system/cli/package-site.py'))['locale_packable']
def unique(pairs):
    out={}
    for k,v in pairs:
        assert k not in out,('duplicate key',k)
        out[k]=v
    return out
def physical(path):
    packed=path.with_name(path.name+'.gz')
    assert not packed.exists() or packable(path.relative_to(root).as_posix()),('packed editable or unknown catalog',path)
    assert path.is_file()!=packed.is_file(),('missing or ambiguous catalog',path)
    return path if path.is_file() else packed

def catalog_bytes(path):
    actual=physical(path)
    raw=actual.read_bytes()
    return gzip.decompress(raw) if actual.suffix=='.gz' else raw

def read(path):
    return json.loads(catalog_bytes(path).decode('utf-8') if path.parent.name=='locales' else path.read_text(encoding='utf-8'),object_pairs_hook=unique)
core=root/'system/locales'
assert not (root/'system/core/locales').exists(), 'obsolete shared locale directory'
ledger=read(root/'docs/locale-core-slots.json')
modules=read(root/'docs/locale-module-slots.json')
expected={k:i for i,k in enumerate(ledger['order'],1)}
for k,v in ledger['aliases'].items():
    assert k not in expected and v in expected
    expected[k]=expected[v]
assert read(core/'ids.json')==expected
assert expected['language_native']==1 and expected['language_english']==2
def rows(path,count):
    data=catalog_bytes(path)
    assert not data.startswith(b'\xef\xbb\xbf')
    assert not re.search(rb'[\x00-\x09\x0b-\x1f\x7f]',data),path
    assert data==b'' or data.endswith(b'\n'),path
    values=[] if not data else data[:-1].decode('utf-8').split('\n')
    assert len(values)==count,(path,len(values),count)
    return values
seen={}
n=refs=0
for path,index,slots in [(core,expected,ledger['order'])]+[(root/p/'locales',read(root/p/'locales/ids.json'),d['slots']) for p,d in modules.items()]:
    if path!=core:
        info=modules[path.parent.relative_to(root).as_posix()]
        actual={k:i for i,k in enumerate(slots,1)}
        assert not set(actual)&set(info['shared'])
        assert all(type(v) is int and -len(ledger['order'])<=v<0 for v in info['shared'].values())
        actual.update(info['shared'])
        assert actual==index and 'title' in index and 'description' in index
        refs+=len(info['shared'])
    files={p.name.split('.txt')[0]:path/(p.name.split('.txt')[0]+'.txt') for p in [*path.glob('*.txt'),*path.glob('*.txt.gz')]}
    assert set(langs)<=files.keys()
    allrows={}
    for lang,p in files.items():
        assert re.fullmatch(r'[a-z]{2,3}(?:-[a-z0-9]{2,8})*',lang),p
        allrows[lang]=rows(p,len(slots))
        if path==core:assert allrows[lang][0] and allrows[lang][1],p
    for i,k in enumerate(slots):
        row=tuple(allrows[l][i] for l in langs)
        if not any(row):continue # deleted slot remains reserved, never compacted
        assert all(row),('incomplete shipped translation',path,k)
        assert row not in seen,('duplicated translation row',path,k,seen.get(row))
        seen[row]=(path.relative_to(root).as_posix(),k)
    n+=len(index)
for base in [*root.glob('modules/*/module.json'),*root.glob('system/core/*/module.json')]:
    assert base.parent.relative_to(root).as_posix() in modules
# Template dictionaries reuse the same positional format and core references.
for path in root.glob('templates/*/locales'):
    index=read(path/'ids.json')
    assert all(type(v) is int and v!=0 and v>=-len(ledger['order']) for v in index.values())
    assert all(re.fullmatch(r'[a-z][a-z0-9_.-]*',k) for k in index)
    count=max(0,*index.values())
    allrows={lang:rows(path/(lang+'.txt'),count) for lang in langs}
    for i in range(count):
        row=tuple(allrows[lang][i] for lang in langs)
        if any(row):
            assert all(row),('incomplete shipped theme translation',path,i+1)
            assert row not in seen,('duplicate theme translation; use core reference',path,i+1)
            seen[row]=(path.relative_to(root).as_posix(),i+1)
    n+=len(index);refs+=sum(v<0 for v in index.values())
assert not (root/'system/core/locale-catalog.php').exists()
assert not (root/'system/core/locales.json').exists()
assert not (root/'system/locales.json').exists()
assert not list(root.glob('modules/*/locales.json')) and not list(root.glob('system/core/*/locales.json'))
assert not (root/'templates/refer.html').exists()
templates=[p for p in (root/'templates').rglob('*') if p.suffix in ('.php','.html')]
for path in templates:
    assert not re.search(r'[\u0400-\u04ff]',path.read_text(encoding='utf-8')),('unlocalized template candidate',path)
print(f'PASS: {1+len(modules)+len(list(root.glob("templates/*/locales")))} catalogs, {n} identifiers, {len(seen)} literal slots, {refs} module references; stable slot ledger and {len(templates)} templates.')

# Client scripts must not carry a second Russian UI dictionary or reference
# undefined positions. The transliteration alphabet is functional data.
scripts=[*root.glob('templates/**/*.js'),*root.glob('modules/**/*.js')]
for path in scripts:
    if 'vendor' in path.parts: continue
    relative=path.relative_to(root).as_posix()
    if re.fullmatch(r'templates/admin/assets/wysiwyg/vendor-i18n/(jodit|suneditor)/(en|ru|be|de|fr|it)\.js',relative) or re.fullmatch(r'templates/admin/modules/veda/vendor-i18n/echarts-(de|fr|it|ru|be)\.js',relative):
        continue # exact native vendor language data; separately checked by vendor-localization.mjs
    source=path.read_text(encoding='utf-8')
    if path.relative_to(root).as_posix()=='templates/admin/assets/slug.js':
        source=source.replace('абвгдеёжзийклмнопрстуфхцчшщъыьэюя','')
    assert not re.search(r'[\u0400-\u04ff]',source),('unlocalized client candidate',path)
    module = ('system/core/file_manager' if 'file_manager' in path.parts else
              'system/core/site-editor' if 'site-editor' in path.parts or 'wysiwyg' in path.parts else
              'modules/news-digest' if 'news-digest' in path.parts else None)
    if module:
        known=read(root/module/'locales/ids.json')
        if module=='system/core/site-editor': known['close']=True # supplied shared file-manager label
        for key in re.findall(r'\b(?:fmText|editorText\w*|digestText\w*)\([\'"]([a-z0-9_.-]+)[\'"]\)',source):
            assert key in known,('undefined client translation',path,key)
print(f'PASS: {len(scripts)} client scripts examined for Russian literals and undefined locale references.')
