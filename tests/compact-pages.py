import re
"""Exercise the section navigation and real editing forms on a disposable PHP installation."""
from pathlib import Path
from tempfile import TemporaryDirectory
from http.client import HTTPConnection
from urllib.parse import urlencode, quote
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
        self.forms = []
        self.current_form = None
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
        if name == 'form':
            self.current_form = {}
            self.forms.append(self.current_form)
        if name == 'input' and 'name' in a:
            if self.current_form is not None:
                self.current_form[a['name']] = a.get('value','')
            self.inputs[a['name']] = a.get('value','')
        if name == 'option' and 'selected' in a:
            self.options.append(a.get('value',''))


    def handle_endtag(self, name):
        if name == 'form':
            self.current_form = None


def workflows(site, port, password):
    cookie = ''
    origin = f'http://127.0.0.1:{port}'

    def request(path, form=None, status=200, accept="*/*", guest=False, headers=None):
        conn = HTTPConnection('127.0.0.1', port)
        try:
            conn.request('GET' if form is None else 'POST', path, urlencode(form, doseq=True) if form is not None else None,
                         {'Accept':accept,'Origin':origin, 'Content-Type':'application/x-www-form-urlencoded','Cookie':'' if guest else cookie, **(headers or {})})
            response = conn.getresponse()
            body = response.read().decode()
            assert response.status == status and 'Fatal error' not in body, (path,response.status,body[-140:])
            return Page(body),body,dict(response.getheaders())
        finally:
            conn.close()

    # Same-size atomic replacement with an unchanged mtime is a new entity.
    fixture = site/'data/media/etag-fixture.txt'
    replacement = fixture.with_name('etag-replacement.txt')
    try:
        fixture.write_bytes(b'first')
        old_stat = fixture.stat()
        _, body, headers = request('/files/etag-fixture.txt', guest=True)
        assert body == 'first'
        old_tag = headers['ETag']
        request('/files/etag-fixture.txt', guest=True, status=304, headers={'If-None-Match':old_tag})
        replacement.write_bytes(b'other')
        os.utime(replacement, ns=(old_stat.st_atime_ns, old_stat.st_mtime_ns))
        os.replace(replacement, fixture)
        assert fixture.stat().st_size == old_stat.st_size and fixture.stat().st_mtime_ns == old_stat.st_mtime_ns
        _, body, headers = request('/files/etag-fixture.txt', guest=True, headers={'If-None-Match':old_tag})
        assert body == 'other' and headers['ETag'] != old_tag
        request('/files/etag-fixture.txt', guest=True, status=304, headers={'If-None-Match':headers['ETag']})
    finally:
        fixture.unlink(missing_ok=True)
        replacement.unlink(missing_ok=True)
    home,home_html,_ = request('/')
    assert 'sps-home-reviews' in home_html and 'sps-review-scan' in home_html
    review_paths={f'/files/gratitude/gratitude_{i:03d}.pdf' for i in range(1,5)}
    def home_review():
        page,html,_=request('/')
        choices=set(page.links)&review_paths
        assert len(choices)==1 and html.count('<article class="sps-review">')==1
        choice=next(iter(choices))
        assert choice[:-4]+'.png' in html
        return choice
    assert len(set(home.links)&review_paths)==1
    home_review()
    assert 'href="/publications"' in home_html and '>Публикации</a>' in home_html
    for dest in ('company','laboratory','expertise','publications','documents','contacts'):
        assert '/'+dest in home.links
    # The seven main sections use the same title band and no breadcrumb link to the homepage.
    for section, title in {
        'company':'Компания',
        'laboratory':'Лаборатория неразрушающего контроля',
        'expertise':'Негосударственная экспертиза',
        'publications':'Публикации',
        'documents':'Документы',
        'contacts':'Контакты',
        'search':'Поиск'
    }.items():
        _,html,_=request('/'+section,guest=True)
        band=re.search(r'<header class="sps-title-band">(.*?)</header>',html,re.S)
        assert band and '<a ' not in band[1] and '<nav' not in band[1], section
        assert '<h1 class="sps-heading">'+title+'</h1>' in band[1], section
        assert 'compact.css?v=20261126-9' in html, section
    for section, tabs in {
        'company':['about','services','specialists','council','documents'], 'laboratory':['overview','objects','methods','activity','documents'],
        'expertise':['overview','procedure','materials','documents'],'publications':['news','jobs','scientific','events']
    }.items():
        for tab in tabs:
            page,body,_ = request('/'+section+'?tab='+tab)
            assert page.tabs == tabs and 'aria-current="page"' in body
            band=re.search(r'<header class="sps-title-band">(.*?)</header>',body,re.S)
            assert band and '<a ' not in band[1], (section,tab)
    # Walk every archive over ordinary HTTP, including the last page and its return link.
    for key,module in [('news','newstape'),('jobs','jobs'),('scientific','scientific'),('events','events')]:
        base='/'+key
        ids=[row.split('^')[0] for row in (site/'data/modules'/module/'list.dat').read_text().splitlines() if row]
        prefix=base+('/' if key=='events' else '?id-'+key+'=')
        expected=[prefix+item for item in reversed(ids)]
        current=base
        collected=[]
        for number in range(1,len(ids)+2):
            archive,html,_=request(current)
            collected.extend(href for href in archive.links if href.startswith(prefix))
            if number>1:
                assert 'rel="prev"' in html and ('?archive-page='+str(number)+'"') in html
            following=base+'?archive-page='+str(number+1)
            if following not in archive.links:
                break
            current=following
        assert collected==expected, (key,collected)
        overview,overview_html,_=request('/publications?tab='+key)
        assert overview_html.count('class="sps-feature sps-pub-feature"')==1
        assert 'aria-label="Путь по сайту"' not in overview_html
        assert '/'+key+'-rss.xml' in overview.links and '/'+key+'-feed.json' in overview.links
        if len(ids)>1:
            next_url='/publications?tab='+key+'&item-'+key+'=2'
            assert next_url in overview.links
            second,second_html,_=request(next_url)
            assert '2 / '+str(len(ids)) in second_html and '/publications?tab='+key in second.links
        _,archive_html,_=request(base)
        assert archive_html.count('class="sps-job-card sps-pub-card"')==min(5,len(ids))
        request(base+'?archive-page=0',status=404)
        request(base+'?archive-page=999999',status=404)
        if expected:
            detail,html,_=request(expected[0])
            assert html.count('<h1')==1 and base in detail.links and 'sps-story' in html
            assert '<p class="sps-heading">Публикации</p>' in html
            assert '<h1 class="sps-heading sps-title-detail">' in html
            band=re.search(r'<header class="sps-title-band">(.*?)</header>',html,re.S)
            assert band and '<a ' not in band[1] and '<nav' not in band[1]
    # Jobs: topic-specific image, filter, and pagination use the same row policy.
    _,job_story,_=request('/jobs?id-jobs=1709837078')
    assert '/images/jobs/tailings.webp' in job_story and 'Тематическая иллюстрация' not in job_story
    assert '/modules/jobs/default.jpg' not in job_story
    assert 'sps-thematic-photo' in job_story
    assert '/modules/jobs/default.jpg' not in (site/'data/modules/jobs/list.dat').read_text()
    _,shaft_story,_=request('/jobs?id-jobs=1708747282')
    assert '/images/jobs/shafts.webp' in shaft_story and 'sps-job-topic' not in shaft_story
    _,archive_html,_=request('/jobs')
    _,preview_html,_=request('/publications?tab=jobs')
    for html in (archive_html,preview_html):
        assert 'sps-job-filters' not in html and 'Тематическая иллюстрация' not in html
        assert 'sps-job-topic' not in html
    topic,topic_html,_=request('/jobs?topic=tailings')
    assert '/jobs?id-jobs=1709837078' in topic.links and '/jobs?id-jobs=1709836196' in topic.links
    assert '/jobs?id-jobs=1708747282' not in topic.links and 'sps-job-cards' in topic_html
    request('/jobs?topic=unknown',status=404)
    request('/jobs?topic%5B%5D=shafts',status=404)
    news,html,_=request('/news?id-news=1788816691')
    assert '/files/news/news_1788816691__07b32e2edf3fa15764babba79d4f20b8ce0f1fcb02dff1f268b67ef207088315.pdf' in news.links and 'Письмо от 02.09.2026' in html
    _,_,legacy_headers=request('/files/news/news_1788816691.pdf',status=302)
    assert legacy_headers['Location']=='/files/news/news_1788816691__07b32e2edf3fa15764babba79d4f20b8ce0f1fcb02dff1f268b67ef207088315.pdf'
    assert 'news-related' in html
    _,long_story,_=request('/news?id-news=1718301747')
    assert 'class="sps-story-text"' in long_story and long_story.count('/templates/sps-expert/reading.js')==1
    assert 'консервации' in long_story and 'publication.pravo.gov.ru' in long_story
    lab_html=request('/laboratory')[1]
    if (Path(__file__).resolve().parents[1]/'templates/sps-expert/assets/images/laboratory.webp').is_file():
        assert '/templates/sps-expert/assets/images/laboratory.webp' in lab_html
    hero_html=request('/')[1]
    assert re.search(r'<picture>.*?<img src="/templates/sps-expert/assets/images/(?:bg1|home/(?:underground|inspection))\.webp"',hero_html,re.S)
    assert re.search(r'href="/company"[^>]*>Компания</a>',hero_html)
    assert '/templates/sps-expert/assets/images/news/letter-minstroy.svg' in request('/news?id-news=1788816691')[1]
    scientific_html=request('/scientific?id-scientific=1770359134')[1]
    assert '/templates/sps-expert/assets/images/scientific/tunnel-natural-v4.webp' in scientific_html and 'Демонстрационная иллюстрация' in scientific_html
    assert '/templates/sps-expert/assets/images/scientific/tunnel-natural-v4.webp' in request('/scientific?id-scientific=1709833915')[1]
    search, search_html, _ = request('/search?q='+quote('маркшейдер')+'&kind=document',guest=True)
    assert '/files/documents/ml.pdf' in search.links, search_html
    _, hidden_search, _ = request('/search?q=04234109&kind=document',guest=True)
    assert '/files/documents/safety.pdf' not in hidden_search
    request('/search?q%5B%5D=a',status=400,guest=True)
    request('/search?kind=unknown&q=a',status=400,guest=True)
    assert 'name="robots" content="noindex,follow"' in search_html
    anchors,_,_ = request('/company?tab=services')
    assert all('service-'+str(i) in anchors.ids for i in (1,2,3,5,6)) and 'service-4' not in anchors.ids
    for path in ('/','/company?tab=services','/services','/documents'):
        _,public_html,_=request(path,guest=True)
        assert '04234109' not in public_html and 'экспертизы промышленной безопасности' not in public_html.lower() and 'экспертиза промышленной безопасности' not in public_html.lower() and 'экспертизу промышленной безопасности' not in public_html.lower(),path
    request('/files/documents/safety.pdf',status=404,guest=True)
    assert 'Негосударственная экспертиза результатов инженерных изысканий' in request('/company?tab=services')[1]
    assert 'Проведение неразрушающего контроля' in request('/services')[1]
    _,services_html,_=request('/company?tab=services')
    assert 'sps-services-detail' in services_html
    assert '<h2>Компетенции</h2>' not in services_html and 'Подробный перечень услуг' not in services_html
    assert services_html.count('id="service-1"')==1 and services_html.count('id="service-6"')==1
    assert '<summary>Научно-техническое сопровождение изысканий, проектирования и строительства</summary>' in services_html
    assert '<summary>Теоретические и экспериментальные исследования в области геомеханики</summary>' in services_html
    assert 'Полный перечень работ и услуг' not in services_html and 'Специалисты компании</a> ·' not in services_html
    assert 'Проведение неразрушающего контроля' in services_html
    assert '<summary>Аудит и консалтинг</summary>' in services_html
    assert 'Анализ исходных данных, проектной и технической документации' in services_html
    _,about_html,_=request('/company?tab=about')
    _,staff_html,_=request('/company?tab=specialists')
    assert 'Научные школы и кадровый потенциал' in about_html
    assert 'Научные школы и преемственность' in about_html
    assert 'Научные школы и кадровый потенциал' not in staff_html
    assert 'Научные школы и преемственность' not in staff_html
    assert '<summary>Аудит и консалтинг</summary>' in request('/services')[1]
    profiles,_,_ = request('/company?tab=council')
    assert '/experts/kirienko-yurij-anatolevich' in profiles.links
    request('/laboratory?tab=missing', status=404)
    request('/documents?group=missing', status=404)
    for section, expected in [('laboratory','lnk.pdf'),('expertise','negos_ing.pdf')]:
        _, _, redirect = request('/documents?group='+section,status=302)
        assert redirect['Location']=='/'+section+'?tab=documents'
        local, _, _ = request('/'+section+'?tab=documents')
        pdf = '/files/documents/'+expected
        assert pdf not in request('/documents')[0].links and pdf in local.links
        assert section in request('/contacts?topic='+section)[0].options
    assert '/files/documents/negos_ing.pdf' not in request('/laboratory?tab=documents')[0].links
    assert '9729305247' in request('/contacts')[1]
    _, reply, _ = request('/modules/sps-expert.contacts/send.php',dict(topic='expertise',your_name='Тест',your_email='a@example.test',your_number='123456',your_comment='Проверка'))
    assert json.loads(reply)['ok'] == 'S'
    assert any('Тема: Негосударственная' in json.dumps(json.loads(p.read_text()),ensure_ascii=False)
               for p in (site/'data/modules/contact-inbox').glob('*.dat') if p.stem != 'settings')

    _, notice, _ = request('/modules/sps-expert.contacts/send.php',dict(browser_form='1',topic='laboratory',your_name=''),accept='text/html')
    assert 'Введите имя.' in notice and '/contacts?topic=laboratory' in notice

    doc_page,doc_html,_=request('/documents')
    global_docs=doc_page.links
    assert doc_html.count('class="sps-doc-section-link"') == 3
    # Destination rows are ordinary links, styled with the same title and marker
    # rule as document disclosures. No fake expandable descriptions.
    assert doc_html.count('class="sps-doc-section-link"><a href=') == 3
    css=(site/'templates/sps-expert/compact.css').read_text()
    for selector in (':is(.sps-inner,.sps-home-main) details>summary',
                     ':is(.sps-inner,.sps-home-main) .sps-document-title',
                     '.sps-inner .sps-documents>li>strong',
                     '.sps-inner .sps-documents .sps-doc-section-link>a[href]'):
        assert selector in css and selector+'::before' in css
    assert ':is(.sps-inner,.sps-home-main) details[open]>summary::before{' in css
    assert doc_html.count('class="sps-documents"') == 1
    for dest in ('company','laboratory','expertise'):
        assert '/'+dest+'?tab=documents' in global_docs
    assert '/files/documents/statute.pdf' in global_docs
    assert '/files/documents/lnk_pas.pdf' not in global_docs and '/files/documents/reg.pdf' not in global_docs
    presentation='/files/documents/presentation.pdf'
    reference='/files/documents/ref.pdf'
    assert presentation not in request('/company?tab=about')[0].links and presentation in request('/company?tab=documents')[0].links
    company_docs,company_html,_=request('/company?tab=documents')
    assert [url for url in company_docs.links if url.startswith('/files/documents/')]==[presentation,'/files/documents/order_nts.pdf']
    static_row=re.search(r'<div class="sps-document-static-title"[^>]*>.*?<strong[^>]*>Презентация компании</strong></div>',company_html,re.S)
    assert static_row and '<svg aria-hidden="true" focusable="false"' in static_row.group(0)
    assert 'color:var(--sps-navy,#182263)' in static_row.group(0)
    assert '<summary>Презентация компании</summary>' not in company_html
    assert 'Презентационные материалы ООО «СПС-Экспертиза»' not in company_html
    assert 'Лицензии и разрешительные документы' not in company_html
    assert not any(url.startswith('/files/gratitude/') for url in company_docs.links)
    assert '/files/documents/statute.pdf' not in request('/company?tab=about')[0].links
    assert '/reviews' in home.links
    reviews_page,reviews_html,_=request('/reviews',guest=True)
    assert 'sps-reviews-archive' in reviews_html and reviews_html.count('<article class="sps-review">')==4
    for number in ('001','002','003','004'):
        assert '/files/gratitude/gratitude_'+number+'.pdf' in reviews_page.links
    assert not any(url.startswith('/files/gratitude/') for url in request('/company?tab=about')[0].links)
    assert '/reviews' in request('/sitemap.xml')[1]
    request('/reviews/invalid',status=404,guest=True)
    assert reference in request('/publications?tab=jobs')[0].links and reference in request('/jobs')[0].links
    assert reference not in global_docs and reference not in request('/publications?tab=scientific')[0].links
    requisites, requisites_html, _ = request('/contacts')
    assert '/contacts?view=requisites' not in requisites.links and 'Справка с реквизитами' not in requisites_html
    assert requisites.ids.count('requisites')==1 and requisites_html.count('data-copy-requisites')==1
    assert '9729305247' in requisites_html and 'data-requisite-name' in requisites_html and 'data-requisite-fields' in requisites_html
    assert requisites_html.count('/templates/sps-expert/reading.js')==1
    _,_,legacy_headers=request('/contacts?view=requisites',status=301)
    assert legacy_headers['Location']=='/contacts#requisites'
    _, missing_html, _ = request('/this-page-does-not-exist',status=404,guest=True)
    assert 'Страница не найдена' in missing_html and 'action="/search"' in missing_html and 'noindex,follow' in missing_html
    staff,html,_=request('/company?tab=specialists')
    assert 'Pleshko.png' in html and 'Kirienko.png' in html and 'avatar.png' not in html
    assert '/experts/ermak-anton-aleksandrovich/documents' in staff.links
    assert 'МС-Э-4-25-10398' in request('/experts/ermak-anton-aleksandrovich/documents')[1]
    assert 'МС-Э-4-25-10398' not in request('/experts/ermak-anton-aleksandrovich')[1]
    assert 'Документы специалиста пока не опубликованы' in request('/experts/kirienko-yurij-anatolevich/documents')[1]
    assert 'id="expert-preview"' not in request('/experts/ermak-anton-aleksandrovich/documents')[1]
    request('/experts/ermak-anton-aleksandrovich/invalid',status=404)

    _,_,hdr = request('/vid/in.php',{'password_form':password},303)
    cookie = hdr['Set-Cookie'].split(';')[0]
    text_form='/vid/setting.php?act=text-files&file=%2Frobots.txt'
    fields=request(text_form)[0].inputs
    original=(site/'data/config/site-files/robots.txt').read_text()
    robots='User-agent: *\nAllow: /\nDisallow: /vid/\n'
    request(text_form,{**fields,'body':robots},303)
    assert request('/robots.txt',guest=True)[1]==robots
    request(text_form,{**fields,'body':original},409)
    request(text_form,{**request(text_form)[0].inputs,'body':original,'csrf':''},403)
    request('/ads.txt',status=404,guest=True)
    for path in ['/ads.txt','/.well-known/security.txt']:
        url='/vid/setting.php?act=text-files&'+urlencode({'file':path})
        value='Contact: mailto:team@example.test' if path.endswith('security.txt') else '# Example'
        request(url,{**request(url)[0].inputs,'body':value},303)
        assert request(path,guest=True)[1]==value
    request(text_form,{**request(text_form)[0].inputs,'body':original},303)
    assert (site/'data/config/site-files/robots.txt').read_text()==original
    upload='/modules/file_manager/upload.php'
    assert 'data-resume-folder=' in request('/vid/files.php')[1]
    assert 'data-resume-folder=' in request('/vid/iframefiles.php?pick=file')[1]
    def send_chunk(params,chunk=None,auth=True,want=200):
        boundary=secrets.token_hex(14)
        pieces=[]
        for k,v in params.items():
            pieces.append((f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n').encode())
        if chunk is not None:
            pieces.extend([(f'--{boundary}\r\nContent-Disposition: form-data; name="chunk"; filename="block"\r\nContent-Type: application/octet-stream\r\n\r\n').encode(),chunk,b'\r\n'])
        pieces.append(f'--{boundary}--\r\n'.encode())
        conn=HTTPConnection('127.0.0.1',port)
        try:
            conn.request('POST',upload,b''.join(pieces),{'Content-Type':'multipart/form-data; boundary='+boundary,
                'Cookie':cookie if auth else '', 'Origin':origin})
            response=conn.getresponse()
            body=response.read()
            assert response.status==want,(response.status,body[:120])
            return json.loads(body) if want==200 else None
        finally: conn.close()
    def send_news_file(news_id,filename,content,mime,kind='file',want=201,owner='a'*32):
        boundary=secrets.token_hex(14)
        pieces=[]
        for key,value in {'kind':kind,'csrf':fields['csrf'],'news_id':news_id,'news_owner':owner}.items():
            pieces.append((f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n').encode())
        pieces.extend([(f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="{filename}"\r\nContent-Type: {mime}\r\n\r\n').encode(),content,b'\r\n'])
        pieces.append(f'--{boundary}--\r\n'.encode())
        conn=HTTPConnection('127.0.0.1',port)
        try:
            conn.request('POST','/modules/newstape/upload-media.php',b''.join(pieces),{
                'Content-Type':'multipart/form-data; boundary='+boundary,'Cookie':cookie,'Origin':origin})
            response=conn.getresponse()
            body=response.read()
            assert response.status==want,(response.status,body[:200])
            return json.loads(body)
        finally: conn.close()
    news_id='upload-naming'
    pdf=(site/'data/media/documents/order_nts.pdf').read_bytes()
    first=send_news_file(news_id,'Письмо № 1.pdf',pdf,'application/pdf')
    assert first['path']=='/files/news/news_upload-naming__aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.pdf' and first['name']=='Письмо № 1.pdf'
    second=send_news_file(news_id,'notes.txt',b'News attachment\n','text/plain')
    assert second['path']=='/files/news/news_upload-naming__aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa_2.txt'
    third=send_news_file(news_id,'another.pdf',pdf+b'\n% second version','application/pdf')
    assert third['path']=='/files/news/news_upload-naming__aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa_3.pdf'
    again=send_news_file(news_id,'renamed.pdf',pdf,'application/pdf',want=200)
    assert again['path']==first['path']
    image=send_news_file(news_id,'cover.jpg',(site/'modules/newstape/default.jpg').read_bytes(),'image/jpeg',kind='image')
    assert image['path']=='/files/news/news_upload-naming__aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa_4.jpg'
    assert (site/'data/media/news/news_upload-naming__aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.pdf').read_bytes()==pdf
    assert (site/'data/media/news/news_upload-naming__aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa_2.txt').read_bytes()==b'News attachment\n'
    invalid=send_news_file(news_id+'/../other','invalid.pdf',pdf,'application/pdf',want=422)
    assert 'ID новости' in invalid['error'] and not (site/'data/media/news/other.pdf').exists()
    renamed=send_news_file('changed.address','more.txt',b'Renamed news\n','text/plain')
    assert renamed['path']=='/files/news/news_upload-naming__'+'a'*32+'_5.txt'
    other=send_news_file(news_id+'_2','copy.pdf',pdf,'application/pdf',owner='b'*32)
    assert other['path']=='/files/news/news_upload-naming_2__'+'b'*32+'.pdf'
    block=262144
    data=('Engineering log 12345.\n'*30000).encode()
    chunks=[data[i:i+block] for i in range(0,len(data),block)]
    signature=hashlib.sha256(b''.join(hashlib.sha256(x).digest() for x in chunks)).hexdigest()
    spec={'csrf':fields['csrf'],'name':'sample.txt','folder':'experts','size':len(data),'signature':signature}
    def resume(mode,offset=0,chunk=None,**kwargs):
        return send_chunk({**spec,'resume':mode,'offset':offset},chunk,**kwargs)
    dest=site/'data/media/experts/sample.txt'
    resume('status',auth=False,want=403)
    assert resume('status')['offset']==0
    assert resume('append',0,chunks[0])['offset']==block
    assert not dest.exists()
    assert resume('append',0,chunks[0])['offset']==block
    partial=site/'data/temp/partial-uploads'
    parts=list(partial.glob('*.part'))
    assert len(parts)==1
    with parts[0].open('ab') as interrupted:
        interrupted.write(chunks[1][:31])
    assert resume('status')['offset']==block and parts[0].stat().st_size==block
    # A fresh page and connection use the same file fingerprint to recover the confirmed offset.
    request('/vid/files.php')
    assert resume('status')['offset']==block
    for i,c in enumerate(chunks[1:],1):
        reply=resume('append',i*block,c)
    assert reply=={'offset':len(data),'done':True} and dest.read_bytes()==data
    assert resume('append',(len(chunks)-1)*block,chunks[-1])['done']
    # Recover the case where publish succeeded before temporary cleanup.
    parts[0].write_bytes(data)
    assert resume('status')=={'offset':len(data),'done':True}
    assert not parts[0].exists() and dest.read_bytes()==data
    assert not list(partial.glob('*.part'))
    def visibility(section):
        page,_,_=request('/vid/pages.php')
        return next(f for f in page.forms if f.get('act')=='visibility' and f.get('page')==section)

    for module in ('advantages','documents'):
        assert 'Скрыто на сайте' in request('/vid/module.php?module='+module)[1]
    def card_visibility(url,position,page=None):
        page=page or request(url)[0]
        return next(f for f in page.forms if f.get('act')=='visibility' and f.get('row')==str(position))

    # Hide/restore each competence using the current signed action revision.
    adv='/vid/module.php?module=advantages'
    adv_path=site/'data/modules/advantages/list.dat'
    for position,anchor in enumerate(('service-1','service-2','service-3','service-4','service-5','service-6')):
        row=adv_path.read_text().splitlines()[position]
        if '^hidden^' in row: continue
        listing=request(adv)[0]
        stale=request(adv+'&act=editor&str='+str(position))[0].inputs
        csrf=listing.inputs['csrf']
        fields={**card_visibility(adv,position,listing),'content_visibility':'hidden','csrf':csrf}
        request(adv,fields,303)
        hidden_page,hidden_html,_=request('/company?tab=services',guest=True)
        assert anchor not in hidden_page.ids
        if anchor=='service-6':
            assert '<summary>Аудит и консалтинг</summary>' not in hidden_html
            assert 'Анализ исходных данных, проектной и технической документации' not in hidden_html
        assert '#'+anchor not in request('/',guest=True)[1]
        request(adv,fields,409)
        request(adv,{**stale,'act':'edblock','content_visibility':'public'},409)
        fields=card_visibility(adv,position)
        request(adv,{**fields,'content_visibility':'public'},303)
        assert anchor in request('/company?tab=services',guest=True)[0].ids
    add_form=request(adv+'&act=add_block')[0].inputs
    request(adv,dict(act='addblock',csrf=add_form['csrf'],txt_content='Проверочная компетенция',link_img='',content_visibility='hidden'),303)
    rows=adv_path.read_text().splitlines()
    new=rows[-1];new_id=new.split('^')[0]
    assert '^hidden^' in new
    query='/search?'+urlencode({'q':'Проверочная компетенция','kind':'page'})
    assert 'Найдено материалов: 0' in request(query,guest=True)[1]
    for path in ('/','/company?tab=services','/services'):
        assert 'Проверочная компетенция' not in request(path,guest=True)[1]
    fields=card_visibility(adv,len(rows)-1)
    request(adv,{**fields,'content_visibility':'public'},303)
    for path in ('/','/company?tab=services','/services'):
        assert 'Проверочная компетенция' in request(path,guest=True)[1]
    assert '/company?tab=services#competence-'+new_id in request('/',guest=True)[0].links
    assert '<details class="sps-fold" id="competence-'+new_id+'"><summary>Проверочная компетенция</summary>' in request('/company?tab=services',guest=True)[1]
    assert '/company?tab=services' in request(query,guest=True)[0].links
    # Cached PDF text is not a permission grant: hidden licenses remain absent,
    # and changing visibility takes effect without rebuilding the cache.
    subprocess.run([panel.PHP,'-r',"""require $argv[1].'/system/storage/pdf-search.php';
foreach (['ml.pdf'=>'publicpdfneedle','safety.pdf'=>'hiddenpdfneedle'] as $name=>$text) {
    $source=sps_pdf_search_source($argv[1],'documents/'.$name);
    if (!$source) exit(1);
    sps_storage_atomic(sps_pdf_search_dir($argv[1],true).'/'.$source['key'].'.txt',$text);
}""",str(site)],check=True)
    pdf_query='/search?q=publicpdfneedle&kind=document'
    assert '/files/documents/ml.pdf' in request(pdf_query,guest=True)[0].links
    assert 'Найдено материалов: 0' in request('/search?q=hiddenpdfneedle&kind=document',guest=True)[1]
    doc_url='/vid/module.php?module=documents'
    doc_path=site/'data/modules/documents/list.dat'
    pos=next(i for i,line in enumerate(doc_path.read_text().splitlines()) if '/files/documents/ml.pdf' in line)
    toggle=card_visibility(doc_url,pos)
    request(doc_url,{**toggle,'content_visibility':'hidden'},303)
    assert 'Найдено материалов: 0' in request(pdf_query,guest=True)[1]
    toggle=card_visibility(doc_url,pos)
    request(doc_url,{**toggle,'content_visibility':'public'},303)
    assert '/files/documents/ml.pdf' in request(pdf_query,guest=True)[0].links
    admin_pages='/vid/pages.php'
    assert 'pages.php#page-visibility' not in request('/vid/index.php')[0].links
    page_list,page_html,_=request(admin_pages)
    assert 'id="page-visibility"' in page_html
    visibility_forms=[x for x in page_list.forms if x.get('act')=='visibility']
    assert len(visibility_forms)==len({x.get('page') for x in visibility_forms})
    with (site/'data/navigation/links_gorizont.dat').open('a') as f:
        f.write('\nhttp<||>/expertise?tab=documents<||>Документы экспертизы<||>\n')
    toggle=visibility('expertise')
    assert toggle['display']=='hide'
    request(admin_pages,{**toggle,'csrf':''},403)
    request(admin_pages,toggle,403,guest=True)
    request(admin_pages+'?'+urlencode(toggle),status=403)
    request(admin_pages,toggle,303)
    request(admin_pages,toggle,409)
    assert '/expertise' not in request('/',guest=True)[0].links
    assert '/expertise?tab=documents' not in request('/',guest=True)[0].links
    request('/expertise',status=404,guest=True)
    request('/expertise?tab=materials',status=404,guest=True)
    request('/expertise?tab=documents',status=404,guest=True)
    assert '/expertise' not in request('/sitemap.xml',guest=True)[1]
    assert '/files/documents/negos_ing.pdf' not in request('/documents',guest=True)[0].links
    request('/documents?group=expertise',status=404,guest=True)
    assert 'expertise' not in request('/contacts?topic=expertise',guest=True)[0].options
    assert 'Страница скрыта на сайте' in request('/vid/editor.php?page=expertise')[1]
    assert 'Порядок проведения' in request('/expertise')[1]
    assert '/files/documents/lnk.pdf' in request('/laboratory?tab=documents',guest=True)[0].links
    show_again=visibility('expertise')
    assert show_again['display']=='show'
    request(admin_pages,show_again,303)
    assert '/expertise' in request('/',guest=True)[0].links
    assert '/expertise?tab=documents' in request('/sitemap.xml',guest=True)[1]
    assert '/files/documents/negos_ing.pdf' in request('/expertise?tab=documents',guest=True)[0].links

    request(admin_pages,visibility('documents'),303)
    request('/documents',status=404,guest=True)
    for section, filename in [('company','order_nts.pdf'),('laboratory','lnk.pdf'),('expertise','negos_ing.pdf')]:
        assert '/files/documents/'+filename in request('/'+section+'?tab=documents',guest=True)[0].links
    request(admin_pages,visibility('documents'),303)

    council_pdf='/files/documents/order_nts.pdf'
    conn=HTTPConnection('127.0.0.1',port)
    try:
        conn.request('GET',council_pdf)
        response=conn.getresponse()
        assert response.status==200 and response.read().startswith(b'%PDF-')
    finally:
        conn.close()
    assert request('/company?tab=documents',guest=True)[0].links.count(council_pdf)==1
    assert request('/documents?group=council',guest=True,status=302)[2]['Location']=='/company?tab=documents'
    assert council_pdf not in request('/documents')[0].links
    assert council_pdf not in request('/laboratory?tab=documents',guest=True)[0].links
    assert '/files/documents/negos_ing.pdf' not in request('/company?tab=documents',guest=True)[0].links

    edit='/vid/editor.php'
    inp=request(edit+'?new_page=on')[0].inputs
    fields=dict(act='add',new_page='on',csrf=inp['csrf'],page='sample',new_cfg_id_page='sample',new_cfg_name='Пробная',
                new_cfg_title='Пробная',new_cfg_keywords='',new_cfg_description='',new_cfg_show='1',new_cfg_module='no/module',
                new_cfg_template='def/template',in_sitemap='1',editor='<p>Первый текст</p>',page_view='tabs',
                **{'tab_title[]':['Обзор','Контроль'],'tab_id[]':['overview','methods'],'tab_html[]':['<p>Первый текст</p>','<p>Методы образца</p>']})
    request(edit, fields,303)
    assert 'Методы образца' in request('/sample?tab=methods')[1]
    assert '/sample?tab=methods' in request('/sitemap.xml')[1]
    revisions=request(edit+'?page=sample')[0].inputs
    rev=revisions['article_revision'];fields['page_revision']=revisions['page_revision']
    fields.pop('new_page')
    request(edit,{k:v for k,v in fields.items() if k!='page_revision'},409)
    request(edit,{**fields,'article_revision':rev,'tab_id[]':['same','same']},409)
    fields['article_revision']=rev
    fields['tab_html[]'][1]='<p>Обновленные методы</p>'
    request(edit,fields,303)
    request(edit,fields,409)
    assert 'Обновленные методы' in request('/sample?tab=methods')[1]
    revisions=request(edit+'?page=sample')[0].inputs
    rev=revisions['article_revision'];fields['page_revision']=revisions['page_revision']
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

    # Editing a hidden page must preserve its display state and original access rules.
    revisions=request(edit+'?page=sample')[0].inputs
    rev=revisions['article_revision'];fields['page_revision']=revisions['page_revision']
    request(edit,{**fields,'new_cfg_show':'2','article_revision':rev},303)
    request(admin_pages,visibility('sample'),303)
    request(edit,{**fields,'new_cfg_show':'2','article_revision':rev},409)
    revisions=request(edit+'?page=sample')[0].inputs
    rev=revisions['article_revision'];fields['page_revision']=revisions['page_revision']
    request(edit,{**fields,'new_cfg_show':'2','article_revision':rev},303)
    assert visibility('sample')['display']=='show'
    revisions=request(edit+'?page=sample')[0].inputs
    rev=revisions['article_revision'];fields['page_revision']=revisions['page_revision']
    request(edit,{**fields,'dub':'1','new_cfg_id_page':'sample-copy','new_cfg_show':'1','article_revision':rev},303)
    request('/sample-copy',status=404,guest=True)
    request(admin_pages,visibility('sample'),303)
    request('/sample',status=404,guest=True)
    assert (site/'data/pages/cfg_sample.dat').read_text().split('<||>')[4]=='2'

    show='/vid/module.php?module=publication'
    info=request(show)[0].inputs
    jobs=(site/'data/modules/jobs/list.dat').read_text().splitlines()[0].split('^')[0]
    picks=dict(act='showcase',jobs=jobs,scientific='',inn='9729305247',kpp='',ogrn='1217700072402',
               csrf=info['csrf'],revision=info['revision'])
    request(show,picks,303)
    request(show,picks,409)
    assert '/jobs?id-jobs='+jobs in request('/publications?tab=jobs')[0].links
    home_review()
    assert 'gratitude' not in json.loads((site/'data/modules/sps-expert/showcase.dat').read_text())
    assert '/news?id-news=' in request('/publications')[1]
    inbox='/vid/module.php?module=contact-inbox&act=requisites'
    form=request(inbox)[0].inputs
    request(inbox,dict(csrf=form['csrf'],revision=form['revision'],requisites='1',inn='9729305247',kpp='123456789',ogrn='1217700072402'))
    assert '123456789' in request('/contacts')[1]
    home_review()

    experts='/vid/module.php?module=experts'
    people=site/'data/modules/experts'
    person=(people/'list.dat').read_text().splitlines()[0].split('^')[0]
    def expert_form():
        fields=request(experts+'&act=editor&id='+person)[0].inputs
        fields={k:v for k,v in fields.items() if not k.startswith('credential_') and k!='material_refs[]'}
        fields.update(prev_content=(people/('prev-'+person+'.dat')).read_text(),area_activity='',act='edblock',has_materials='1')
        return fields
    base='/experts/'+person
    form=expert_form()
    assert 'МС-Э-22-23-13903' in request(base+'/documents')[1]
    scans=site/'data/media/experts'
    shutil.copyfile(site/'data/media/documents/order_nts.pdf',scans/'test-scan.pdf')
    scan='/files/experts/test-scan.pdf'
    details={'credential_title[]':['Учебная запись','Черновик'], 'credential_number[]':['T-123','D-124'],
             'credential_period[]':['2024–2027',''], 'credential_file[]':[scan,''], 'credential_visible[]':['1','0']}
    request(experts,{**form,**details,'credential_file[]':['/files/unknown.pdf','']},422)
    request(experts,{**form,**details,'material_refs[]':['jobs:'+jobs]},303)
    request(experts,{**form,**details},409)
    assert '/jobs?id-jobs='+jobs in request(base)[0].links
    personal,body,_=request(base+'/documents',guest=True)
    assert body.count('aria-label="Карточка специалиста"')==1 and 'id="expert-preview"' in body
    assert 'id="expert-preview"' not in request(base)[1]
    assert scan in personal.links and 'T-123' in body and 'D-124' not in body
    assert scan not in request('/documents')[0].links and scan not in request('/company?tab=documents')[0].links
    assert 'T-123' not in request('/experts/kirienko-yurij-anatolevich/documents')[1]
    assert base+'/documents' in request('/sitemap.xml')[1]
    request(experts,{**expert_form(),**details,'credential_visible[]':['0','0']},303)
    assert scan not in request(base+'/documents')[0].links and base+'/documents' not in request('/sitemap.xml')[1]
    request(scan,status=404,guest=True)
    request('/vid/media-preview.php?'+urlencode({'path':scan}),status=403,guest=True)
    assert '/jobs?id-jobs='+jobs not in request(base)[0].links
    # A pre-upgrade form never removes or republishes structured documents.
    old_form=expert_form()
    old_form.pop('expert_documents_form')
    request(experts,old_form,303)
    assert 'T-123' in request(experts+'&act=editor&id='+person)[1] and 'T-123' not in request(base+'/documents')[1]
    create=expert_form()
    create.update(act='addblock',name_experts='Ёлкин Игорь',link_img='/files/experts/Kirienko.png')
    request(experts,{**create,**details},303)
    assert 'Kirienko.png' in request('/experts/elkin-igor')[1] and scan in request('/experts/elkin-igor/documents')[0].links
    request(experts,{**create,**details},409)
    form=expert_form()
    request(experts,{**form,'link_img':''},303)
    assert 'Pleshko.png' not in request(base)[1] and 'пока не опубликованы' in request(base+'/documents')[1]
    assert (scans/'test-scan.pdf').is_file()

    form=request(inbox)[0].inputs
    request(inbox,dict(csrf=form['csrf'],revision=form['revision'],requisites='1',inn='9729305247',kpp='123456789',ogrn='1217700072402',requisites_file=scan))
    assert scan in request('/contacts')[0].links
    form=request(inbox)[0].inputs
    request(inbox,dict(csrf=form['csrf'],revision=form['revision'],requisites='1',inn='9729305247',kpp='123456789',ogrn='1217700072402',requisites_file=''))
    assert '/contacts?view=requisites' not in request('/contacts')[0].links and '123456789' in request('/contacts')[1]

    docs='/vid/module.php?module=documents'
    form=request(docs+'&act=editor&str=0')[0].inputs
    form.update(act='edblock',doc_group='expertise',content='Проверка категории')
    request(docs,form,303)
    assert 'Проверка категории' in request('/expertise?tab=documents')[1]
    assert 'Проверка категории' not in request('/laboratory?tab=documents')[1]
    request(docs,{**form,'doc_group':'council'},409)
    form=request(docs+'&act=editor&str=0')[0].inputs
    request(docs,{**form,'act':'edblock','doc_group':'council','content':'Проверка категории'},303)
    assert 'Проверка категории' in request('/company?tab=documents')[1]
    assert 'Проверка категории' not in request('/expertise?tab=documents')[1]

    # A company page saved with custom tabs in the previous release acquires the documents tab once.
    company_file=site/'data/pages/page_company.dat'
    legacy=json.loads((site/'data/pages/page_sample.dat').read_text())
    legacy.pop('composition_version',None)
    legacy['page_view']='tabs'
    legacy['page_tabs']=[dict(id='team',title='Команда',html='<p>Авторский текст</p>')]
    company_file.write_text(json.dumps(legacy,ensure_ascii=False))
    before=request('/company?tab=documents',guest=True)[0]
    assert before.tabs==['team','documents'] and council_pdf in before.links
    revisions=request(edit+'?page=company')[0].inputs
    rev=revisions['article_revision'];fields['page_revision']=revisions['page_revision']
    request(edit,{**fields,'page':'company','new_cfg_id_page':'company','article_revision':rev,
                  'tab_title[]':['Команда'],'tab_id[]':['team'],'tab_html[]':['<p>Авторский текст</p>']},303)
    assert request('/company',guest=True)[0].tabs==['team']
    request('/company?tab=documents',status=404,guest=True)
    # Insert two future events in the test copy with publication times opposite to their occurrence order.
    # Neutralize shipped current events so content additions cannot win this fixture.
    edir=site/'data/modules/events'
    for existing in (edir/'list.dat').read_text().splitlines():
        cfg=edir/('cfg_'+existing+'.dat')
        data=re.sub(r'\$data_event="[^"]*"',lambda _: '$data_event="01.01.2020"',cfg.read_text())
        cfg.write_text(data)
    first=(edir/'list.dat').read_text().splitlines()[0]
    from datetime import datetime,timedelta,timezone
    tomorrow=datetime.now(timezone.utc).date()+timedelta(days=2)
    for offset in (5,1):
        key='future-'+str(offset)
        day=(tomorrow+timedelta(days=offset)).strftime('%d.%m.%Y')
        data=(edir/('cfg_'+first+'.dat')).read_text()
        data=re.sub(r'\$data_event="[^"]*"',lambda _: '$data_event="'+day+'"',data)
        (edir/('cfg_'+key+'.dat')).write_text(data)
        (edir/('content_'+key+'.dat')).write_text('Анонс')
        with (edir/'list.dat').open('a') as f: f.write(key+'\n')
    assert '/events/future-1' in request('/publications?tab=events')[0].links


if __name__ == '__main__':
    panel.PHP = shutil.which(sys.argv[1] if len(sys.argv)>1 else 'php') or os.path.abspath(sys.argv[1])
    with TemporaryDirectory() as temp_name:
        temp=Path(temp_name)
        site=temp/'site'
        shutil.copytree(ROOT,site,ignore=shutil.ignore_patterns('.git','__pycache__'))
        password=secrets.token_urlsafe(32)
        subprocess.run([panel.PHP,str(site/'system/cli/admin-password.php')],input=password.encode(),check=True)
        cfgfile=site/'data/config/config.dat'
        cfg=json.loads(cfgfile.read_bytes())
        cfg.update(httpsRule=0,wwwRule=0)
        cfgfile.write_text(json.dumps(cfg))
        router=temp/'router.php'
        router.write_text("""<?php
$root=$_SERVER['DOCUMENT_ROOT'];$url=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (preg_match('~^/(?:data(?:/|$)|\\.sps-migration-)~i',rawurldecode($url))) {http_response_code(403);return;}
if (!in_array($url,['/','/robots.txt','/ads.txt','/.well-known/security.txt'],true) && is_file($root.$url)) return false;
chdir($root);
if ($url==='/sitemap.xml') require 'modules/publication/serve.php';
else require 'index.php';
""")
        with panel.server(site,temp,router) as port: workflows(site,port,password)
    print('OK: news media naming and batches, text file editing, interrupted and resumed multipart upload, whole-page hide/restore, restricted access, council documents, section tabs, public archives, document placement, staff photos and credentials, requisites, contact topic, picks, nearest event and CMS tab editing.')
