#!/usr/bin/env python3
"""Independent synthetic composition fixtures; never modify a source or live site."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
LANGS = ('ru','en','de','fr','it','be')
CONSUMER = 'geometry-consumer-fixture'
THEME = 'fixture-theme'

def write_json(path, value):
    path.write_text(json.dumps(value,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')

OPTIONAL_VEDA = ('astro-calculations', 'astro-calendar', 'astro-horary', 'astro-interpretation', 'astro-jyotish','astro-natal','astro-prashna', 'veda')


def neutralize(root):
    # Only the disposable fixture is altered. The complete checkout must
    # keep both compositions. Remove exactly the optional thematic packages.
    if root == ROOT or ROOT in root.parents:
        raise ValueError('Neutral fixture must be outside the source checkout')
    registry_path = root/'templates/themes.json'
    registry = json.loads(registry_path.read_text())
    if set(registry) != {'base-minimal','veda'}:
        raise ValueError('Expected integrated theme catalogue')
    for module in OPTIONAL_VEDA:
        folder = root/'modules'/module
        manifest = json.loads((folder/'module.json').read_text())
        if manifest['id'] != module:
            raise ValueError('Unexpected thematic module')
        for member in manifest.get('template_files', []):
            path = root/member
            if (not path.is_relative_to(root/'templates') or
                    path.resolve() != path or not path.is_file()):
                raise ValueError('Unsafe thematic template member: '+member)
            path.unlink()
        shutil.rmtree(folder)
    shutil.rmtree(root/'templates/veda')
    del registry['veda']
    write_json(registry_path, registry)


def prepare(root):
    root=Path(root)
    templates=root/'templates'
    registry=json.loads((templates/'themes.json').read_text())
    if set(registry)!={'base-minimal'}:
        raise ValueError('Synthetic composition requires a neutral disposable tree')
    folder=root/'modules'/CONSUMER
    folder.mkdir()
    write_json(folder/'module.json',{
        'id':CONSUMER,'api':1,'schema_version':1,'version':'1.0.0','storage':'none',
        'requires':[],'purpose':'library','group':'services','title':'Geometry consumer fixture',
        'description':'Synthetic low-level consumer without an operation grant','uses':['geometry'],
        'core_blocks':{'geometry':{'api':1,'min_version':'0.1.0'}},'package_files':['model.php']})
    (folder/'model.php').write_text('<?php return [];\n',encoding='utf-8')
    shutil.copytree(templates/'base-minimal',templates/THEME)
    path=templates/THEME/'template.json'
    manifest=json.loads(path.read_text())
    setup=manifest['setup']
    geometry=json.loads((root/'system/core/service-blocks.json').read_text())['blocks']['geometry']
    setup.update(product_name='Composition fixture',home={lang:'Composition fixture' for lang in LANGS},
                 core_blocks={'geometry':{'api':geometry['api'],'version':geometry['version']}},
                 modules={'text-library':{'api':1,'min_version':'0.1.0-dev.8','activate':True},
                          'news-digest':{'api':1,'min_version':'0.1.0-dev.7','activate':True},
                          'feeds':{'api':1,'min_version':'0.2.0-dev.3','activate':True},
                          'sitemap':{'api':1,'min_version':'0.2.0-dev.8','activate':True},
                          CONSUMER:{'api':1,'min_version':'1.0.0','activate':False}},
                 profiles={
                    key:{'address':address,'view':view,'allow_create':create,'titles':dict(zip(LANGS,titles))}
                    for key,address,view,create,titles in (
                       ('news','/knowledge','cards',0,('Статьи','Articles','Artikel','Articles','Articoli','Артыкулы')),
                       ('forum','/community','forum',1,('Сообщество','Community','Gemeinschaft','Communauté','Comunità','Супольнасць')),
                       ('gallery','/gallery','gallery',0,('Галерея','Gallery','Galerie','Galerie','Galleria','Галерэя')),
                       ('blog','/blogs','blog',1,('Блоги','Blogs','Blogs','Blogs','Blog','Блогі')))},
                 module_pages=[{'module':'text-library','slug':'library',
                    'titles':dict(zip(LANGS,('Библиотека','Library','Bibliothek','Bibliothèque','Biblioteca','Бібліятэка'))),
                    'config':{'size':20,'collection':''},
                    'localized_config':{lang:{'collection_labels':'books|'+label} for lang,label in
                      zip(LANGS,('Книги','Books','Bücher','Livres','Libri','Кнігі'))}}],component_settings={})
    # This fixture is not a production theme or installed recipe.
    write_json(path,manifest)
    registry[THEME]='Composition fixture'
    write_json(templates/'themes.json',registry)

def run(test, mode=None):
    with tempfile.TemporaryDirectory(prefix='cms-neutral-composition-') as tmp:
        base=Path(tmp)/'source'
        shutil.copytree(ROOT,base,ignore=shutil.ignore_patterns('.git','__pycache__'))
        neutralize(base)
        prepare(base)
        catalogue=base/'system/core/service-blocks.json'
        if mode=='disabled':
            data=json.loads(catalogue.read_text())
            data['selected']=[]
            write_json(catalogue,data)
        elif mode=='missing' or mode=='absent':
            (base/'system/core/service-blocks/geometry/api.php').unlink()
        args=['php',str(base/'tests'/test)]
        if mode:
            args.append(mode)
        subprocess.run(args,cwd=base,check=True)

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--native',action='store_true',help='Also execute initialized-site fixtures; target runtime required')
    args=parser.parse_args()
    for test in ('core-service-blocks.php','core-service-block-api.php','core-composition-profiles.php',
                 'theme-setup-apply.php','theme-reconfigure.php','theme-setup-contract.php'):
        run(test)
    run('core-service-blocks.php','disabled')
    run('core-service-blocks.php','absent')
    for test in ('core-service-block-api.php','core-block-installation.php'):
        for mode in ('ready','disabled','missing'):
            run(test,mode)
    if args.native:
        for test in ('generic-install.php','demo-site.php'):
            run(test)
        run('theme-reconfigure.php','native')
    print('NEUTRAL_COMPOSITION_FIXTURES=PASS' if not args.native else 'NEUTRAL_COMPOSITION_NATIVE=PASS')

if __name__=='__main__':
    main()
