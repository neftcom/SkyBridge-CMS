# Live target + policy uses one indexed query without reading record body.
rootRecord=entry(1,'root');secondaryRecord=entry(2,'secondary');reply='c-'+'3'*32
insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'root','','reply','en','published',0,1,1,?,1)",(reply,rootRecord))
db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'actor','actor@example.test','fixture',1,1),(2,'banned','banned@example.test','fixture',1,1)")
db.execute('UPDATE core_accounts SET banned_until=4102444800 WHERE id=2')
def bound_row(block_id):
    row=dict(db.execute('SELECT * FROM core_page_blocks WHERE id=?',(block_id,)).fetchone())
    row['config']=json.loads(row['config_json']);return row
def bound_block(config,seq):
    place_uid=page(1000+seq,'bound-'+str(seq),1000+seq)
    return bound_row(block(place_uid,config))
mask_blocks={key:bound_block({'type':key,'set':'','view':'list'},i) for i,key in enumerate(('root','secondary',''))}
for actor,kind,target,permission in [(1,'root',rootRecord,'view'),(1,'root',rootRecord,'comment'),(1,'root',rootRecord,'edit'),(1,'root',secondaryRecord,'view'),(1,'',secondaryRecord,'view'),(1,'',reply,'view'),(2,'root',rootRecord,'comment'),(1,'root','c-'+'4'*32,'view')]:
    args=[actor,mask_blocks[kind],permission,target]
    new,nq=call('place-mask',args);old,oq=call('place-mask-reference',args)
    ck(new==old and len(nq)==1,'target ACL agrees with original type policy')
    if kind=='root' and target==rootRecord and actor==1 and permission=='view': print(f'SQL-OPT-14 record-target ACL: {len(oq)} -> {len(nq)} SELECT; VM {vm_budget(oq)} -> {vm_budget(nq)}.')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','secondary','account',1,'editor')")
ck(call('place-mask',[1,mask_blocks['secondary'],'edit',secondaryRecord])[0] is True,'new grant observed immediately')
ck(call('place-scope',[uid,1,''])[0] is True,'assigned private place readable by allowed user')
db.execute("UPDATE core_scoped_role_assignments SET role_key='blocked' WHERE scope_kind='type' AND principal_kind='account' AND type_key='secondary' AND account_id=1")
ck(call('place-mask',[1,mask_blocks['secondary'],'edit',secondaryRecord])[0] is False,'live grant revocation')
ck(call('place-scope',[uid,1,''])[0] is False,'revoked place access closes route')
# The same material definition can be displayed by independent live blocks.
# Identity, scope hash and revision are verified inside the actual SELECT,
# including the page's current access; no user-supplied context is accepted.
left=mask_blocks['root'];right=bound_block(left['config'],3)
ck(left['scope_key']==right['scope_key'] and left['id']!=right['id'],'identical definition, independent placement identity')
ck(call('bound-scope',[left])[0]==left['scope_key'],'runtime context is not persisted in the definition hash')
plans,_=call('bound-plan',[[left,right]])
ck(len(plans)==2 and plans[0][0]==plans[1][0] and plans[0][1]!=plans[1][1],'compiled sources distinguish the two placements')
def bound_total(row,actor=None,extra=None):
    return call('bound-page',[row,extra or {},actor])[0]['total']
def found(row):
    return bool(call('search',[row])[0])
ck(bound_total(left)==bound_total(right)==1,'both active placements read the same object')
ck(found(left) and found(right),'search reads live placement')
ck(len(call('feed-bound',[left,rootRecord])[0])==1,'feed source reads live placement')
ck(call('delivery-bound',[left,rootRecord])[0]==rootRecord,'delivery source reads live placement')
ck(call('content-page',[{'type':'root','_placement':{'id':left['id']}},1,10])[0]=={'rejected':True},'JSON cannot forge a placement context')
ck(call('bound-page',[left|{'scope_key':'0'*64}])[0]=={'rejected':True},'invalid definition hash rejected before reading')
ck(call('bound-page',[left|{'config':left['config']|{'_placement':None}}])[0]=={'rejected':True},'configuration cannot inject runtime placement identity')
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(left['id'],))
ck(bound_total(left)==0 and bound_total(right)==1,'disabled placement does not suppress independent identical source')
ck(not found(left) and found(right),'search rejects stale disabled source')
ck(not call('feed-bound',[left,rootRecord])[0],'feed rejects stale disabled source')
ck(call('delivery-bound',[left,rootRecord])[0] is False,'delivery rejects stale disabled source')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'action rejects stale disabled placement')
ck(call('place-mask',[1,right,'comment',rootRecord])[0] is True,'other placement still allows action')
db.execute('UPDATE core_page_blocks SET enabled=1,revision=revision+1 WHERE id=?',(left['id'],))
ck(bound_total(left)==0 and bound_total(bound_row(left['id']))==1,'stale revision denied, current revision reads')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'stale revision cannot authorize action')
left=bound_row(left['id'])
db.execute('UPDATE core_pages SET published=0 WHERE uid=?',(left['page_uid'],))
ck(bound_total(left)==0 and bound_total(right)==1,'unpublished page invalidates only its placement')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'unpublished page cannot authorize action')
db.execute('UPDATE core_pages SET published=1,access=2 WHERE uid=?',(left['page_uid'],))
ck(bound_total(left)==0 and bound_total(left,1)==0,'type grant cannot bypass restricted page')
db.execute("INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('site','','bound-role','Bound role')")
db.execute("INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','bound-role','page.restricted')")
db.execute("INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('site','','account',1,'bound-role')")
ck(bound_total(left,1)==1 and bound_total(left)==0,'live site permission admits only authorized user')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is True,'same page permission allows action')
db.execute("DELETE FROM core_named_role_assignments WHERE scope_kind='site' AND scope_key='' AND principal_kind='account' AND account_id=1 AND role_id='bound-role'")
ck(bound_total(left,1)==0 and call('place-mask',[1,left,'comment',rootRecord])[0] is False,'page grant revocation immediate')
db.execute('UPDATE core_pages SET access=1 WHERE uid=?',(left['page_uid'],))
db.execute('UPDATE core_page_blocks SET page_uid=?,position=1 WHERE id=?',(right['page_uid'],left['id']))
ck(bound_total(left)==0 and bound_total(bound_row(left['id']))==1,'old page binding rejected after moving ordinary block')
left=bound_row(left['id'])
db.execute('DELETE FROM core_page_blocks WHERE id=?',(left['id'],))
ck(bound_total(left)==0 and bound_total(right)==1,'deleted placement cannot read while surviving source still works')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'deleted placement cannot authorize action')
# A material query without a page-bound context remains a distinct domain
# operation; it is not falsely associated with some arbitrary placement.
ck(call('content-page',[{'type':'root'},1,10])[0]['total']==1,'standalone material query retains type-based contract')
# Local policy is independent of the reusable definition, without changing
# the type grant. All public and signed source paths must agree.
peer=bound_block(right['config'],4)
place_id=right['id']; peer_id=peer['id']
ck(bound_total(right)==bound_total(peer)==1,'both placements inherit existing rights')
db.execute("INSERT INTO core_placement_access(block_id) VALUES(?)",(place_id,))
ck(bound_total(right)==0 and bound_total(peer)==1,'assigned policy closes only selected block')
ck(not found(right) and found(peer),'search does not disclose closed placement')
ck(not call('feed-bound',[right,rootRecord])[0],'feed excludes closed local source')
ck(call('delivery-bound',[right,rootRecord])[0] is False,'delivery excludes closed local source')
ck(bound_total(right,1)==0 and call('place-mask',[1,right,'comment',rootRecord])[0] is False,'missing local assignment denies even type grant')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('placement',?,'account',1,'reader')",(place_id,))
ck(bound_total(right,1)==1 and bound_total(right)==0,'local reader sees assigned placement')
ck(call('place-mask',[1,right,'view',rootRecord])[0] is True and call('place-mask',[1,right,'comment',rootRecord])[0] is False,'reader cannot comment')
db.execute("UPDATE core_scoped_role_assignments SET role_key='administrator' WHERE scope_kind='placement' AND principal_kind='account' AND block_id=? AND account_id=1",(place_id,))
ck(call('place-mask',[1,right,'comment',rootRecord])[0] is True,'local grant within type cap')
ck(call('place-mask',[1,right,'settings',rootRecord])[0] == call('place-mask',[1,peer,'settings',rootRecord])[0],'local administrator cannot exceed material cap')
db.execute("UPDATE core_scoped_role_assignments SET role_key='blocked' WHERE scope_kind='placement' AND principal_kind='account' AND block_id=? AND account_id=1",(place_id,))
ck(bound_total(right,1)==0 and bound_total(peer,1)==1,'revocation affects only target placement')
db.execute("UPDATE core_placement_access SET mode='inherit',revision=revision+1 WHERE block_id=?",(place_id,))
ck(bound_total(right)==1 and call('place-mask',[1,right,'comment',rootRecord])[0] is True,'inherit ignores stored local assignments')
db.execute("UPDATE core_placement_access SET mode='local',revision=revision+1 WHERE block_id=?",(place_id,))
ck(bound_total(right,1)==0,'reactivated local policy retains assignment')
db.execute('DELETE FROM core_page_blocks WHERE id=?',(place_id,))
ck(db.execute('SELECT count(*) FROM core_placement_access WHERE block_id=?',(place_id,)).fetchone()[0]==0,'deletion cascades local policy')
ck(db.execute('SELECT count(*) FROM core_placement_account_roles WHERE block_id=?',(place_id,)).fetchone()[0]==0,'deletion cascades local assignments')
ck(bound_total(peer)==1,'surviving placement unaffected by local deletion')

# The bound batch is not a limit on the number of placements. Reuse an
# existing data definition and catalog in ordinary views without copies.
extra=[place(ordinary,i,'secondary','secondary') for i in range(1,402)]
out,queries=call('place-groups',[extra+[extra[0]],'de',True]);ck(len(out)==401 and all(len(tree)==2 for tree in out.values()) and len(queries)==2,'401 group trees without truncation or duplicate request work')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'context fixture foreign keys intact')
# Two managed routes with an identical type/catalog and a descendant route.
# Neither route registration nor a local ACL can mutate the shared source.
db=schema['fresh'](schema['target']);db.row_factory=sqlite3.Row
add_type('shared');db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('shared','Shared','catalog')")
db.execute("INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES('child','shared','Child','catalog')")
for i in (1,2,3): db.execute('INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',(i,f'reuse{i}',f'reuse{i}@example.test','fixture'))
a=page(1,'reuse-a',1);b=page(2,'reuse-b',2);c=page(3,'reuse-c',3)
pa=place(a,0,'shared','shared');pb=place(b,0,'shared','shared');pc=place(c,0,'shared','child')
for uid,block,cat,path in [(a,pa,'shared','/reuse-a'),(b,pb,'shared','/reuse-b'),(c,pc,'child','/reuse-c')]:
    config=json.loads(db.execute('SELECT config_json FROM core_page_blocks WHERE id=?',(block,)).fetchone()[0])
    config|=dict(size=20,comment_size=30,show_fields=0,order='activity')
    scope,_=call('scope',[config])
    db.execute('UPDATE core_page_blocks SET config_json=?,scope_key=? WHERE id=?',(json.dumps(config),scope,block))
    db.execute("INSERT INTO core_site_sections VALUES(?,?,'forum','shared',?,NULL,?)",(uid,block,cat,path))
# Both placements keep a complete catalog tree, even when a child has its own route.
trees,_=call('place-groups',[[pa,pb,pc],'en',True]);ck(trees[str(pa)]==trees[str(pb)] and 'child' in trees[str(pa)] and set(trees[str(pc)])=={'child'},'route registration no longer owns catalog hierarchy')
rows,queries=call('place-builder-rows',[])
ck(len(rows)==3 and all(row['shared_type']==1 for row in rows.values()) and len(queries)==1,'shared definition detection in one query')
sources,_=call('place-builder-sources',[]);ck('shared' in sources['types'] and set(sources['catalogs'])=={'shared','child'},'reusable definitions available even if managed')
# The ordinary and delegated AI APIs see the same material ID, not copies.
material=entry(1,'shared');db.execute('INSERT INTO core_content_members VALUES(?,?)',('child',material))
read=lambda ident,actor: call('api-placement-read',[actor,dict(block_id=ident,revision=1,number=1,size=20,entry_id=material),'en'])[0]
ck(all(read(ident,1)['items'][0]['entry_id']==material for ident in (pa,pb,pc)),'three managed placements read one material identity through API')
# Apply separate local rights to two routes that share the same source.
db.execute('INSERT INTO core_placement_access(block_id) VALUES(?)',(pa,))
ck(not call('place-scope',[a,None,''])[0] and call('place-scope',[b,None,''])[0],'local policy closes only selected managed route')
ck(not read(pa,1)['available'] and read(pb,1)['available'],'API enforces independent shared-placement ACL')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('placement',?,'account',1,'reader')",(pa,))
ck(call('place-scope',[a,1,''])[0] and not call('place-scope',[a,2,''])[0],'independent account rights on shared route')
ck(read(pa,1)['available'] and not read(pa,2)['available'],'shared-source API honors local account grant')
db.execute('BEGIN');db.execute('DELETE FROM core_site_sections WHERE page_uid=?',(a,));db.execute('DELETE FROM core_pages WHERE uid=?',(a,));db.commit()
ck(call('place-scope',[b,None,''])[0] and db.execute("SELECT count(*) FROM core_content_types WHERE type_key='shared'").fetchone()[0]==1,'removal preserves common source and sibling route')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'shared route integrity')
# Personal views use an actual, revision-bound managed placement, not a
# synthetic block containing only type and catalog. The current ACL still
# revokes the route even if the personal view was previously authorized.
for number,preset,view in ((4,'blog','feed'),(5,'gallery','cards')):
    uid=page(number,'personal-'+preset,number)
    ident=place(uid,0,'shared','shared',view)
    scope,_=call('scope',[bound_row(ident)['config']])
    db.execute('UPDATE core_page_blocks SET scope_key=? WHERE id=?',(scope,ident))
    db.execute("INSERT INTO core_site_sections VALUES(?,?,?,'shared','shared',NULL,?)",(uid,ident,preset,'/personal-'+preset))
    row=bound_row(ident)
    ck(call('personal-kind',[row,1])[0]==preset,'actual managed personal route '+preset)
    ck(call('personal-kind',[row,None])[0] is None,'anonymous personal route denied')
    incomplete={k:v for k,v in row.items() if k not in ('revision','scope_key')}
    ck(call('personal-kind',[incomplete,1])[0] is None,'incomplete placement denied')
    ck(call('personal-kind',[row|{'revision':row['revision']+1},1])[0] is None,'stale placement denied')
    db.execute('INSERT INTO core_placement_access(block_id) VALUES(?)',(ident,))
    ck(call('personal-kind',[row,1])[0] is None,'local access revocation denies personal route')
    db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('placement',?,'account',1,'reader')",(ident,))
    ck(call('personal-kind',[row,1])[0]==preset and call('personal-kind',[row,2])[0] is None,'restored scoped reader, other actor denied')
    db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(ident,))
    ck(call('personal-kind',[row,1])[0] is None,'disabled placement denied')
    db.execute('UPDATE core_page_blocks SET enabled=1 WHERE id=?',(ident,))
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'personal route fixture integrity')
environment=f'native PDO SQLite {native_version}' if native else f'SQLite {sqlite3.sqlite_version}, PHP PDO test adapter'
print(f'PASS: {n} batched location, final URLs, UID routing, ACL and query-count checks; {environment}.')
