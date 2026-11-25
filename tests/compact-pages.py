"""Exercise the section navigation and real editing forms on a disposable PHP installation."""
from pathlib import Path
from tempfile import TemporaryDirectory
from http.client import HTTPConnection
from urllib.parse import urlencode
from html.parser import HTMLParser
import hashlib
import importlib.util
import json
import os
import secrets
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location('panel', ROOT/'tests/panel-workflows.py')
panel = importlib.util.module_from_spec(spec)
spec.loader.exec_module(panel)


class Page(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.inputs = {}
        self.links = []
        self.tabs = []
        self.options = []
        self.ids = []
        self.feed(html)

    def handle_starttag(self, name, attrs):
        a = dict(attrs)
        if a.get('id'):
            self.ids.append(a['id'])
        if name == 'a':
            self.links.append(a.get('href',''))
            if a.get('data-page-tab'):
                self.tabs.append(a['data-page-tab'])
        if name == 'input' and 'name' in a:
            self.inputs[a['name']] = a.get('value','')
        if name == 'option' and 'selected' in a:
            self.options.append(a.get('value',''))


def workflows(site, port, password):
    cookie = ''
    origin = f'http://127.0.0.1:{port}'

    def request(path, form=None, status=200, accept="*/*"):
        conn = HTTPConnection('127.0.0.1', port)
        try:
            conn.request('GET' if form is None else 'POST', path, urlencode(form, doseq=True) if form is not None else None,
                         {'Accept':accept,'Origin':origin, 'Content-Type':'application/x-www-form-urlencoded','Cookie':cookie})
            response = conn.getresponse()
            body = response.read().decode()
            assert response.status == status and 'Fatal error' not in body, (path,response.status,body[-140:])
            return Page(body),body,dict(response.getheaders())
        finally:
            conn.close()

    home,_,_ = request('/')
    for dest in ('company','laboratory','expertise','publications','documents','contacts'):
        assert '/'+dest in home.links
    for section, tabs in {
        'company':['about','services','specialists','council'], 'laboratory':['overview','objects','methods','activity','documents'],
        'expertise':['overview','procedure','materials','documents'],'publications':['news','jobs','scientific','events']
    }.items():
        for tab in tabs:
            page,body,_ = request('/'+section+'?tab='+tab)
            assert page.tabs == tabs and 'aria-current="page"' in body
    anchors,_,_ = request('/company?tab=services')
    assert all('service-'+str(i) in anchors.ids for i in range(1,7))
    profiles,_,_ = request('/company?tab=council')
    assert '/experts/kirienko-yurij-anatolevich' in profiles.links
    request('/laboratory?tab=missing', status=404)
    request('/documents?group=missing', status=404)
    for section, expected in [('laboratory','lnk.pdf'),('expertise','negos_ing.pdf')]:
        filtered, _, _ = request('/documents?group='+section)
        local, _, _ = request('/'+section+'?tab=documents')
        pdf = '/files/documents/'+expected
        assert pdf in filtered.links and pdf in local.links
        assert section in request('/contacts?topic='+section)[0].options
    assert '/files/documents/negos_ing.pdf' not in request('/documents?group=laboratory')[0].links
    assert '9729305247' in request('/contacts')[1]
    _, reply, _ = request('/modules/sps-expert.contacts/send.php',dict(topic='expertise',your_name='Тест',your_email='a@example.test',your_number='123456',your_comment='Проверка'))
    assert json.loads(reply)['ok'] == 'S'
    assert any('Тема: Негосударственная' in json.dumps(json.loads(p.read_text()),ensure_ascii=False)
               for p in (site/'data/storage/contact-pending').glob('*.dat') if p.stem != 'settings')

    _, notice, _ = request('/modules/sps-expert.contacts/send.php',dict(browser_form='1',topic='laboratory',your_name=''),accept='text/html')
    assert 'Введите имя.' in notice and '/contacts?topic=laboratory' in notice

    _,_,hdr = request('/vid/in.php',{'password_form':password},303)
    cookie = hdr['Set-Cookie'].split(';')[0]
    edit='/vid/editor.php'
    inp=request(edit+'?new_page=on')[0].inputs
    fields=dict(act='add',new_page='on',csrf=inp['csrf'],page='sample',new_cfg_id_page='sample',new_cfg_name='Пробная',
                new_cfg_title='Пробная',new_cfg_keywords='',new_cfg_description='',new_cfg_show='1',new_cfg_module='no/module',
                new_cfg_template='def/template',in_sitemap='1',editor='<p>Первый текст</p>',page_view='tabs',
                **{'tab_title[]':['Обзор','Контроль'],'tab_id[]':['overview','methods'],'tab_html[]':['<p>Первый текст</p>','<p>Методы образца</p>']})
    request(edit, fields,303)
    assert 'Методы образца' in request('/sample?tab=methods')[1]
    assert '/sample?tab=methods' in request('/sitemap.xml')[1]
    rev=request(edit+'?page=sample')[0].inputs['article_revision']
    fields.pop('new_page')
    request(edit,{**fields,'article_revision':rev,'tab_id[]':['same','same']},409)
    fields['article_revision']=rev
    fields['tab_html[]'][1]='<p>Обновленные методы</p>'
    request(edit,fields,303)
    request(edit,fields,409)
    assert 'Обновленные методы' in request('/sample?tab=methods')[1]
    rev=request(edit+'?page=sample')[0].inputs['article_revision']
    request(edit,{**fields,'page_view':'simple','article_revision':rev,'editor':'<p>Объединенный текст</p>'},303)
    assert 'Объединенный текст' in request('/sample')[1] and not request('/sample')[0].tabs

    history='/vid/history.php?kind=page&id=sample'
    old=request(history)[0].inputs
    request(history,{'csrf':old['csrf'],'version':old['version'],'revision':old['revision']},303)
    assert 'Обновленные методы' in request('/sample?tab=methods')[1]

    for template, path in [('sps-expert.home','/test-home'),('sps-expert.contacts','/test-contacts')]:
        slug=path.strip('/')
        request(edit,{**fields,'new_page':'on','page':slug,'new_cfg_id_page':slug,'new_cfg_template':template},303)
        custom,body,_=request(path+'?tab=methods')
        assert custom.tabs==['overview','methods'] and 'Обновленные методы' in body
        request(path+'?tab=absent',status=404)

    show='/vid/module.php?module=publication'
    info=request(show)[0].inputs
    jobs=(site/'data/storage/module.jobs/list.dat').read_text().splitlines()[0].split('^')[0]
    reviews=(site/'data/storage/module.gratitude/list.dat').read_text().splitlines()[0].split('^')
    picks=dict(act='showcase',jobs=jobs,scientific='',gratitude=reviews[0],inn='9729305247',kpp='',ogrn='1217700072402',
               csrf=info['csrf'],revision=info['revision'])
    request(show,picks,303)
    request(show,picks,409)
    assert '/jobs?id-jobs='+jobs in request('/publications?tab=jobs')[0].links
    assert reviews[3] in request('/')[0].links
    assert '/news?id-news=' in request('/publications')[1]
    inbox='/vid/module.php?module=contact-inbox'
    form=request(inbox)[0].inputs
    request(inbox,dict(csrf=form['csrf'],revision=form['revision'],requisites='1',inn='9729305247',kpp='123456789',ogrn='1217700072402'))
    assert '123456789' in request('/contacts')[1] and reviews[3] in request('/')[0].links

    experts='/vid/module.php?module=experts'
    people=site/'data/storage/module.experts'
    person=(people/'list.dat').read_text().splitlines()[0].split('^')[0]
    form=request(experts+'&act=editor&id='+person)[0].inputs
    form.pop('material_refs[]',None)
    form.update(prev_content=(people/('prev-'+person+'.dat')).read_text(),area_activity='',act='edblock',has_materials='1')
    request(experts,{**form,'material_refs[]':['jobs:'+jobs]})
    assert '/jobs?id-jobs='+jobs in request('/experts/'+person)[0].links
    request(experts,form)
    assert '/jobs?id-jobs='+jobs not in request('/experts/'+person)[0].links

    docs='/vid/module.php?module=documents'
    form=request(docs+'&act=editor&str=0')[0].inputs
    form.update(act='edblock',doc_group='expertise',content='Проверка категории')
    request(docs,form)
    assert 'Проверка категории' in request('/expertise?tab=documents')[1]
    assert 'Проверка категории' not in request('/laboratory?tab=documents')[1]

    # Insert two future events in the test copy with publication times opposite to their occurrence order.
    edir=site/'data/storage/module.events'
    first=(edir/'list.dat').read_text().splitlines()[0]
    from datetime import datetime,timedelta,timezone
    tomorrow=datetime.now(timezone.utc).date()+timedelta(days=2)
    import re
    for offset in (5,1):
        key='future-'+str(offset)
        day=(tomorrow+timedelta(days=offset)).strftime('%d.%m.%Y')
        data=(edir/('cfg_'+first+'.dat')).read_text()
        data=re.sub(r'\$data_event="[^"]*"',lambda _: '$data_event="'+day+'"',data)
        (edir/('cfg_'+key+'.dat')).write_text(data)
        (edir/('content_'+key+'.dat')).write_text('Анонс')
        with (edir/'list.dat').open('a') as f: f.write('\n'+key+'\n')
    assert '/events/future-1' in request('/publications?tab=events')[0].links


if __name__ == '__main__':
    panel.PHP = shutil.which(sys.argv[1] if len(sys.argv)>1 else 'php') or os.path.abspath(sys.argv[1])
    with TemporaryDirectory() as temp_name:
        temp=Path(temp_name)
        site=temp/'site'
        shutil.copytree(ROOT,site,ignore=shutil.ignore_patterns('.git','__pycache__'))
        password=secrets.token_urlsafe(32)
        subprocess.run([panel.PHP,str(site/'bin/admin-password.php')],input=password.encode(),check=True)
        cfgfile=site/'data/cfg/config.dat'
        cfg=json.loads(cfgfile.read_bytes())
        cfg.update(httpsRule=0,wwwRule=0)
        cfgfile.write_text(json.dumps(cfg))
        router=temp/'router.php'
        router.write_text("""<?php
$root=$_SERVER['DOCUMENT_ROOT'];$url=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ($url!=='/' && is_file($root.$url)) return false;
chdir($root);
if ($url==='/sitemap.xml') require 'modules/publication/serve.php';
else require 'index.php';
""")
        with panel.server(site,temp,router) as port: workflows(site,port,password)
    print('OK: section tabs, public archives, document filters, expert links, contact topic, picks, nearest event and CMS tab editing.')
