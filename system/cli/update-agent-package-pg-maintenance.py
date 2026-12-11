#!/usr/bin/env python3
"""Protected local PostgreSQL maintenance transport, not service enrollment.

Only an independently pinned operator endpoint may be opened as root. The
maintenance process runs as a dedicated non-root identity. No credentials,
host, command or SQL are taken from the web or from package metadata.
Site-scoped SQL requires a separately pinned endpoint namespace. Native
signed archive verification and real service enrollment remain separate.
"""
import hashlib
import os
from pathlib import Path
import re
import runpy
import stat
import subprocess

HERE=Path(__file__).resolve().parent
C=runpy.run_path(str(HERE/'update-agent-contract.py'))
G=runpy.run_path(str(HERE/'update-agent-package-pg-gate.py'))
D=G['D'];I=D['PGI'];need=C['require']
FORMAT='skybridge.cms.postgresql-maintenance/1'
FORMAT_SITE='skybridge.cms.postgresql-maintenance/2'
FIELDS={'format','cluster_id','socket_dir','socket_uid','port','admin','psql',
        'psql_sha256','uid','gid'}
HEX=re.compile(r'[a-f0-9]{64}')
IDENT=re.compile(r'[a-z][a-z0-9_]{0,62}')
PATH=re.compile(r'/[A-Za-z0-9._/-]+')


def endpoint(value):
    need(type(value) is dict and value.get('format') in (FORMAT,FORMAT_SITE) and
         set(value)==(FIELDS if value['format']==FORMAT else FIELDS|{'scope'}),
         'Invalid protected PostgreSQL endpoint fields')
    need(type(value['cluster_id']) is str and re.fullmatch(r'[1-9][0-9]{0,19}',value['cluster_id'])
         and int(value['cluster_id'])<2**64,'Invalid enrolled cluster identity')
    need(type(value['admin']) is str and IDENT.fullmatch(value['admin']) and
         type(value['psql_sha256']) is str and HEX.fullmatch(value['psql_sha256']),
         'Invalid enrolled maintenance role or client digest')
    need(type(value['port']) is int and 1<=value['port']<=65535 and
         all(type(value[k]) is int and 0<value[k]<2**32-1 for k in ('uid','gid','socket_uid')),
         'Invalid enrolled port or operating-system identity')
    for key in ('socket_dir','psql'):
        raw=value[key]
        need(type(raw) is str and PATH.fullmatch(raw) and
             all(x not in ('','.','..') for x in raw[1:].split('/')),
             'Invalid enrolled local path')
    result=dict(value)
    if value['format']==FORMAT_SITE:
        result['scope']=I['scope'](value['scope'])
        need(result['scope']['cluster_id']==value['cluster_id'] and
             result['scope']['admin']==value['admin'],'Endpoint scope differs from connection identity')
    return result


def digest_file(path,st):
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        initial=os.fstat(fd)
        stamp=lambda s:(s.st_dev,s.st_ino,s.st_uid,s.st_gid,s.st_mode,s.st_size,s.st_ctime_ns)
        need(stamp(initial)==stamp(st) and 0<initial.st_size<=64*2**20,
             'Maintenance client changed or exceeds bound')
        h=hashlib.sha256()
        for block in iter(lambda:os.read(fd,65536),b''): h.update(block)
        need(stamp(os.fstat(fd))==stamp(initial) and stamp(path.lstat())==stamp(initial),
             'Maintenance client replaced')
        return h.hexdigest()
    finally: os.close(fd)


class _Connection:
    def __init__(self,value,*,production):
        self._spec=endpoint(value);self._production=production
        if production:
            need(os.geteuid()==0 and self._spec['uid']!=self._spec['socket_uid'],
                 'Dedicated maintenance UID required')
        else:
            need(os.geteuid()!=0 and self._spec['uid']==self._spec['socket_uid']==os.geteuid() and
                 self._spec['gid']==os.getegid(),'Unprivileged isolated fixture required')
        self._check()

    def _check(self):
        spec=self._spec;client=Path(spec['psql']);folder=Path(spec['socket_dir'])
        st=C['trusted_root'](client)
        need(st.st_mode&0o111 and not st.st_mode&0o7022 and
             digest_file(client,st)==spec['psql_sha256'],'Unreviewed maintenance client')
        fs=folder.lstat()
        need(folder.resolve(strict=True)==folder and stat.S_ISDIR(fs.st_mode) and
             fs.st_uid==spec['socket_uid'] and not fs.st_mode&0o022,
             'Unprotected PostgreSQL socket directory')
        if self._production:
            for parent in folder.parents:
                s=C['checked'](parent,True)
                need(s.st_uid==0 and not s.st_mode&0o022,'Unprotected PostgreSQL socket parent')
        else:
            need(stat.S_IMODE(fs.st_mode)==0o700,'Fixture socket directory must be private')
        sock=folder/('.s.PGSQL.'+str(spec['port']))
        ss=sock.lstat()
        need(stat.S_ISSOCK(ss.st_mode) and ss.st_uid==spec['socket_uid'],
             'Unexpected local PostgreSQL socket')

    def _run(self,sql,*,readonly):
        self._check()
        s=self._spec
        # The assertion and actual operation use one libpq session. The
        # generated mutation additionally checks the identity inside its
        # own transaction. No credential lookup or inherited PG environment.
        guard=f"""DO $cms_controller$
BEGIN
 IF NOT COALESCE(current_database()='postgres' AND session_user='{s['admin']}' AND
    current_user=session_user AND pg_catalog.inet_server_addr() IS NULL AND
    NOT pg_catalog.pg_is_in_recovery() AND
    (SELECT system_identifier::text FROM pg_catalog.pg_control_system())='{s['cluster_id']}',false)
 THEN RAISE EXCEPTION 'Wrong enrolled PostgreSQL maintenance session'; END IF;
END
$cms_controller$;"""
        args=[s['psql'],'-X','--no-password','--host='+s['socket_dir'],
              '--port='+str(s['port']),'--username='+s['admin'],'--dbname=postgres',
              '--set=ON_ERROR_STOP=1','-Atq']
        if readonly: args+=['-c','BEGIN READ ONLY;']
        args+=['-c',guard,'-c',sql]
        if readonly: args+=['-c','COMMIT;']
        env={'LANG':'C','LC_ALL':'C','HOME':'/','PGCONNECT_TIMEOUT':'5',
             'PGPASSFILE':'/dev/null','PGSERVICEFILE':'/dev/null','PGCLIENTENCODING':'UTF8',
             'PGAPPNAME':'skybridge-protected-maintenance',
             'PGOPTIONS':'-c search_path=pg_catalog,pg_temp -c statement_timeout=35000 '
                         '-c lock_timeout=5000 -c idle_in_transaction_session_timeout=10000'}
        identity={'user':s['uid'],'group':s['gid'],'extra_groups':[]} if self._production else {}
        result=subprocess.run(args,env=env,cwd='/',stdin=subprocess.DEVNULL,
                              stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,
                              timeout=45,check=False,**identity)
        need(result.returncode==0 and len(result.stdout)<=4096,
             'Native PostgreSQL maintenance command refused')
        return result.stdout.decode('utf-8','strict').strip()

    def identity(self):
        observed=self._run('SELECT system_identifier::text FROM pg_catalog.pg_control_system()',readonly=True)
        need(observed==self._spec['cluster_id'],'Enrolled cluster readback differs')
        return observed

    def transaction_context(self,job,j,opened,verify_native,migration_contract=None):
        """Bind transaction callbacks to this enrolled endpoint and durable signed job."""
        evidence={'cluster':self._spec['cluster_id'],'verify_native':verify_native,
                  'migration_contract':migration_contract}
        if 'scope' in self._spec:
            evidence['enrolled_scope']=dict(self._spec['scope'])
        plan=G['verified'](job,j,opened,**evidence)
        execute,query=self.callbacks(plan)
        return dict(evidence,execute=execute,query=query)

    def callbacks(self,plan):
        # The host must independently verify the signed generation and
        # durable journal before constructing these exact SQL callbacks.
        # Neither callback accepts arbitrary SQL or caller-provided names.
        G['identity'](plan)
        I['endpoint_scope'](plan,self._spec.get('scope'),self._spec['admin'],self._spec['cluster_id'])
        mutations={G['admission_sql'](plan,a) for a in ('close','target','source')}
        mutations.update(D['generation_sql'](plan,d) for d in (True,False))
        observations={G['drain_sql'](plan),G['ready_sql'](plan,True),G['ready_sql'](plan,False)}
        def execute(sql):
            need(type(sql) is str and sql in mutations,'Unreviewed maintenance mutation')
            self._run(sql,readonly=False)
        def query(sql):
            need(type(sql) is str and sql in observations,'Unreviewed maintenance observation')
            return self._run(sql,readonly=True)
        return execute,query


def open_enrolled(path,expected_sha256):
    """Protected root-owned endpoint receipt and explicit operator pin."""
    need(os.geteuid()==0 and type(expected_sha256) is str and HEX.fullmatch(expected_sha256),
         'Protected PostgreSQL enrollment pin required')
    p=Path(path);s=C['trusted_root'](p,private=True)
    need(stat.S_IMODE(s.st_mode)==0o600 and s.st_nlink==1 and 0<s.st_size<=8192,
         'Invalid protected PostgreSQL endpoint receipt')
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        def stamp(x): return (x.st_dev,x.st_ino,x.st_size,x.st_ctime_ns,x.st_mode,x.st_uid)
        need(stamp(os.fstat(fd))==stamp(s),'Endpoint receipt replaced')
        raw=os.read(fd,8193)
        need(len(raw)==s.st_size and hashlib.sha256(raw).hexdigest()==expected_sha256 and
             stamp(os.fstat(fd))==stamp(s) and stamp(p.lstat())==stamp(s),'Endpoint receipt differs')
    finally: os.close(fd)
    connection=_Connection(C['decode'](raw),production=True)
    connection.identity()
    return connection


def fixture_connection(value):
    """Only for the native unprivileged private-cluster qualification."""
    connection=_Connection(value,production=False)
    connection.identity()
    return connection
