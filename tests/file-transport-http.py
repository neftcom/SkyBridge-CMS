#!/usr/bin/env python3
"""Exercise real multipart and file responses on an isolated local PHP server."""
from pathlib import Path
import hashlib
import http.client
import json
import shutil
import socket
import subprocess
import tempfile
import time

root = Path(__file__).resolve().parents[1]
php = shutil.which('php')
if not php:
    print('BLOCKED: PHP executable required for file HTTP transport.')
    raise SystemExit(1)

from native_runtime import require_native_sqlite
require_native_sqlite(root)

with tempfile.TemporaryDirectory(prefix='cms-file-http-') as name:
    site = Path(name)
    (site/'data').mkdir()
    fixture = subprocess.run([php,'-r','''define('DR',$argv[1]);require $argv[2];require_once $argv[3];
$db=cms_db();cms_transaction($db,static function(PDO $db){cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','test',1,1)");cms_query($db,"INSERT INTO core_site_owner(singleton,account_id) VALUES(1,1)");});
$a=fixture_media($db,'library/original.txt','0123456789');$b=fixture_media($db,'editor/page/controlled.txt','private');echo json_encode([$a['address'],$b['address']]);''',str(site),str(root/'tests/media-record-fixture.php'),str(root/'system/core/owner.php')],capture_output=True,text=True,check=True)
    original, controlled = json.loads(fixture.stdout)
    (site/'protected.txt').write_bytes(b'0123456789')
    router = site/'router.php'
    router.write_text('''<?php
define('DR',__DIR__);$GLOBALS['status']='admin';
require ''' + json.dumps(str(root/'system/core/files.php')) + ''';
require_once ''' + json.dumps(str(root/'system/storage/media-http.php')) + ''';
$route=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
try {
    if (str_starts_with($route,'/files/')) {sps_serve_media(DR,$route);return;}
    if ($route==='/preview') {sps_serve_media(DR,''' + json.dumps('/files/'+controlled) + ''',true);return;}
    if ($route==='/protected') {
        cms_file_http_serve_regular(DR.'/protected.txt',['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store',
            'Content-Disposition'=>cms_file_http_disposition('attachment','Файл.txt')],$_SERVER['REQUEST_METHOD']);return;
    }
    if ($route==='/lookup') {
        $node=cms_media_admin_node(cms_media_location('library/'.($_GET['name']??''),null,'media-admin'));
        $data=$node?['url'=>cms_media_url(cms_media_record_address($node))]:null;
    } elseif ($route==='/batch') $data=sps_media_store_batch(DR.'/data/media/library',$_FILES['file']??[]);
    elseif ($route==='/editor') {$result=cms_file_store_context('admin',['scope'=>'page','kind'=>'file'],$_FILES['file']??[]);http_response_code($result['status']);$data=$result['data'];}
    elseif ($route==='/resume') $data=sps_resume_receive($_POST,$_FILES['chunk']??[]);
    elseif ($route==='/prepare') {
        $in=cms_file_http_upload_source($_FILES['file']??[],16);
        try {$p=CmsFilePreparedSource::prepare($in,16,true);$data=['bytes'=>$p->bytes,'sha256'=>$p->sha256];}finally{fclose($in);}
    } else {http_response_code(404);return;}
    header('Content-Type: application/json');echo json_encode($data,JSON_THROW_ON_ERROR);
} catch(Throwable $e) {http_response_code($e instanceof LengthException?413:($e instanceof InvalidArgumentException?422:500));echo get_class($e).': '.$e->getMessage();}
''', encoding='utf-8')
    try:
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
    except OSError:
        print('BLOCKED: local socket unavailable for file HTTP transport.')
        raise SystemExit(1)
    with (site/'server.log').open('w+') as log:
        server = subprocess.Popen([php,'-d','display_errors=0','-S',f'127.0.0.1:{port}',str(router)], cwd=site, stdout=log, stderr=log)
        n = 0
        def req(path, method='GET', headers=None, body=None):
            c = http.client.HTTPConnection('127.0.0.1',port,timeout=5)
            try:
                c.request(method,path,body=body,headers=headers or {})
                r=c.getresponse();return r.status,{k.lower():v for k,v in r.getheaders()},r.read()
            finally: c.close()
        def check(ok,label):
            global n
            assert ok,label
            n+=1
        def post(path,fields=None,files=()):
            boundary='cms-file-fixture-boundary'
            pieces=[]
            for k,v in (fields or {}).items():
                pieces.extend([f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n'.encode(),str(v).encode(),b'\r\n'])
            for field,filename,content in files:
                pieces.extend([f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"; filename="{filename}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode(),content,b'\r\n'])
            pieces.append(f'--{boundary}--\r\n'.encode())
            return req(path,'POST',{'Content-Type':f'multipart/form-data; boundary={boundary}'},b''.join(pieces))
        try:
            for _ in range(60):
                if server.poll() is not None: break
                try:
                    req('/missing');break
                except OSError: time.sleep(.05)
            else: raise RuntimeError('PHP fixture did not start.')
            if server.poll() is not None:
                log.seek(0);raise RuntimeError('PHP fixture exited: '+log.read())
            url='/files/'+original
            def lookup(name):
                code,_,body=req('/lookup?name='+name)
                assert code==200,body
                return json.loads(body)
            def body_of(name):
                entry=lookup(name)
                return req(entry['url'])[2] if entry else None
            code,h,b=req(url);check(code==200 and b==b'0123456789' and h['content-length']=='10','public full');etag=h['etag']
            code,h,b=req(url,'HEAD');check(code==200 and not b and h['content-length']=='10','public HEAD')
            code,h,b=req(url,headers={'Range':'bytes=2-4'});check(code==206 and b==b'234' and h['content-range']=='bytes 2-4/10','public range')
            code,h,b=req(url,headers={'Range':'bytes=-3'});check(code==206 and b==b'789','suffix range')
            code,h,b=req(url,headers={'Range':'bytes=99-'});check(code==416 and not b and h['content-range']=='bytes */10','range failure')
            code,h,b=req(url,headers={'If-None-Match':etag,'Range':'bytes=0-1'});check(code==304 and not b,'conditional before range')
            code,h,b=req(url,headers={'If-Range':etag,'Range':'bytes=0-1'});check(code==200 and b==b'0123456789','weak If-Range full response')
            code,h,b=req('/files/'+controlled,headers={'If-None-Match':'*'});check(code==404 and not b,'controlled missing grant cannot return 304')
            code,h,b=req('/preview');check(code==200 and b==b'private' and h['cache-control']=='private, no-store','explicit preview')
            code,h,b=req('/protected',headers={'Range':'bytes=0-1','If-None-Match':'*'});check(code==200 and b==b'0123456789' and 'accept-ranges' not in h and '%D0%A4' in h['content-disposition'],'protected body and filename')
            code,h,b=post('/batch',files=[('file[]','one.txt',b'ordinary upload\n'),('file[]','two.txt',b'another upload\n')]);check(code==200 and all(x['saved'] for x in json.loads(b)),'actual ordinary multipart batch')
            check(body_of('one.txt')==b'ordinary upload\n','ordinary file bytes')
            code,h,b=post('/batch',files=[('file','one.txt',b'collision\n')]);check(code==200 and not json.loads(b)[0]['saved'] and body_of('one.txt')==b'ordinary upload\n','exclusive publish')
            code,h,b=post('/batch',files=[('file','fake.png',b'not an image\n')]);check(code==200 and not json.loads(b)[0]['saved'] and lookup('fake.png') is None,'staged MIME validation')
            editor=b'editor attachment\n';code,h,b=post('/editor',files=[('file','named.txt',editor)]);check(code==201,'editor initial upload');path=json.loads(b)['path']
            code,h,b=post('/editor',files=[('file','another.txt',editor)]);check(code==200 and json.loads(b)['path']==path,'editor digest dedup')
            resumed=b'resumed upload\n';signature=hashlib.sha256(hashlib.sha256(resumed).digest()).hexdigest()
            form={'resume':'status','name':'resume.txt','folder':'library','size':len(resumed),'signature':signature}
            code,h,b=post('/resume',form);check(code==200 and json.loads(b)=={'offset':0,'done':False},'resume status')
            form.update(resume='append',offset=0)
            code,h,b=post('/resume',form,[('chunk','chunk.bin',b'x')]);check(code==422,'incomplete chunk rejected')
            code,h,b=post('/resume',form,[('chunk','chunk.bin',resumed)]);check(code==200 and json.loads(b)=={'offset':len(resumed),'done':True},'resume complete')
            check(body_of('resume.txt')==resumed,'resumed bytes')
            code,h,b=post('/resume',form,[('chunk','chunk.bin',resumed)]);check(code==200 and json.loads(b)['done'],'lost response retry')
            code,h,b=post('/prepare',files=[('file','f.txt','Привет'.encode())]);check(code==200 and json.loads(b)['bytes']==12,'real upload staging UTF-8')
            code,h,b=post('/prepare',files=[('file','f.txt',b'\xff')]);check(code==422,'invalid UTF-8 rejected')
            code,h,b=post('/prepare',files=[('file','f.txt',b'x'*17)]);check(code==413,'actual bytes over limit')
            code,h,b=post('/prepare',{'tmp_name':str(router)});check(code==422,'no forged uploaded path')
        finally:
            server.terminate()
            try: server.wait(timeout=5)
            except subprocess.TimeoutExpired: server.kill();server.wait()
        print(f'PASS: {n} real HTTP file transport, multipart, resume and visibility checks (local fixture, not native CMS acceptance).')
