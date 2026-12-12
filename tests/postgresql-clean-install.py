#!/usr/bin/env python3
"""Exercise fresh installation with restricted logins on a disposable TLS PostgreSQL cluster."""
import argparse
import concurrent.futures
import json
import os
from pathlib import Path
import secrets
import runpy
import shutil
import socket
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
ADMIN, OWNER, RUNTIME = 'qa_admin', 'site_owner', 'site_runtime'


def run(php, bindir, work, browser=False, sqlite_php=None, archive=None, sha256=None):
    web = runpy.run_path(str(ROOT / 'tests/postgresql-web.py'))
    env = {k: v for k, v in os.environ.items() if not k.startswith('PG')}
    pg_env = {k: v for k, v in env.items() if k != 'LD_LIBRARY_PATH'}
    distribution = work / 'site'
    fixture_root = ROOT
    if archive:
        from clean_package_fixture import unpack
        fixture_root = work / 'clean-archive'
        unpack(archive, sha256, fixture_root)
    shutil.copytree(fixture_root, distribution, ignore=shutil.ignore_patterns('.git', '.github', 'downloads', 'tests', 'docs'))
    entry = distribution / 'system/cli/init-site.php'
    passwords = {role: secrets.token_hex(24) for role in (ADMIN, OWNER, RUNTIME)}

    def command(args, *, environ=pg_env, stdin=None, check=True):
        return subprocess.run(list(map(str, args)), env=environ, input=stdin, cwd=work,
                              text=True, capture_output=True, timeout=120, check=check)

    def pg(tool, *args, **kw):
        return command([bindir / tool, *args], **kw)

    def sql(statement, database='postgres'):
        result = pg('psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-w', '-d', database,
                    '-U', ADMIN, environ=dict(pg_env, PGPASSWORD=passwords[ADMIN]), stdin=statement)
        return result.stdout.strip()

    def install(mode, target, receipt=None, *, succeeds=True):
        role = RUNTIME if mode == 'verify' else OWNER
        args = [php, entry, '--postgresql-schema', mode, target]
        if receipt is not None:
            args.append(receipt)
        result = command(args, environ=env, stdin=passwords[role] + '\n', check=False)
        if succeeds:
            if result.returncode:
                raise RuntimeError(f'{mode} failed: {result.stderr.strip()}')
            return json.loads(result.stdout)
        if not result.returncode or result.stdout:
            raise RuntimeError(f'{mode} accepted an invalid installation')

    # All listeners, secrets, certificates and database files belong to this temporary cluster.
    root_cert = work / 'ca.crt'
    command(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1',
             '-subj', '/CN=Fresh Install Test CA',
             '-addext', 'basicConstraints=critical,CA:TRUE,pathlen:0',
             '-addext', 'keyUsage=critical,keyCertSign,cRLSign',
             '-keyout', 'ca.key', '-out', root_cert])
    command(['openssl', 'req', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=127.0.0.1',
             '-keyout', 'server.key', '-out', 'server.csr'])
    (work / 'extensions').write_text('basicConstraints=critical,CA:FALSE\n'
        'keyUsage=critical,digitalSignature,keyEncipherment\nsubjectAltName=IP:127.0.0.1\n'
        'extendedKeyUsage=serverAuth\nsubjectKeyIdentifier=hash\nauthorityKeyIdentifier=keyid,issuer\n')
    command(['openssl', 'x509', '-req', '-in', 'server.csr', '-CA', root_cert, '-CAkey', 'ca.key',
             '-CAcreateserial', '-days', '1', '-extfile', 'extensions', '-out', 'server.crt'])
    (work / 'server.key').chmod(0o600)
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    pwfile = work / 'admin-password'
    pwfile.write_text(passwords[ADMIN] + '\n')
    pwfile.chmod(0o600)
    pg('initdb', '-D', 'data', '--encoding=UTF8', '--no-locale', '--auth=scram-sha-256',
       '--username=' + ADMIN, '--pwfile=' + str(pwfile))
    pwfile.unlink()
    (work / 'data/pg_hba.conf').write_text('hostssl all all 127.0.0.1/32 scram-sha-256\n')
    with (work / 'data/postgresql.conf').open('a') as f:
        f.write(f"\nlisten_addresses='127.0.0.1'\nport={port}\nunix_socket_directories=''\nssl=on\n"
                f"ssl_cert_file='{work}/server.crt'\nssl_key_file='{work}/server.key'\n")
    connection = dict(PGHOST='127.0.0.1', PGPORT=str(port), PGSSLROOTCERT=str(root_cert), PGSSLMODE='verify-full')
    pg_env.update(connection)
    env.update(connection)
    try:
        start = pg('pg_ctl', '-D', 'data', '-l', 'server.log', '-w', 'start', check=False)
        if start.returncode:
            raise RuntimeError(start.stderr + (work / 'server.log').read_text())
        for role in (OWNER, RUNTIME):
            sql(f"CREATE ROLE {role} LOGIN PASSWORD '{passwords[role]}'")
        core_ddl = None
        custom = {'mode': 'manual', 'modules': ['news-digest'], 'component_settings': {
            'core:language': {'version': 1, 'values': {'digest': 'de'}},
            'module:news-digest': {'version': 1, 'values': {'sort_order': 'oldest'}}}}
        selections=[('clean_basic', {'mode':'manual'}), ('clean_veda', {'mode':'theme','theme':'veda'}), ('clean_custom',custom)]
        if browser:
            selections.append(('clean_accounts',{'mode':'manual','modules':['ai-chat','payments'],'module_pages':[
                {'slug':'offers','module':'payments','title':'Offers','config':{'payment_view':'catalog'}},
                {'slug':'messages','module':'ai-chat','title':'Messages','config':{}}]}))
        for dbname, choice in selections:
            sql(f'CREATE DATABASE {dbname} OWNER {OWNER} TEMPLATE template0')
            sql(f'REVOKE ALL ON DATABASE {dbname} FROM PUBLIC; GRANT CONNECT ON DATABASE {dbname} TO {OWNER},{RUNTIME}')
            sql('REVOKE ALL ON SCHEMA public FROM PUBLIC', dbname)
            target = work / (dbname + '.json')
            target.write_text(json.dumps(dict(host='127.0.0.1', port=port, database=dbname, owner=OWNER,
                                              runtime=RUNTIME, choice=choice)))
            receipt = work / (dbname + '-review.json')
            exists = "SELECT to_regnamespace('cms_site') IS NOT NULL"
            preview = install('preview', target)
            assert preview['context']['schema'] == 70 and sql(exists, dbname) == 'f'
            if choice['mode'] == 'theme':
                template = json.loads((fixture_root / 'templates/veda/template.json').read_text())
                manual_target = work / 'same-modules.json'
                manual = dict(mode='manual', blocks=list(template['setup']['core_blocks']),
                              modules=list(reversed(preview['context']['modules'])))
                manual_target.write_text(json.dumps({**json.loads(target.read_text()), 'choice': manual}))
                assert install('preview', manual_target) == preview, 'Template changed physical schema'
                # The manifest and the equivalent manual selection must accept the same receipt.
                target = manual_target
            receipt.write_text(json.dumps({**preview, 'reference': {**preview['reference'], 'schema_sha256': '0'*64}}))
            install('prepare', target, receipt, succeeds=False)
            assert sql(exists, dbname) == 'f'
            receipt.write_text(json.dumps(preview))
            if dbname == 'clean_basic':
                sql('CREATE TABLE public.keep_data(n int); INSERT INTO public.keep_data VALUES (42)', dbname)
                install('prepare', target, receipt, succeeds=False)
                assert sql('SELECT n FROM public.keep_data', dbname) == '42' and sql(exists, dbname) == 'f'
                sql('DROP TABLE public.keep_data', dbname)
                # PostgreSQL arbitrates competing claims on the same fresh database.
                with concurrent.futures.ThreadPoolExecutor(2) as pool:
                    jobs = [pool.submit(install, 'prepare', target, receipt) for _ in range(2)]
                assert sum(job.exception() is None for job in jobs) == 1
            else:
                assert install('prepare', target, receipt) == preview
            assert install('verify', target, receipt) == preview
            # Core DDL is invariant. PostgreSQL may add internal constraint triggers on
            # core tables when module-owned foreign keys refer to those tables.
            dump = pg('pg_dump', '-w', '-U', ADMIN, '-d', dbname, '--schema-only',
                      '--no-comments', '--no-owner', '--no-acl', '--table=cms_site.core_*',
                      environ=dict(pg_env, PGPASSWORD=passwords[ADMIN])).stdout
            ddl = [line for line in dump.splitlines() if not line.startswith(('\\restrict ', '\\unrestrict '))]
            if core_ddl is None:
                core_ddl = ddl
            assert core_ddl == ddl, 'Core table definitions changed with module selection'
            tables = sql("SELECT count(*) FROM pg_tables WHERE schemaname='cms_site'", dbname)
            modules = sql('SELECT count(*) FROM cms_site.core_module_schema', dbname)
            assert int(modules) == len(preview['context']['modules'])
            assert (int(modules) > 0) == (dbname != 'clean_basic')
            assert sql('SELECT count(*) FROM cms_site.core_schema_migrations', dbname) == '0'
            assert sql('SELECT count(*) FROM cms_site.core_database_updates', dbname) == '0'
            install('prepare', target, receipt, succeeds=False)
            assert install('verify', target, receipt) == preview
            site_target = work / (dbname + '.json')
            settings = work / 'site-settings.json'
            email = 'owner@example.test'
            origin = f"https://127.0.0.1:{web['local_port']()}" if dbname in ('clean_veda','clean_accounts') else 'https://example.test'
            language = 'sa' if dbname == 'clean_basic' else 'en'
            settings.write_text(json.dumps(dict(title='Test & site', email=email.upper(), origin=origin, language=language)))
            site_password = secrets.token_hex(18)
            def configure(password=site_password, *, success=True, proof=receipt):
                result = command([php, entry, '--postgresql-site', site_target, proof, settings], environ=env,
                                 stdin=passwords[RUNTIME] + '\n' + password + '\n', check=False)
                if site_password in result.stdout + result.stderr or passwords[RUNTIME] in result.stdout + result.stderr:
                    raise RuntimeError('Site setup disclosed a credential')
                if success:
                    if result.returncode:
                        raise RuntimeError(f'Site configuration failed: {result.stderr.strip()}')
                    return json.loads(result.stdout)
                if not result.returncode or result.stdout:
                    raise RuntimeError('Invalid site configuration accepted')

            configure('short', success=False)
            legacy_file = distribution / 'data/config/module-state.dat'
            legacy_file.write_text('{}')
            try:
                configure(success=False)
            finally:
                legacy_file.unlink()
            assert sql('SELECT count(*) FROM cms_site.core_accounts', dbname) == '0'
            assert sql('SELECT count(*) FROM cms_site.core_records', dbname) == '0'

            assert sql('SELECT count(*) FROM cms_site.core_pages', dbname) == '0'
            assert sql('SELECT count(*) FROM cms_site.core_named_roles', dbname) == '0'
            if dbname == 'clean_custom':
                with concurrent.futures.ThreadPoolExecutor(2) as pool:
                    jobs = [pool.submit(configure) for _ in range(2)]
                completed = [job.result() for job in jobs if job.exception() is None]
                assert len(completed) == 1, 'Expected exactly one completed installation'
                result = completed[0]
            else:
                result = configure()
            template_id = choice.get('theme', 'base-minimal')
            assert result['theme'] == template_id and result['schema'] == 70
            assert result['origin'] == origin and result['language'] == language
            assert sql('SELECT a.email FROM cms_site.core_site_owner o JOIN cms_site.core_accounts a ON a.id=o.account_id', dbname) == email
            def record(key):
                return json.loads(sql(f"SELECT payload FROM cms_site.core_records WHERE space='core' AND record_key='{key}'", dbname))
            config = record('config.dat')
            assert config['template'] == template_id and config['header'] == 'Test &amp; site'
            assert len(config['salt']) == len(config['ticketSalt']) == 64 and config['salt'] != config['ticketSalt']
            assert 'adminPassword' not in config and 'adminEmail' not in config and 'adminRecoveryHash' not in config
            stored = sql("SELECT password_hash FROM cms_site.core_accounts WHERE login='owner' AND email_checked=1", dbname)
            command([php, '-r', """[$p,$h]=json_decode(stream_get_contents(STDIN),true);
                exit(str_starts_with($h,'sps-v2:') && password_verify(hash('sha256',$p),substr($h,7)) ? 0 : 1);"""],
                    environ=env, stdin=json.dumps([site_password, stored]))
            assert record('languages.json') == {'default': language, 'digest': 'de' if dbname == 'clean_custom' else language}
            profile = record('site-profile.json')
            assert profile['origin'] == origin and profile['core_blocks'] == result['blocks']
            enabled = sorted(k for k,v in record('module-state.dat').items() if v)
            assert enabled == sorted(result['active_modules'])
            recipe = json.loads((distribution / 'templates' / template_id / 'template.json').read_text())['setup']
            routes = {p['address'].strip('/') for p in recipe['profiles'].values()}
            expected_slugs = sorted({'index'} | routes | {p['slug'] for p in recipe['module_pages']+choice.get('module_pages',[])})
            address = "coalesce(ltrim(s.route_path,'/'),p.slug)"
            if dbname == 'clean_veda':
                veda_page_count = len(expected_slugs)
            pages = "cms_site.core_pages p LEFT JOIN cms_site.core_site_sections s ON s.page_uid=p.uid"
            published = sql(f"SELECT {address} FROM {pages} WHERE p.published=1 ORDER BY 1", dbname).splitlines()
            assert published == expected_slugs, (published, expected_slugs)
            nav = sql(f"SELECT {address} FROM {pages} JOIN cms_site.core_navigation_links n ON p.uid=n.page_uid "
                      "WHERE n.group_id='gorizont' ORDER BY 1", dbname)
            assert nav.splitlines() == expected_slugs
            assert sql("SELECT role_id FROM cms_site.core_roles WHERE role_id='member'", dbname) == 'member'
            assert sql('SELECT route_path FROM cms_site.core_site_sections ORDER BY route_path', dbname).splitlines() == sorted('/'+p for p in routes)
            for page in recipe['module_pages']:
                placement = sql(f"SELECT p.title||'|'||b.module_id FROM cms_site.core_pages p JOIN cms_site.core_page_blocks b "
                                f"ON b.page_uid=p.uid WHERE p.slug='{page['slug']}' AND b.enabled=1", dbname)
                assert placement == page['titles']['en'] + '|' + page['module']
            assert sql("SELECT count(*) FROM cms_site.core_content_translations t JOIN cms_site.core_pages p ON t.subject=p.uid "
                       "WHERE p.slug='index' AND t.locale='ru'", dbname) == '1'
            if dbname == 'clean_custom':
                prefix = sql("SELECT table_prefix FROM cms_site.core_module_schema WHERE module_id='news-digest'", dbname)
                catalog = json.loads(sql(f"SELECT payload FROM cms_site.{prefix}records WHERE record_key='catalog.dat'", dbname))
                assert catalog['sort_order'] == 'oldest'
            print(f'{dbname} pages={len(expected_slugs)} sections={len(routes)} placements={len(recipe["module_pages"])} PASS', flush=True)
            configure(secrets.token_hex(24), success=False)
            assert config == record('config.dat') and sql('SELECT count(*) FROM cms_site.core_accounts', dbname) == '1'
            assert sql("SELECT password_hash FROM cms_site.core_accounts WHERE login='owner'", dbname) == stored
            assert install('verify', target, receipt) == preview
            assert not list((distribution / 'data').rglob('*.sqlite3*'))
            if dbname == 'clean_veda':
                web['verify'](php, work, distribution, env, receipt, passwords[RUNTIME], site_password, origin, browser, packaged=bool(archive))
            if dbname == 'clean_accounts':
                from account_module_panels import check_panels
                from browser_runtime import launch_chromium
                from playwright.sync_api import sync_playwright
                pgpass=work/'accounts.pgpass'
                pgpass.write_text(f"127.0.0.1:{port}:{dbname}:{RUNTIME}:{passwords[RUNTIME]}\n")
                pgpass.chmod(0o600)
                runtime=dict(env,SKYBRIDGE_PG_SITE_RECEIPT=str(receipt),PGPASSFILE=str(pgpass))
                with web['serve'](php,work,distribution,runtime,origin), sync_playwright() as pw:
                    chromium=launch_chromium(pw)
                    try:
                        check_panels(chromium,origin,distribution,php,runtime,['ai-chat','payments'])
                    finally:
                        chromium.close()
            if dbname == 'clean_basic':
                # Reproduce a configuration-only installation using just its stored account
                # and settings. The previous phase did not create site content or ACL rows.
                sql(f'CREATE DATABASE clean_pending OWNER {OWNER} TEMPLATE template0')
                sql(f'REVOKE ALL ON DATABASE clean_pending FROM PUBLIC; GRANT CONNECT ON DATABASE clean_pending TO {OWNER},{RUNTIME}')
                sql('REVOKE ALL ON SCHEMA public FROM PUBLIC', 'clean_pending')
                target_record = json.loads(site_target.read_text())
                site_target.write_text(json.dumps({**target_record, 'database': 'clean_pending'}))
                pending_review = install('preview', site_target)
                receipt.write_text(json.dumps(pending_review))
                install('prepare', site_target, receipt)
                rows = pg('pg_dump', '-w', '-U', ADMIN, '-d', dbname, '--data-only', '--column-inserts',
                          '--table=cms_site.core_records', '--table=cms_site.core_accounts', '--table=cms_site.core_site_owner',
                          environ=dict(pg_env, PGPASSWORD=passwords[ADMIN])).stdout
                sql(rows, 'clean_pending')
                configure('wrong-password', success=False)
                assert sql('SELECT count(*) FROM cms_site.core_pages', 'clean_pending') == '0'
                assert configure() == result
                assert sql('SELECT count(*) FROM cms_site.core_pages', 'clean_pending') == '1'
                assert sql('SELECT password_hash FROM cms_site.core_accounts', 'clean_pending') == stored
                configure(success=False)
                print('clean_pending existing owner and settings preserved; pages initialized once PASS', flush=True)
            print(f'{dbname} owner=1 theme={template_id} active_modules={len(enabled)} retry=protected PASS', flush=True)
            assert sql('SELECT count(*) FROM cms_site.core_schema_migrations', dbname) == '0'
            assert sql('SELECT count(*) FROM cms_site.core_database_updates', dbname) == '0'
            print(f"{dbname} schema=70 tables={tables} modules={modules} update_history=0 PASS", flush=True)
        # The web wizard starts at an empty database. A reviewed preview rolls back all DDL.
        from install_database_web import exercise_installer
        sql(f'CREATE DATABASE clean_wizard OWNER {OWNER} TEMPLATE template0')
        sql(f'REVOKE ALL ON DATABASE clean_wizard FROM PUBLIC; GRANT CONNECT ON DATABASE clean_wizard TO {OWNER},{RUNTIME}')
        sql('REVOKE ALL ON SCHEMA public FROM PUBLIC', 'clean_wizard')
        target = work / 'wizard-target.json'
        target.write_text(json.dumps(dict(host='127.0.0.1', port=port, database='clean_wizard', owner=OWNER,
                                          runtime=RUNTIME, choice={'mode':'theme','theme':'veda'})))
        approved = work / 'wizard-review.json'
        approved.write_text(json.dumps(install('preview', target)))
        assert sql("SELECT to_regnamespace('cms_site') IS NULL", 'clean_wizard') == 't'
        exercise_installer(php, work, fixture_root, env, approved, passwords, OWNER, RUNTIME, browser)
        assert sql('SELECT count(*) FROM cms_site.core_site_owner', 'clean_wizard') == '1'
        assert int(sql('SELECT count(*) FROM cms_site.core_pages', 'clean_wizard')) == veda_page_count
        assert sql('SELECT count(*) FROM cms_site.core_schema_migrations', 'clean_wizard') == '0'
        assert sql('SELECT count(*) FROM cms_site.core_database_updates', 'clean_wizard') == '0'
        if sqlite_php is not None or command([php,'-r',"echo (int)in_array('sqlite',PDO::getAvailableDrivers());"],environ=env).stdout=='1':
            exercise_installer(sqlite_php or php, work, fixture_root, env, None, passwords, OWNER, RUNTIME, browser)
    finally:
        if (work / 'data/postmaster.pid').exists():
            pg('pg_ctl', '-D', 'data', '-m', 'immediate', '-w', 'stop')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', required=True, type=Path)
    parser.add_argument('--bindir', required=True, type=Path)
    parser.add_argument('--browser', action='store_true', help='Exercise Chromium with the pinned provider under CMS_TEST_SPATIAL_SKY_ROOT')
    parser.add_argument('--sqlite-php', type=Path, help='Additional PHP runtime for the SQLite web wizard')
    parser.add_argument('--clean-zip', type=Path, help='Use the runtime and vendors from this exact clean installation ZIP')
    parser.add_argument('--sha256', help='Expected SHA-256 of --clean-zip')
    args = parser.parse_args()
    if bool(args.clean_zip) != bool(args.sha256):
        parser.error('--clean-zip and --sha256 must be specified together')
    with tempfile.TemporaryDirectory(prefix='cms-clean-pg-', dir='/tmp') as tmp:
        run(args.php.resolve(strict=True), args.bindir.resolve(strict=True), Path(tmp), args.browser, args.sqlite_php, args.clean_zip, args.sha256)
