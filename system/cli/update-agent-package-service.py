#!/usr/bin/env python3
"""Protocol 2 protected command gateway and durable single-operation queue.

An enrolled host supplies the exact current trust, catalogue, receipts and
isolated runners. No web request provides a path, URL, shell, role, backend
or enrollment decision. This candidate is not the active v1 service.
The future slot entrypoint must exclusively own the existing agent socket,
service guard and worker; never run it alongside the legacy agent.
"""
import fcntl
import os
from pathlib import Path
import runpy
import stat
import sys
import threading
import time

V=runpy.run_path(str(Path(__file__).with_name('update-agent-package-view.py')))
A,T,K,S,M,P,E,O,need=[V[n] for n in ('A','T','K','S','M','P','E','O','need')]
C=P['C']
FORMAT='skybridge.cms.package-command/1'
OVERVIEW='skybridge.cms.package-overview/2'
ACTIVE=T['COMMAND_PENDING']
LAST='package-command-last.json'
HISTORY='package-command-history'
TERMINAL=('completed','failed','interrupted','rolled_back')
FIELDS=('format','id','site_id','state_id','phase','request','created_ns','updated_ns')


def identity(value):
    need(type(value) is str and O['ID'].fullmatch(value),'Invalid command identity')
    return value


def request(raw,*,operator=False):
    need(type(raw) is bytes and 0<len(raw)<=4096,'Invalid command frame')
    q=C['decode'](raw)
    need(type(q) is dict,'Invalid protected command')
    op=q.get('operation')
    if op=='package-overview':
        P['shape'](q,('operation','catalogue_page','history_page'),'Invalid overview request')
        V['page_number'](q['catalogue_page']);V['page_number'](q['history_page'])
    elif op=='package-prepare':
        P['shape'](q,('operation','request_id','family','component','offer_sha256'),'Invalid preparation request')
        identity(q['request_id']);P['component_id'](q['family'],q['component'])
        need(P['digest'](q['offer_sha256']),'Invalid selected offer digest')
    elif op=='package-apply':
        P['shape'](q,('operation','request_id','package_operation','offer_sha256'),'Invalid apply request')
        identity(q['request_id']);identity(q['package_operation'])
        need(q['request_id']!=q['package_operation'] and P['digest'](q['offer_sha256']),'Invalid application binding')
    elif op=='package-recover':
        P['shape'](q,('operation',),'Invalid recovery request')
        need(operator,'Operator recovery only')
    else:
        raise ValueError('Unknown unified operation')
    return q


def log_failure(error):
    # A release-controlled native error can contain private site data.
    # Report only the error class to the protected journal.
    print('Protected package command failed: '+type(error).__name__,file=sys.stderr,flush=True)


def package_operation(q):
    return q['request_id'] if q['operation']=='package-prepare' else q['package_operation']


def public_command(j,phase=None):
    if j is None: return None
    return {'id':j['id'],'operation':j['request']['operation'],
            'package_operation':package_operation(j['request']),
            'phase':j['phase'] if phase is None else phase}


class Gateway:
    def __init__(self,profile,host,context,*,open_stream=None,refresh=None):
        C['validate_profile'](profile)
        need(callable(context),'Enrolled context provider required')
        self.profile=profile;self.host=host;self.context=context;self.open_stream=open_stream
        need(refresh is None or callable(refresh),'Invalid catalogue refresh adapter')
        self.refresh=refresh
        self.app=A['CoreApplication'](profile,host);self.tx=self.app.tx;self.prep=self.app.preparation
        self.state=self.tx.state;self.active=self.state/ACTIVE;self.history=self.state/HISTORY
        self.mutex=threading.RLock();self.owned=None;self.executing=False
        need(self.host.admit_service() is True,'Exclusive qualified service admission required')
        path=self.state/'package-service.lock'
        fd=os.open(path,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_NONBLOCK,0o600)
        try:
            st=os.fstat(fd)
            need(stat.S_ISREG(st.st_mode) and st.st_uid==os.geteuid() and st.st_nlink==1 and
                 stat.S_IMODE(st.st_mode)==0o600,'Invalid protected service lock')
            fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
            need(E['node'](path)==[st.st_dev,st.st_ino],'Service lock replaced')
            # Enrollment must additionally disable the legacy agent and guard.
            with self.tx.lock(preparation=True,observation=True): pass
            self.fd=fd
        except BaseException:
            os.close(fd);raise

    def close(self):
        with self.mutex:
            need(not self.executing,'Command worker still running')
            if self.fd is not None:
                os.close(self.fd);self.fd=None;self.owned=None

    def __enter__(self): return self
    def __exit__(self,*exc): self.close()

    def connected(self):
        need(self.fd is not None,'Protected service closed')

    def validate(self,j):
        P['shape'](j,FIELDS,'Invalid protected command journal')
        need(j['format']==FORMAT and identity(j['id'])==j['request']['request_id'] and
             j['site_id']==E['node'](self.tx.site) and j['state_id']==E['node'](self.state) and
             j['phase'] in ('queued','running',*TERMINAL) and C['integer'](j['created_ns']) and
             C['integer'](j['updated_ns']) and j['updated_ns']>=j['created_ns'],'Invalid command binding')
        q=request(M['canonical'](j['request']))
        need(q['operation'] in ('package-prepare','package-apply'),'Invalid durable command')
        return j

    def read(self,folder,name):
        j=self.prep.read(folder,name)
        return None if j is None else self.validate(j)

    def prior(self,ident):
        if E['node'](self.history) is None: return None
        row=self.read(self.history,identity(ident)+'.json')
        if row is not None:
            need(row['id']==ident and row['phase'] in TERMINAL,'Invalid command history')
        return row

    def admitted(self,row):
        if row['backend']!='sqlite' or row['backend']!=T['D']['database_backend'](self.host): return False
        if row['family'].startswith('core-'):
            return row['database_effect'] in ('migration','files-only')
        return self.tx.admit_component(row['family'],row['database_effect'])

    def context_now(self):
        need(self.host.admit_service() is True and self.host.admit_unified() is True,'Qualified host admission required')
        self.host.inspect()
        c=self.context()
        P['shape'](c,('core','backend','components','component_rows','privileged_rows','raw','signature','der','openssl','limits'),
                   'Invalid enrolled service context')
        P['receipt']('core-full',c['core'])
        need(c['backend'] in P['BACKENDS'] and type(c['components']) is dict,'Invalid enrolled backend')
        return c

    def read_model(self,c):
        active=self.prep.read(self.state,O['ACTIVE']);pending=T['protected_record'](self.tx.pending)
        history=V['history_rows'](self.app,active,pending,include_pin=True)
        generation,catalogue=V['catalogue_rows'](self.prep,c['raw'],c['signature'],c['der'],c['openssl'],
                                                   c['core'],c['backend'],c['components'],include_pin=True)
        recovery=active is not None or pending is not None or E['node'](self.tx.fence) is not None or any(
            x['state']=='recovery_required' for x in history)
        offers={(x['family'],x['component'],x['offer_sha256']):x for x in catalogue}
        for row in catalogue:
            row['can_prepare']=not recovery and self.admitted(row)
        for row in history:
            offer=offers.get((row['family'],row['component'],row['offer_sha256']))
            row['can_apply']=not recovery and row['state']=='prepared' and offer is not None and \
                row['source']==offer['source'] and row['target']==offer['target'] and \
                row['backend']==offer['backend'] and row['database_effect']==offer['database_effect'] and self.admitted(offer)
        return recovery,generation,catalogue,history

    def view(self,q):
        cp,hp=q['catalogue_page'],q['history_page']
        def result(state,command,generation=None,catalogue=None,history=None):
            return {'format':OVERVIEW,'state':state,'catalogue_generation':generation,
                    'catalogue':V['page'](catalogue or [],cp),'history':V['page'](history or [],hp),
                    'apply_authorized':False,'command':command}
        with self.mutex:
            self.connected()
            active=self.read(self.state,ACTIVE)
            if active is not None:
                busy=active['id']==self.owned
                return result('busy' if busy else 'recovery_required',
                              public_command(active,None if busy else 'recovery_required'))
            try:
                with self.tx.lock(preparation=True,observation=True):
                    last=self.read(self.state,LAST)
                    if last is not None:
                        need(last['phase'] in TERMINAL and self.prior(last['id'])==last,'Invalid last command')
                    recovery,generation,catalogue,history=self.read_model(self.context_now())
                    return result('recovery_required' if recovery else 'ready',public_command(last),
                                  generation,catalogue,history)
            except BlockingIOError:
                return result('busy',None)

    def submit(self,q):
        with self.mutex:
            self.connected()
            ident=q['request_id'];active=self.read(self.state,ACTIVE);prior=self.prior(ident)
            existing=active if active is not None and active['id']==ident else prior
            if existing is not None:
                need(existing['request']==q,'Conflicting command replay')
                phase='recovery_required' if existing is active and self.owned!=ident else None
                return public_command(existing,phase)
            need(active is None,'A command already owns the executor')
            with self.tx.lock(preparation=True,observation=True):
                need(self.read(self.state,ACTIVE) is None,'A command already owns the executor')
                return self.reserve(q)

    def reserve(self,q):
        ident=q['request_id']
        recovery,_,catalogue,history=self.read_model(self.context_now())
        need(not recovery,'Recovery required before new command')
        if q['operation']=='package-prepare':
            matching=[x for x in catalogue if (x['family'],x['component'],x['offer_sha256'])==
                      (q['family'],q['component'],q['offer_sha256']) and x['can_prepare']]
            need(not any(x['operation']==ident for x in history),'Preparation identity already used')
        else:
            matching=[x for x in history if x['operation']==q['package_operation'] and
                      x['offer_sha256']==q['offer_sha256'] and x['can_apply']]
        need(len(matching)==1,'Selected operation is stale or not admitted')
        now=time.time_ns()
        j={'format':FORMAT,'id':ident,'site_id':E['node'](self.tx.site),'state_id':E['node'](self.state),
           'phase':'queued','request':q,'created_ns':now,'updated_ns':now}
        E['atomic'](self.active,self.validate(j));self.owned=ident
        return public_command(j)

    def archive(self,j,phase):
        need(phase in TERMINAL,'Invalid terminal command')
        need(self.read(self.state,ACTIVE)==j,'Command ownership changed')
        if E['node'](self.history) is None:
            self.history.mkdir(mode=0o700);E['fsync_dir'](self.state)
        self.prep.private(self.history)
        row=self.prior(j['id'])
        if row is None:
            row=self.validate(dict(j,phase=phase,updated_ns=time.time_ns()))
            E['atomic'](self.history/(j['id']+'.json'),row)
        else:
            need(row['request']==j['request'] and row['phase']==phase,'Conflicting command completion')
        E['atomic'](self.state/LAST,row)
        E['remove'](self.active)
        return public_command(row)

    def application(self,family):
        cls=A['CoreApplication'] if family.startswith('core-') else {
            'module':A['ModuleApplication'],'vendor':A['VendorApplication'],
            'block':A['CompositionApplication'],'template':A['CompositionApplication']}[family]
        return cls(self.profile,self.host)

    def outcome(self,j,default):
        """Under common lock: decide from durable records, never replay."""
        q=j['request'];ident=package_operation(q)
        if self.prep.read(self.state,O['ACTIVE']) is not None or T['protected_record'](self.tx.pending) is not None or E['node'](self.tx.fence) is not None:
            return None
        record=self.prep.read(self.prep.history,ident+'.json')
        if record is None:
            return default if q['operation']=='package-prepare' and default!='completed' else None
        self.prep.validate(record)
        need(record['id']==ident and record['offer_sha256']==q['offer_sha256'],'Command outcome binding differs')
        if q['operation']=='package-prepare':
            need((record['family'],record['component'])==(q['family'],q['component']),'Preparation outcome differs')
            return {'prepared':'completed','failed':'failed','interrupted':'interrupted'}[record['phase']]
        status=self.application(record['family']).status_locked(record,None)['state']
        return {'accepted':'completed','rolled_back':'rolled_back',
                'not_started':default if default!='completed' else None,'recovery_required':None}[status]

    def work_once(self):
        """One worker invocation. Only a newly reserved command may start."""
        with self.mutex:
            self.connected()
            if self.executing or self.owned is None: return None
            ident=self.owned
            with self.tx.lock(preparation=True,command=ident):
                j=self.read(self.state,ACTIVE)
                need(j is not None and j['id']==ident and j['phase']=='queued','Command is not newly queued')
                j=self.validate(dict(j,phase='running',updated_ns=time.time_ns()));E['atomic'](self.active,j)
                self.executing=True
        try:
            q=j['request']
            try:
                if self.refresh is not None: self.refresh(command=ident)
                c=self.context_now()
                # Revalidate again from signed current metadata, now under the
                # reserved command identity; no stale request can start.
                with self.tx.lock(preparation=True,command=ident):
                    recovery,_,catalogue,history=self.read_model(c)
                    need(not recovery,'Recovery required')
                    if q['operation']=='package-prepare':
                        need(any(x['can_prepare'] and (x['family'],x['component'],x['offer_sha256'])==
                                 (q['family'],q['component'],q['offer_sha256']) for x in catalogue),'Stale queued preparation')
                    else:
                        need(any(x['can_apply'] and x['operation']==q['package_operation'] and
                                 x['offer_sha256']==q['offer_sha256'] for x in history),'Stale queued application')
                args=[c[n] for n in ('raw','signature','der','openssl','core','backend','components','component_rows')]
                if q['operation']=='package-prepare':
                    self.prep.prepare(*args,q['family'],q['component'],q['offer_sha256'],c['limits'],
                                      open_stream=self.open_stream,command=ident)
                else:
                    record=self.prep.read(self.prep.history,q['package_operation']+'.json')
                    self.prep.validate(record)
                    app=self.application(record['family'])
                    runner=self.host.runner_for(record['family'])
                    try:
                        app.apply(record['id'],*args,c['privileged_rows'],runner,c['limits'],command=ident)
                    finally:
                        # If admission failed before the transaction entered
                        # its rehearsal block, the acquired host runner still
                        # needs closing. The real adapter's close is idempotent.
                        if hasattr(self.host,'release_runner'):
                            self.host.release_runner(runner)
                default='completed'
            except Exception as error:
                log_failure(error)
                default='failed'
            with self.mutex,self.tx.lock(preparation=True,command=ident):
                phase=self.outcome(j,default)
                if phase is None: return public_command(j,'recovery_required')
                return self.archive(j,phase)
        finally:
            with self.mutex:
                self.owned=None;self.executing=False

    def recover(self):
        """Explicit operator recovery, never execute a surviving queued command."""
        with self.mutex:
            self.connected()
            need(self.host.admit_service() is True,'Exclusive service admission required')
            need(not self.executing and self.owned is None,'Command worker still owns operation')
            j=self.read(self.state,ACTIVE)
            if j is None: return None
            ident=j['id'];q=j['request'];op=package_operation(q)
            with self.tx.lock(preparation=True,command=ident):
                prep=self.prep.read(self.state,O['ACTIVE']);pending=T['protected_record'](self.tx.pending)
                need(not (prep is not None and pending is not None),'Simultaneous recovery journals')
                if prep is not None:
                    self.prep.validate(prep)
                    need(q['operation']=='package-prepare' and prep['id']==op and
                         prep['offer_sha256']==q['offer_sha256'],'Foreign preparation journal')
                if pending is not None:
                    record=self.prep.read(self.prep.history,op+'.json')
                    need(q['operation']=='package-apply' and record is not None,'Foreign application journal')
                    self.prep.validate(record)
                    need(self.app.bound(record,pending) and record['offer_sha256']==q['offer_sha256'],
                         'Foreign application journal')
            if prep is not None: self.prep.recover(command=ident)
            if pending is not None: self.tx.recover(command=ident)
            with self.tx.lock(preparation=True,command=ident):
                phase=self.outcome(j,'interrupted')
                if phase is None: return public_command(j,'recovery_required')
                prior=self.prior(ident)
                if prior is not None:
                    need(prior['request']==j['request'] and (prior['phase']==phase or
                         {prior['phase'],phase}<={'failed','interrupted'}),'Conflicting command recovery result')
                    phase=prior['phase']
                return self.archive(j,phase)

    def dispatch(self,raw,uid,gid,in_fpm):
        """Only verified kernel peer identity is supplied by the socket adapter."""
        self.connected()
        web=self.profile['roles']['web']
        need(type(uid) is int and type(gid) is int,'Invalid socket identity')
        operator=uid==0
        need(operator or (uid==web['uid'] and gid==web['gid'] and in_fpm is True),'Unexpected enrolled service peer')
        q=request(raw,operator=operator)
        if q['operation']=='package-overview': return {'ok':True,'overview':self.view(q)}
        if q['operation']=='package-recover': return {'ok':True,'command':self.recover()}
        return {'ok':True,'command':self.submit(q)}


def frame(conn):
    raw=bytearray()
    while len(raw)<=4096:
        part=conn.recv(min(1024,4097-len(raw)))
        if not part: break
        raw.extend(part)
        if b'\n' in raw:
            message,_,tail=raw.partition(b'\n')
            need(not tail and 0<len(message)<=4096,'Invalid request frame')
            return bytes(message)
    raise ValueError('Unterminated protected request')


def serve_connection(conn,gateway,in_unit):
    """Fixed Unix peer adapter, for the exclusively enrolled slot listener."""
    conn.settimeout(5)
    try:
        pid,uid,gid=E['peer'](conn)
        web=gateway.profile['roles']['web'];fpm=gateway.profile['service']['unit']
        allowed=uid==web['uid'] and gid==web['gid'] and in_unit(pid,fpm) is True
        result=gateway.dispatch(frame(conn),uid,gid,allowed)
    except Exception:
        result={'ok':False,'error':'rejected'}
    raw=M['canonical'](result)+b'\n'
    need(len(raw)<=262144,'Protected response budget exceeded')
    try: conn.sendall(raw)
    except OSError: pass
