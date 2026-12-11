#!/usr/bin/env python3
"""Exercise fresh installation with restricted logins on a disposable TLS PostgreSQL cluster."""
import argparse
import concurrent.futures
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
ADMIN, OWNER, RUNTIME = 'qa_admin', 'site_owner', 'site_runtime'


def run(php, bindir, work):
    env = {k: v for k, v in os.environ.items() if not k.startswith('PG')}
    pg_env = {k: v for k, v in env.items() if k != 'LD_LIBRARY_PATH'}
    distribution = work / 'site'
    shutil.copytree(ROOT, distribution, ignore=shutil.ignore_patterns('.git', '.github', 'downloads', 'tests', 'docs'))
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
             '-subj', '/CN=Fresh Install Test CA', '-keyout', 'ca.key', '-out', root_cert])
    command(['openssl', 'req', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=127.0.0.1',
             '-keyout', 'server.key', '-out', 'server.csr'])
    (work / 'extensions').write_text('subjectAltName=IP:127.0.0.1\nextendedKeyUsage=serverAuth\n')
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
        for dbname, choice in [('clean_basic', {'mode': 'manual'}), ('clean_veda', {'mode': 'theme', 'theme': 'veda'})]:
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
                template = json.loads((ROOT / 'templates/veda/template.json').read_text())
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
            if choice['mode'] == 'manual':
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
            assert (int(modules) > 0) == (choice['mode'] == 'theme')
            assert sql('SELECT version FROM cms_site.core_schema_migrations WHERE checkpoint_id IS NULL ORDER BY version', dbname) == '70'
            assert sql('SELECT count(*) FROM cms_site.core_database_updates', dbname) == '0'
            install('prepare', target, receipt, succeeds=False)
            assert install('verify', target, receipt) == preview
            site_target = work / (dbname + '.json')
            settings = work / 'site-settings.json'
            email = 'owner@example.test'
            origin = 'https://example.test'
            settings.write_text(json.dumps(dict(title='Test & site', email=email.upper(), origin=origin, language='en')))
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

            result = configure()
            template_id = choice.get('theme', 'base-minimal')
            assert result['theme'] == template_id and result['schema'] == 70
            assert result['origin'] == origin and result['language'] == 'en'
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
            assert record('languages.json') == {'default': 'en', 'digest': 'en'}
            profile = record('site-profile.json')
            assert profile['origin'] == origin and profile['core_blocks'] == result['blocks']
            enabled = sorted(k for k,v in record('module-state.dat').items() if v)
            assert enabled == sorted(result['active_modules'])
            configure(secrets.token_hex(24), success=False)
            assert config == record('config.dat') and sql('SELECT count(*) FROM cms_site.core_accounts', dbname) == '1'
            assert sql("SELECT password_hash FROM cms_site.core_accounts WHERE login='owner'", dbname) == stored
            assert install('verify', target, receipt) == preview
            assert not list((distribution / 'data').rglob('*.sqlite3*'))
            print(f'{dbname} owner=1 theme={template_id} active_modules={len(enabled)} retry=protected PASS', flush=True)
            print(f"{dbname} schema=70 tables={tables} modules={modules} update_history=0 PASS", flush=True)
    finally:
        if (work / 'data/postmaster.pid').exists():
            pg('pg_ctl', '-D', 'data', '-m', 'immediate', '-w', 'stop')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', required=True, type=Path)
    parser.add_argument('--bindir', required=True, type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='cms-clean-pg-', dir='/tmp') as tmp:
        run(args.php.resolve(strict=True), args.bindir.resolve(strict=True), Path(tmp))
