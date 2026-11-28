"""Run read and edit workflows on a temporary PHP site. Usage: python3 tests/panel-workflows.py /path/to/php"""
from contextlib import contextmanager
from html.parser import HTMLParser
from http.client import HTTPConnection
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import parse_qs, urlencode, urljoin, urlsplit
import hashlib
import json
import os
import secrets
import shutil
import socket
import subprocess
import sys
import time

SOURCE = Path(__file__).resolve().parents[1]
PHP = os.path.abspath(sys.argv[1]) if len(sys.argv) > 1 else 'php'


class Page(HTMLParser):
    def __init__(self, body):
        super().__init__()
        self.nav = self.main = self.active = 0
        self.csrf = ''
        self.forms = []
        self.form_fields = []
        self.current_form = None
        self.inputs = {}
        self.links = []
        self.in_panel_nav = False
        self.in_section_tabs = False
        self.section_links = []
        self.section_active = 0
        self.in_storage_tabs = False
        self.storage_links = []
        self.storage_active = []
        self.feed(body)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'nav' and a.get('aria-label') == 'Панель управления':
            self.nav += 1
            self.in_panel_nav = True
        if tag == 'nav' and a.get('aria-label') == 'Вкладки раздела':
            self.in_section_tabs = True
        if tag == 'a' and self.in_section_tabs:
            self.section_links.append(a.get('href'))
            self.section_active += a.get('aria-current') == 'page'
        if tag == 'nav' and a.get('aria-label') == 'Вкладки хранилища':
            self.in_storage_tabs = True
        if tag == 'a' and self.in_storage_tabs:
            self.storage_links.append(a.get('href'))
            if a.get('aria-current') == 'page':
                self.storage_active.append(a.get('href'))
        if tag == 'main' and a.get('id') == 'main':
            self.main += 1
        if tag == 'a' and self.in_panel_nav and a.get('aria-current') == 'page':
            self.active += 1
            self.active_href = a.get('href')
        if tag == 'a' and a.get('href'):
            self.links.append(a['href'])
        if tag == 'form':
            self.forms.append([a.get('method', 'get').lower(), []])
            self.current_form = {}
            self.form_fields.append(self.current_form)
        if tag == 'input' and a.get('name'):
            self.inputs[a['name']] = a.get('value', '')
            if self.current_form is not None:
                self.current_form[a['name']] = a.get('value', '')
        if tag == 'input' and a.get('name') == 'csrf':
            self.csrf = a.get('value', '')
            if self.forms:
                self.forms[-1][1].append(self.csrf)

    def handle_endtag(self, tag):
        if tag == 'form':
            self.current_form = None
        if tag == 'nav':
            self.in_panel_nav = False
            self.in_section_tabs = False
            self.in_storage_tabs = False


@contextmanager
def server(site, temp, router=None):
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    env = {k: v for k, v in os.environ.items() if not k.startswith('SPS_')}
    if router is None:
        router = temp / 'panel-router.php'
        router.write_text("""<?php
$root=$_SERVER['DOCUMENT_ROOT'];$url=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (preg_match('~^/(?:data(?:/|$)|\\.sps-migration-)~i',rawurldecode($url))) {http_response_code(403);return;}
if (is_file($root.$url)) return false;
chdir($root);
require 'index.php';
""")
    with (temp / 'http.log').open('w') as log:
        p = subprocess.Popen([PHP, '-d', 'sendmail_path=/bin/false', '-d', 'session.save_path='+str(temp),
                              '-S', f'127.0.0.1:{port}', '-t', str(site)] + ([str(router)] if router else []), stdout=log, stderr=log, env=env)
        try:
            for _ in range(100):
                try:
                    socket.create_connection(('127.0.0.1', port), .2).close()
                    break
                except OSError:
                    if p.poll() is not None:
                        raise RuntimeError('PHP server failed to start')
                    time.sleep(.04)
            yield port
        finally:
            p.terminate()
            p.wait()


def test(site, port, password):
    origin = f'http://127.0.0.1:{port}'
    cookie = ''

    def req(path, fields=None, origin_header=origin):
        conn = HTTPConnection('127.0.0.1', port, timeout=20)
        headers = {'Origin': origin_header, 'Cookie': cookie, 'Content-Type': 'application/x-www-form-urlencoded'}
        conn.request('GET' if fields is None else 'POST', path, None if fields is None else urlencode(fields), headers)
        response = conn.getresponse()
        result = response.status, dict(response.getheaders()), response.read().decode('utf-8')
        conn.close()
        return result

    def panel(path):
        status, _, body = req(path)
        assert status == 200, (path, status)
        p = Page(body)
        assert (p.nav, p.main, p.active) == (1, 1, 1), path
        assert all(tokens for method, tokens in p.forms if method == 'post'), ('Unprotected form', path)
        return p


    def check_row_deletion(kind, identifier):
        # Only disposable records created by this test are affected.
        url = '/vid/module.php?module='+kind
        directory = site/'data/modules'/kind
        index = directory/'list.dat'
        rows = index.read_bytes().splitlines()
        key = identifier.encode()
        position = next(i for i, row in enumerate(rows) if row.split(b'^',1)[0] == key)
        def form():
            return next(f for f in panel(url).form_fields if f.get('act')=='dell' and f.get('row')==str(position))
        old = form()
        # For events the index contains just the ID. Editing a body, biography
        # or metadata must invalidate a delete even when that line is unchanged.
        body = {
            'events':'content_'+identifier+'.dat', 'experts':'prev-'+identifier+'.dat',
            'newstape':'txt-'+identifier+'.dat', 'jobs':'txt-'+identifier+'.dat',
            'scientific':'txt-'+identifier+'.dat', 'documents':'txt-'+identifier+'.dat',
        }.get(kind)
        target = directory/body if body else index
        original = target.read_bytes()
        try:
            if body:
                changed = original+b'\\n'
            else:
                changed = original.replace(key+b'^',key+b'^Changed ',1)
            assert changed!=original,kind
            target.write_bytes(changed)
            assert req(url,old)[0]==409,kind
            assert target.read_bytes()==changed,kind
        finally:
            target.write_bytes(original)
        assert req(url,form())[0]==303,kind
        assert key not in [r.split(b'^',1)[0] for r in index.read_bytes().splitlines()],kind
        if body:
            assert not target.exists(),kind
        trash='/vid/files.php?act=trash'
        entries=list((directory/'trash').glob('*.json'))
        token=next(p.stem for p in entries if json.loads(p.read_text())['id']==identifier)
        restore=next(f for f in panel(trash).form_fields if f.get('trash_kind')==kind and f.get('trash_id')==token)
        assert req('/vid/files.php',{**restore,'csrf':'bad'})[0]==403,kind
        assert req('/vid/files.php',{**restore,'revision':'stale'})[0]==409,kind
        assert req('/vid/files.php',restore)[0]==303,kind
        assert key in [r.split(b'^',1)[0] for r in index.read_bytes().splitlines()],kind
        if body:
            assert target.read_bytes()==original,kind
        assert not (directory/'trash'/(token+'.json')).exists(),kind

    login_status, _, login_html = req('/vid/index.php')
    assert login_status == 200 and 'name="password_form"' in login_html, ('login',login_status,login_html[:140])
    assert 'newpassword.php' in login_html
    assert req('/vid/newpassword.php')[0] == 200
    assert req('/vid/newpassword.php',{'action':'reset','recovery':'invalid','password':'test','confirm':'test'},origin_header='https://invalid.example')[0] == 403
    assert req('/vid/modules.php')[0] == 403
    assert req('/modules/site-editor/draft.php',{'action':'read'})[0] == 403
    assert req('/modules/site-editor/format.php',{'action':'preview-record'})[0] == 403
    assert req('/modules/newstape/search.php')[0] == 403
    status, headers, body = req('/modules/sps-expert.contacts/send.php')
    assert (status, headers.get('Allow'), json.loads(body)) == (405, 'POST', {'ok':'M'})
    status, headers, body = req('/modules/newstape/upload-media.php', {})
    assert status == 403 and json.loads(body)['error']
    status, headers, _ = req('/vid/in.php', {'password_form': password})
    assert status == 303
    cookie = headers['Set-Cookie'].split(';')[0]
    dashboard = panel('/vid/index.php')
    csrf = dashboard.csrf
    ready_url='module.php?module=news-digest&filter=ready'
    sort_url='module.php?module=news-digest&act=cfg#digest-sorting'
    assert ready_url in dashboard.links and sort_url in dashboard.links
    panel('/vid/'+ready_url)
    assert 'aria-current="page">На согласовании</a>' in req('/vid/'+ready_url)[2]
    labels={'pending':'Входящие','ready':'На согласовании','published':'Опубликованные / каталоги','dismissed':'Отложенные','excluded':'Исключённые'}
    for state,label in labels.items():
        path='/vid/module.php?module=news-digest&filter='+state
        page=panel(path)
        html=req(path)[2]
        assert html.count('panel-context-subtabs')==1 and 'aria-label="Состояние материалов"' not in html
        assert html.index('panel-context-subtabs') < html.index('id="news-digest"') < html.index('class="digest-manual"')
        assert '<details class="digest-manual">' in html and 'aria-current="page">'+label+'</a>' in html
        for key in labels:
            href='module.php?module=news-digest&filter='+key
            assert page.links.count(href)==1, (state,href)
    assert 'aria-current="page">На согласовании</a>' in req('/vid/module.php?module=news-digest')[2]
    panel('/vid/'+sort_url.split('#')[0])
    sort_html=req('/vid/'+sort_url.split('#')[0])[2]
    assert 'id="digest-sorting"' in sort_html and 'name="sort_order"' in sort_html
    # Draft API does not touch the published index. All actions require authentication.
    draft_url='/modules/site-editor/draft.php'
    ctx=json.dumps(dict(kind='jobs',mode='new',id='',base=''))
    data=json.dumps(dict(content=['<p>Private draft</p>']))
    base={'csrf':csrf,'context':ctx}
    assert req(draft_url)[0] in (403,405)
    assert req(draft_url,{**base,'action':'read','csrf':''})[0]==403
    assert req(draft_url,{**base,'action':'read'})[0]==200
    before=(site/'data/modules/jobs/list.dat').read_bytes()
    status,_,body=req(draft_url,{**base,'action':'save','data':data,'revision':''})
    assert status==200,(status,body)
    token=json.loads(body)['revision']
    assert req(draft_url,{**base,'action':'save','data':data,'revision':''})[0]==409
    loaded=json.loads(req(draft_url,{**base,'action':'read'})[2])
    assert loaded['draft']['data']==json.loads(data) and loaded['revision']==token
    assert req(draft_url,{**base,'action':'save','revision':token,'data':json.dumps({'candidate_approved':['1']})})[0]==422
    assert (site/'data/modules/jobs/list.dat').read_bytes()==before
    assert req(draft_url,{**base,'action':'discard','revision':token})[0]==200
    assert json.loads(req(draft_url,{**base,'action':'read'})[2])['draft'] is None
    preview_url='/modules/site-editor/format.php'
    preview=dict(csrf=csrf,action='preview-record',context=ctx,selected='0',
                 data=json.dumps({'name_jobs':['Preview only'],'content':['<p>Unsaved body</p>']}))
    assert req(preview_url,{**preview,'csrf':''})[0]==403
    status,_,body=req(preview_url,preview)
    assert status==200,(status,body)
    model=json.loads(body)
    assert model['title']=='Preview only' and model['html']=='<p>Unsaved body</p>'
    assert (site/'data/modules/jobs/list.dat').read_bytes()==before
    assert json.loads(req(draft_url,{**base,'action':'read'})[2])['draft'] is None
    assert req(preview_url,{**preview,'data':json.dumps({'content':['<script>alert(1)</script>']})})[0]==422
    assert req(preview_url,{**preview,'selected':'1'})[0]==422
    stale_context=json.dumps(dict(kind='jobs',mode='edit',id='not-existing',base='a'*64))
    assert req(preview_url,{**preview,'context':stale_context})[0] in (409,422)
    page_context=json.dumps(dict(kind='page',mode='new',id='',base=''))
    page_data={'new_cfg_name':['Preview tabs'],'new_cfg_id_page':['preview-only'],'page_view':['tabs'],'editor':[''],
               'tab_title[]':['First','Second'],'tab_id[]':['first','second'],
               'tab_html[]':['<p>First content</p>','<p>Second content</p>'],
               'tab_blocks[]':['[]','[]'],'tab_appearance[]':['standard','standard'],'tab_uid[]':['','']}
    status,_,body=req(preview_url,{**preview,'context':page_context,'data':json.dumps(page_data),'selected':'1'})
    assert status==200,(status,body)
    model=json.loads(body)
    assert model['tabs']==['First','Second'] and model['selected']==1 and 'Second content' in model['html'] and 'First content' not in model['html']
    assert not (site/'data/pages/page_preview-only.dat').exists()
    assert 'license.php' not in dashboard.links and '/vid/license.php' not in dashboard.links
    assert req('/vid/license.php')[0] == 404
    registry = json.loads(subprocess.check_output([PHP, '-r', 'echo json_encode(require $argv[1]);',
                                                    str(site / 'system/module-registry.php')]))
    count = 0
    for name, module in registry.items():
        panel('/vid/modules.php?act=info&module='+name)
        if 'admin' not in module['hooks']:
            continue
        for view in ['index'] + module.get('views', []):
            url = f'/vid/module.php?module={name}&act={view}'
            if view in ('editor','edit'):
                links = [href for href in listing.links if parse_qs(urlsplit(href).query).get('act') == [view]]
                if not links:
                    continue
                url = urljoin('/vid/',links[0])
            page = panel(url)
            if view == 'index':
                listing = page
            count += 1

    # Every publication edit must present a current revision of metadata AND body.
    import re
    for kind in ('newstape','jobs','scientific','events'):
        url='/vid/module.php?module='+kind
        listing=panel(url)
        links=[href for href in listing.links if parse_qs(urlsplit(href).query).get('act')==['editor']]
        assert links,kind
        edit_url=urljoin('/vid/',links[0]);status,_,body=req(edit_url)
        assert status==200 and 'data-sps-editor' in body and '/modules/site-editor/editor-guard.js' in body and '/modules/site-editor/editor-drafts.js' in body,kind
        token=re.search(r'name="publication_revision" value="([a-f0-9]{64})"',body)
        id_field='nom_file' if kind=='events' else 'id_old'
        identifier=re.search(r'name="'+id_field+r'" value="([a-zA-Z0-9._-]+)"',body)
        assert token and identifier,kind
        fields={'act':'edblock','csrf':csrf,id_field:identifier.group(1)}
        assert req(url,fields)[0]==409,kind
        assert req(url,{**fields,'publication_revision':'invalid'})[0]==409,kind
        data=site/'data/modules'/kind
        metadata=data/('cfg_'+identifier.group(1)+'.dat' if kind=='events' else 'list.dat')
        original=metadata.read_bytes()
        try:
            if kind=='events':
                changed=original+b'\n'
            else:
                prefix=identifier.group(1).encode()+b'^'
                assert prefix in original,kind
                changed=original.replace(prefix,prefix+b'Revision test ',1)
            metadata.write_bytes(changed)
            assert req(url,{**fields,'publication_revision':token.group(1)})[0]==409,kind
            context=json.dumps(dict(kind=kind,mode='edit',id=identifier.group(1),base=token.group(1)))
            assert req(preview_url,dict(csrf=csrf,action='preview-record',context=context,data='{}',selected='0'))[0]==409,kind
            assert metadata.read_bytes()==changed,kind
        finally:
            metadata.write_bytes(original)

    # Shared publication editor: stable addresses, compatibility with old bookmarks,
    # create/edit/rename and reordering independent of ID, no timed JS navigation.
    definitions={
        'newstape':('id_news','name_news','data_news','id_old'),
        'jobs':('id_jobs','name_jobs',None,'id_old'),
        'scientific':('id_development','name_development','data_development','id_old'),
        'events':('id_event','name_event','data_event','nom_file'),
    }
    for kind,(id_field,title_field,date_field,old_field) in definitions.items():
        url='/vid/module.php?module='+kind
        listing=panel(url)
        links=[href for href in listing.links if parse_qs(urlsplit(href).query).get('act')==['editor']]
        assert links and all('id' in parse_qs(urlsplit(href).query) for href in links),kind
        assert req(url+'&act=editor&str=0')[0]==200,kind
        assert req(url+'&act=editor&id=missing-fixture-record')[0] in (404,409),kind
        assert req(url+'&act=editor&id=../bad')[0]==422,kind
        form=panel(url+'&act=add_block')
        fixture='editor-fixture-'+kind
        fields=dict(act='addblock',csrf=csrf,content='<p>Shared editor fixture</p>')
        fields.update({id_field:fixture,title_field:'Fixture & example'})
        if date_field: fields[date_field]='01.12.2026'
        if kind=='newstape': fields.update(news_owner=form.inputs['news_owner'],rss_candidate='',news_media_form='1')
        if kind=='jobs': fields['job_topic']='mines'
        if kind=='scientific': fields['link_prev']='/templates/sps-expert/assets/images/scientific/patent-natural-v4.webp'
        status,headers,body=req(url,fields)
        assert status==303 and parse_qs(urlsplit(headers['Location']).query).get('id')==[fixture],(kind,status,body[-1200:])
        edited=panel(url+'&act=editor&id='+fixture)
        assert edited.inputs[title_field]=='Fixture & example',kind
        assert edited.inputs[old_field]==fixture
        revised={**fields,'act':'edblock',old_field:fixture,'publication_revision':edited.inputs['publication_revision'],id_field:fixture+'-renamed',title_field:'Fixture updated'}
        if kind=='newstape': revised['news_owner']=edited.inputs['news_owner']
        status,headers,body=req(url,revised)
        assert status==303,(kind,status,body[-1200:])
        assert req(url+'&act=editor&id='+fixture)[0] in (404,409)
        assert panel(url+'&act=editor&id='+fixture+'-renamed').inputs[title_field]=='Fixture updated'
        assert req(url,revised)[0]==409,kind
        search=panel(url+'&q='+fixture)
        assert any(fixture+'-renamed' in href for href in search.links),kind
        check_row_deletion(kind,fixture+'-renamed')

    # Card revisions protect all four catalog editors, including requests
    # from forms with older field layouts.
    for kind in ('advantages','documents','gratitude','experts'):
        url='/vid/module.php?module='+kind
        listing=panel(url)
        links=[href for href in listing.links if parse_qs(urlsplit(href).query).get('act')==['editor']]
        assert links,kind
        edit=panel(urljoin('/vid/',links[0]))
        revision_name='profile_revision' if kind=='experts' else 'content_revision'
        assert edit.inputs.get(revision_name) and edit.inputs.get('id'),kind
        fields={'act':'edblock','id':edit.inputs['id'],'csrf':csrf}
        assert req(url,fields)[0]==409,kind
        assert req(url,{**fields,revision_name:'0'*64})[0]==409,kind

    # Catalog cards use one editor and stable identifiers. The old str bookmark
    # is accepted for reads only; writes do not depend on the list position.
    catalog_cases={
        'documents':{'name_doc':'Catalog fixture & document','link_doc':'','doc_group':'company','content':'<p>Fixture</p>','content_visibility':'hidden'},
        'advantages':{'txt_content':'Catalog fixture & competence','link_img':'','content_visibility':'hidden'},
        'gratitude':{'name_company':'Catalog fixture & review','link_img':'','link_file':''},
        'experts':{'name_experts':'Catalog Fixture Expert','speciality':'Fixture','qualification':'','job_title':'','area_activity':'','prev_content':'<p>Fixture</p>','show_data':'y','link_img':''},
    }
    for kind,fields in catalog_cases.items():
        url='/vid/module.php?module='+kind
        listing=panel(url)
        links=[href for href in listing.links if parse_qs(urlsplit(href).query).get('act')==['editor']]
        assert links and all('id' in parse_qs(urlsplit(href).query) for href in links),kind
        assert req(url+'&act=editor&str=0')[0]==200,kind
        assert req(url+'&act=editor&id=../bad')[0]==422,kind
        assert 'data-sps-catalog-editor' in req(url+'&act=add_block')[2]
        status,headers,body=req(url,dict(act='addblock',csrf=csrf,**fields))
        assert status==303,(kind,status,body[-1000:])
        identifier=parse_qs(urlsplit(headers['Location']).query)['id'][0]
        edit=panel(url+'&act=editor&id='+identifier)
        token='profile_revision' if kind=='experts' else 'content_revision'
        assert edit.inputs['id']==identifier and edit.inputs[token],kind
        title=next(iter(fields))
        assert edit.inputs[title]==fields[title],kind
        revised=dict(act='edblock',csrf=csrf,id=identifier,**fields)
        revised[token]=edit.inputs[token];revised[title]='Catalog fixture revised'
        status,headers,body=req(url,revised)
        assert status==303,(kind,status,body[-1000:])
        assert panel(url+'&act=editor&id='+identifier).inputs[title]=='Catalog fixture revised',kind
        assert req(url,revised)[0]==409,kind
        assert any(identifier in href for href in panel(url+'&q=Catalog+fixture+revised').links),kind
        check_row_deletion(kind,identifier)

    for path in ['pages.php', 'editor.php?new_page=on', 'files.php', 'bloks.php', 'modules.php', 'setting.php',
                 'setting.php?act=storage', 'setting.php?act=backups', 'setting.php?act=factor', 'setting.php?act=ai', 'notifications.php']:
        panel('/vid/'+path)

    # No automatic backup on dashboard access until the owner opts in.
    assert not list((site/'data/backups').glob('*.zip'))
    backup_url='/vid/setting.php?act=backups'
    _,_,backup_html=req(backup_url)
    assert 'name="enabled" value="1">' in backup_html
    assert backup_html.count('name="include[]"')==4
    def backup_form(enabled,selection,token=csrf):
        return [('action','save'),('csrf',token),('enabled',enabled)]+[('include[]',key) for key in selection]
    assert req(backup_url,backup_form('1',['images'],'bad'))[0]==403
    assert req(backup_url,backup_form('1',[]))[0]==422
    assert req(backup_url,backup_form('1',['unknown']))[0]==422
    assert req(backup_url,backup_form('1',['images','articles']))[0]==303
    policy=site/'data/private/backup-policy.json'
    assert json.loads(policy.read_text())=={'enabled':True,'include':['articles','images'],'keep_dates':7}
    assert 'name="enabled" value="1" checked' in req(backup_url)[2]
    assert req(backup_url,backup_form('0',['files']))[0]==303
    assert json.loads(policy.read_text())=={'enabled':False,'include':['files'],'keep_dates':7}
    assert req(backup_url,backup_form('0',['files'])+[('keep_dates','0')])[0]==303
    assert json.loads(policy.read_text())['keep_dates']==0
    assert req(backup_url,backup_form('0',['files'])+[('keep_dates','-1')])[0]==422
    panel('/vid/index.php')
    assert not list((site/'data/backups').glob('*.zip'))

    _,_,settings_html=req('/vid/setting.php')
    assert 'Проверка готовности к PHP 8.4' in settings_html and 'Среда PHP' in settings_html
    assert 'Проверка готовности к PHP 8.4' not in req('/')[2]
    import re
    assert '<select name="template">' not in settings_html
    theme_html=req('/vid/setting.php?act=theme')[2]
    select=re.search(r'<select name="template">(.*?)</select>',theme_html,re.S)
    assert select and re.findall(r'<option value="([^"]+)"',select.group(1))==['sps-expert','sps-expert-industrial','base-minimal']
    assert 'Выбрать шаблон' not in settings_html and 'name="name_template"' not in settings_html
    assert 'value="apply-template"' in theme_html and 'Применить' in theme_html
    revision=re.search(r'name="settings_revision" value="([a-f0-9]{64})"',theme_html).group(1)
    form=dict(act='apply-template',settings_revision=revision,csrf=csrf,template='sps-expert.home')
    assert req('/vid/setting.php',form)[0]==422
    assert req('/vid/setting.php',{**form,'template':'sps-expert','csrf':'bad'})[0]==403
    assert req('/vid/setting.php',{**form,'template':'sps-expert'})[0]==303
    assert req('/vid/setting.php?act=apply-template')[0]==405
    # Switching the theme changes presentation, never the shared content or layout IDs.
    theme_css='/templates/sps-expert-industrial/theme.css'
    public_paths=['/','/company','/laboratory','/expertise','/publications','/documents','/contacts','/search']
    for path in public_paths:
        status,_,body=req(path)
        assert status==200 and theme_css not in body, path
    before={p.relative_to(site).as_posix():hashlib.sha256(p.read_bytes()).hexdigest()
            for p in (site/'data/pages').glob('*.dat')}
    def select_theme(name):
        html=req('/vid/setting.php?act=theme')[2]
        rev=re.search(r'name="settings_revision" value="([a-f0-9]{64})"',html).group(1)
        assert req('/vid/setting.php',dict(act='apply-template',settings_revision=rev,csrf=csrf,template=name))[0]==303
    select_theme('sps-expert-industrial')
    for path in public_paths:
        status,_,body=req(path)
        assert status==200 and theme_css in body and 'sps-industrial-header' in body, path
        if path!='/':
            assert 'sps-title-band' in body and 'sps-industrial-hero' not in body, path
    redirect=req('/contacts?view=requisites')
    assert redirect[0]==301 and redirect[1]['Location']=='/contacts#requisites'
    assert 'data-copy-requisites' in req('/contacts')[2] and 'Справка с реквизитами' not in req('/contacts')[2]
    body=req('/')[2]
    assert 'sps-industrial-hero' in body and 'sps-industrial-card-grid' in body
    assert 'sps-industrial-facts' in body and 'sps-home-reviews' in body
    assert req(theme_css)[0]==200
    assert req('/templates/sps-expert-industrial/header.php')[0]==403
    assert req('/templates/sps-expert-industrial/home.php')[0]==403
    assert req('/modules/sps-expert-industrial/template.php')[0] in (403,404)
    assert before=={p.relative_to(site).as_posix():hashlib.sha256(p.read_bytes()).hexdigest()
                    for p in (site/'data/pages').glob('*.dat')}
    select_theme('base-minimal')
    base_css='/templates/base-minimal/style.css'
    for path in public_paths+['/news','/jobs','/scientific','/events']:
        status,_,body=req(path)
        assert status==200 and base_css in body and 'class="base-minimal"' in body, path
        assert 'sps-industrial-header' not in body and 'sps-industrial-hero' not in body and 'sps-masthead' not in body, path
        assert '/templates/sps-expert/compact.css' not in body and 'class="sps-pub-cover"' not in body, path
    assert req(base_css)[0]==200
    assert req('/templates/base-minimal/page.php')[0]==403
    assert req('/modules/base-minimal/template.php')[0] in (403,404)
    assert req('/modules/contact-inbox/send.php')[0]==405
    assert 'СПС-Экспертиза' not in req('/not-existing-neutral-page')[2]
    assert before=={p.relative_to(site).as_posix():hashlib.sha256(p.read_bytes()).hexdigest()
                    for p in (site/'data/pages').glob('*.dat')}
    select_theme('sps-expert')
    assert theme_css not in req('/')[2] and 'sps-industrial-hero' not in req('/')[2]
    assert 'Разработчик' not in req('/vid/modules.php?act=info&module=newstape')[2]
    assert '3shaga.ru' not in req('/vid/modules.php?act=info&module=file_manager')[2]
    for view in ['index','factor','pass']:
        page=panel('/vid/setting.php'+('' if view=='index' else '?act='+view))
        assert page.active_href=='setting.php' and page.section_links==['setting.php','setting.php?act=factor','setting.php?act=pass'] and page.section_active==1, view
    storage_routes=['setting.php?act=storage','setting.php?act=storage&view=upload',
                    'setting.php?act=text-files','setting.php?act=backups']
    storage_tabs=['modules.php?act=info&module=file_manager']+storage_routes
    for route in storage_routes:
        page=panel('/vid/'+route)
        assert page.active_href=='modules.php' and page.section_links==storage_tabs and page.section_active==1 and not page.storage_links, route
    for file in ('/robots.txt','/ads.txt','/.well-known/security.txt'):
        page=panel('/vid/setting.php?act=text-files&'+urlencode({'file':file}))
        assert page.section_links==storage_tabs and page.section_active==1
    assert req('/vid/setting.php?act=ai&view=unknown')[0]==404
    assert req('/vid/setting.php?act=storage&view=unknown')[0]==404
    assert req('/vid/setting.php?act=storage&view=overview',{'csrf':csrf})[0]==405
    _,_,overview_html=req('/vid/'+storage_routes[0])
    assert 'name="max_file_mib"' not in overview_html
    _,_,upload_html=req('/vid/'+storage_routes[1])
    assert 'name="max_file_mib"' in upload_html
    for modules,home in [
        (('newstape','news-digest','jobs','scientific','events','publication','telegram','max'),'module.php?module=newstape'),
        (('documents','experts','gratitude','advantages','snippets'),'module.php?module=documents'),
        (('contact-inbox',),'module.php?module=contact-inbox')]:
        baseline=panel('/vid/'+home)
        for module in modules:
            dest=panel('/vid/module.php?module='+module)
            assert dest.active_href==home and dest.section_links==baseline.section_links and dest.section_active==1,module
    module_list=panel('/vid/modules.php')
    group_links=['modules.php','modules.php?group=materials','modules.php?group=services','modules.php?group=structure']
    assert module_list.active_href=='modules.php' and module_list.section_links==group_links and module_list.section_active==1
    modules_html=req('/vid/modules.php')[2]
    assert 'Подключения и сервисы' in modules_html and 'class="module-rows"' not in modules_html
    for group,own,other in [('materials','newstape','telegram'),('services','telegram','documents'),('structure','file_manager','newstape')]:
        url='/vid/modules.php?group='+group
        group_panel=panel(url)
        body=req(url)[2]
        assert group_panel.section_links==group_links and group_panel.section_active==1
        assert 'class="module-state"' in body and 'class="sps-state-icon"' in body
        assert 'act=info&amp;module='+own in body and 'act=info&amp;module='+other not in body
        assert 'Настройки хранилища</a>' not in body and 'Настройки ИИ</a>' not in body
    assert 'Подключения и сервисы' in req('/vid/modules.php?group=unknown')[2]
    for name,definition in registry.items():
        for view in definition.get('technical',{}):
            details=panel('/vid/modules.php?act=info&module='+name)
            routes=definition.get('technical_routes',{})
            settings=panel('/vid/'+routes.get(view,'module.php?module='+name+('' if view=='index' else '&act='+view)))
            expected=['modules.php?act=info&module='+name]+[
                routes.get(v,'module.php?module='+name+('' if v=='index' else '&act='+v))
                for v in definition['technical']]
            assert details.active_href=='modules.php' and details.section_links==expected and details.section_active==1, name
            assert settings.active_href=='modules.php' and settings.section_links==expected and settings.section_active==1, (name,view)
            assert 'modules.php' not in settings.section_links, (name,view)
    assert 'name="sources"' not in req('/vid/module.php?module=news-digest')[2]
    assert 'name="sources"' in req('/vid/module.php?module=news-digest&act=sources')[2]
    assert 'name="include_words"' in req('/vid/module.php?module=news-digest&act=filters')[2]
    assert 'name="prompt_id"' in req('/vid/module.php?module=news-digest&act=prompts')[2]
    assert 'name="bot_token"' in req('/vid/module.php?module=news-digest&act=bot')[2]
    showcase_html=req('/vid/module.php?module=publication&act=cfg')[2]
    feeds_html=req('/vid/module.php?module=publication&act=feeds')[2]
    assert 'name="sections[news][enabled]"' in showcase_html and 'name="sections[jobs][pin]"' in showcase_html
    assert 'name="formats[]" value="rss"' in feeds_html and 'name="formats[]" value="json"' in feeds_html
    assert 'name="slug"' in feeds_html and 'name="footer[rss]"' in feeds_html
    assert 'name="map_news"' in req('/vid/module.php?module=mod.sitemap&act=cfg')[2]
    assert 'name="doc_company_description"' in req('/vid/module.php?module=documents&act=cfg')[2]
    assert 'name="review_home_order"' in req('/vid/module.php?module=gratitude&act=cfg')[2]
    assert 'name="people_order"' in req('/vid/module.php?module=experts&act=settings')[2]
    assert 'name="channel"' not in req('/vid/module.php?module=telegram')[2]
    assert 'name="channel"' in req('/vid/module.php?module=telegram&act=cfg')[2]
    assert 'name="requisites"' not in req('/vid/module.php?module=contact-inbox')[2]
    assert 'name="requisites"' in req('/vid/module.php?module=contact-inbox&act=requisites')[2]
    menu_list=panel('/vid/bloks.php')
    menu_add=panel('/vid/bloks.php?act=new_link&link_file=gorizont')
    assert menu_list.section_links==menu_add.section_links and menu_add.section_active==1
    assert req('/vid/module.php?module=mod.sitemap&act=sorting')[0]==404
    _,_,pages_html=req('/vid/pages.php')
    assert 'class="right_menu"' not in pages_html and 'class="sps-page-actions"' in pages_html
    assert 'Вывод страниц верхнего меню' not in pages_html
    find_pages = req('/vid/pages.php?'+urlencode({'act':'search','q':'кОнТаКт'}))
    assert find_pages[0] == 200 and 'editor.php?page=contacts' in find_pages[2]
    assert 'Системный раздел' in find_pages[2]
    assert req('/vid/pages.php',{'act':'dell','page':'contacts','csrf':csrf,'revision':'0'*64})[0]==409
    assert (site/'data/pages/page_contacts.dat').is_file()
    assert req('/vid/pages.php?act=dell&page=contacts')[0]==403

    # Native file manager and revision-protected text editor.
    path='/vid/files.php'
    assert 'data-resume-folder=' in req(path)[2]
    folder='../data/media'
    assert req(path,dict(act='new_dir',csrf=csrf,dir=folder,new_dir_name='Panel fixture'))[0]==303
    folder+='/Panel fixture'
    assert req(path,dict(act='new_file',csrf=csrf,dir=folder,new_file_name='Test.txt'))[0]==303
    file=folder+'/Test.txt'
    edit=panel(path+'?'+urlencode(dict(act='editor',dir=folder,file=file)))
    fields=dict(act='save_file',csrf=csrf,dir=folder,file=file,file_revision=edit.inputs['file_revision'],editor='New content')
    assert req(path,fields)[0]==303
    assert req(path,fields)[0]==409
    assert (site/'data/media/Panel fixture/Test.txt').read_text()=='New content'
    assert 'Test.txt' in req(path+'?'+urlencode(dict(dir=folder,q='test')))[2]
    assert req(path,dict(act='new_file',csrf=csrf,dir=folder,new_file_name='Test.txt'))[0]==409
    assert req(path,dict(act='renamefile',csrf=csrf,dir=folder,file=file,new_name_file='Renamed.txt'))[0]==303
    assert (site/'data/media/Panel fixture/Renamed.txt').read_text()=='New content'
    assert req(path,dict(act='renamefile',csrf=csrf,dir=folder,file=folder+'/Renamed.txt',new_name_file='Renamed.php'))[0]==422

    media = site/'data/media'/'panel-permissions.txt'
    media.write_text('Тест')
    media.chmod(0o600)
    assert req('/vid/files.php',{'act':'chmod','csrf':csrf,'obj[]':'../files/'+media.name})[0] == 303
    assert media.stat().st_mode & 0o777 == 0o644
    assert req('/vid/files.php',{'act':'dell','csrf':csrf,'obj[]':'../files/'+media.name})[0] == 303
    assert not media.exists()
    assert 'Корзина' in req('/vid/files.php?act=trash')[2]
    audit=req('/vid/files.php?act=audit')
    assert audit[0]==200 and 'Групп дублей' in audit[2],audit[2][-300:]
    entries=list((site/'data/private/media-trash').glob('*/entry.json'))
    entry=next(p for p in entries if json.loads(p.read_text())['relative']==media.name)
    trash_id=entry.parent.name
    assert req('/vid/files.php?act=trash_restore&trash_id='+trash_id)[0]==403
    assert req('/vid/files.php',{'act':'trash_restore','csrf':'bad','trash_id':trash_id})[0]==403
    assert (entry.parent/'payload').read_text()=='Тест'
    media.write_text('occupied')
    assert req('/vid/files.php',{'act':'trash_restore','csrf':csrf,'trash_id':trash_id})[0]==409
    assert media.read_text()=='occupied'
    media.unlink()
    assert req('/vid/files.php',{'act':'trash_restore','csrf':csrf,'trash_id':trash_id})[0]==303
    assert media.read_text()=='Тест'
    assert req('/vid/files.php',{'act':'dell','csrf':csrf,'obj[]':'../files/documents/safety.pdf'})[0]==409
    assert (site/'data/media/documents/safety.pdf').is_file()

    settings_url = '/vid/module.php?module=newstape'
    defaults = site/'data/modules/newstape/defaults.json'
    old_hash = hashlib.sha256(defaults.read_bytes()).hexdigest()
    fields = dict(act='addcfg', idPage='news', amt_news='3', name_rss='Тест ленты',
                  description_rss='Проверка', amt_rss='2', csrf=csrf)
    assert req(settings_url, fields)[0] == 200
    cfg = site/'data/modules/newstape/config.json'
    assert json.loads(cfg.read_bytes())['amt_rss'] == '2' and hashlib.sha256(defaults.read_bytes()).hexdigest() == old_hash
    for fields_bad, expected in [({**fields,'amt_rss':'wrong'},422),({**fields,'csrf':''},403)]:
        assert req(settings_url, fields_bad)[0] == expected
    assert json.loads(cfg.read_bytes())['amt_rss'] == '2'

    toggle = {'act':'switch','module':'indexnow','enable':'0','csrf':csrf}
    assert req('/vid/modules.php',toggle,origin_header='https://example.invalid')[0] == 403
    assert req('/vid/modules.php',{**toggle,'csrf':''})[0] == 403
    assert req('/vid/modules.php',toggle)[0] == 303
    assert req('/vid/module.php?module=indexnow')[0] == 404 and req('/vid/modules.php',toggle)[0] == 409
    assert req('/vid/modules.php',{**toggle,'enable':'1'})[0] == 303
    assert req('/vid/modules.php',{**toggle,'module':'newstape'})[0] == 409
    assert req('/vid/module.php?module=indexnow&act=clear')[0] == 403
    assert req('/vid/module.php?module=indexnow',{'act':'clear','csrf':csrf})[0] == 303
    for old_action in ['init','up','dell']:
        assert req('/vid/modules.php?act='+old_action)[0] == 405
    assert req('/vid/module.php?module=sps-expert&act=settings')[0] == 403
    assert req('/vid/module.php?module=sps-expert',{'act':'adddop'})[0] == 403
    theme='/vid/module.php?module=sps-expert'
    form=panel(theme+'&act=dop').inputs
    fields=dict(act='adddop',csrf=csrf,theme_revision=form['theme_revision'],blockUp='<meta name="theme-fixture">',blockDown='')
    assert req(theme,fields)[0]==303
    assert req(theme,fields)[0]==409
    assert 'theme-fixture' in req('/')[2]
    snippets='/vid/module.php?module=snippets'
    form=panel(snippets+'&act=add').inputs
    fields=dict(act='add2',csrf=csrf,revision=form['revision'],id='snippet-fixture',name='Test fragment',type='color',snippet_c='#112233')
    assert req(snippets,fields)[0]==303
    assert req(snippets,fields)[0]==409
    form=panel(snippets+'&act=edit&id=snippet-fixture').inputs
    edit=dict(act='edit2',csrf=csrf,revision=form['revision'],id=form['id'],old_id=form['old_id'],name='Updated fragment',snippet='#445566')
    assert req(snippets,edit)[0]==303
    assert req(snippets,edit)[0]==409
    form=panel(snippets+'&act=edit&id=snippet-fixture').inputs
    assert req(snippets,dict(act='dell',csrf=csrf,old_id=form['old_id'],revision=form['revision']))[0]==303
    assert req(snippets+'&act=edit&id=snippet-fixture')[0]==409
    assert req('/modules/sps-expert.home/send.php')[0] == 405
    for name, module in registry.items():
        for hook in module['hooks']:
            assert req(f'/modules/{name}/{hook}.php')[0] in (403, 404), (name,hook)
    assert 'sps-preset-catalog' in req('/vid/module.php?module=scientific&act=add_block')[2]
    ai_html=req('/vid/setting.php?act=ai')[2]
    prompt_html=req('/vid/setting.php?act=ai&view=prompts')[2]
    assert 'id="ai-connections"' in ai_html and 'id="ai-prompts"' not in ai_html
    assert 'id="ai-prompts"' in prompt_html and 'id="ai-connections"' not in prompt_html and 'value="digest"' not in prompt_html
    file_html=req('/vid/files.php?type=documents&order=size-desc')[2]
    assert 'name="type"' in file_html and 'name="ext"' in file_html and 'name="order"' in file_html
    assert req('/vid/newpassword.php',{'action':'issue','password':password,'csrf':'bad'})[0] == 403
    status,_,body=req('/vid/newpassword.php',{'action':'issue','password':password,'csrf':csrf})
    assert status==200
    import re
    match=re.search(r'[0-9A-F]{8}(?:-[0-9A-F]{8}){5}',body)
    assert match,'missing recovery code'
    recovery=match.group()
    assert recovery not in (site/'data/config/config.dat').read_text()
    assert req('/vid/out.php', {'csrf':csrf})[0] == 303
    cookie=''
    new_password=secrets.token_urlsafe(32)
    reset=dict(action='reset',recovery=recovery,password=new_password,confirm=new_password)
    assert req('/vid/newpassword.php',reset)[0]==200
    assert req('/vid/newpassword.php',reset)[0]==403
    assert req('/vid/in.php',{'password_form':password})[0]==403
    status,headers,_=req('/vid/in.php',{'password_form':new_password})
    assert status==303
    cookie=headers['Set-Cookie'].split(';')[0]
    assert req('/vid/modules.php')[0]==200
    print(f'OK: {len(registry)} module descriptions, {count} module screens, 12 administrative views, settings, switches and access checks.')


if __name__ == '__main__':
    with TemporaryDirectory(prefix='sps-panel-') as dirname:
        temp = Path(dirname)
        site = temp/'site'
        shutil.copytree(SOURCE, site, ignore=shutil.ignore_patterns('.git'))
        password = secrets.token_urlsafe(32)
        subprocess.run([PHP, str(site/'system/cli/admin-password.php')], input=password.encode(), check=True)
        cfgfile = site/'data/config/config.dat'
        cfg = json.loads(cfgfile.read_bytes())
        cfg.update(httpsRule=0, wwwRule=0)
        cfgfile.write_text(json.dumps(cfg))
        with server(site, temp) as port:
            test(site, port, password)
