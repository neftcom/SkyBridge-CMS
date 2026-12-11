#!/usr/bin/env python3
"""Independent site scope for PostgreSQL generation SQL.

This layer describes only the enrolled namespace and connection policy.
It does not attest a native archive, authorize a package, or enroll a site.
The old fixture generation contract remains distinct and unchanged.
"""
import re

SCOPE='skybridge.cms.postgresql-site-scope/1'
LEGACY='skybridge.cms.postgresql-generation/1'
GENERATION='skybridge.cms.postgresql-generation/2'
FIELDS={'format','site_id','cluster_id','active','candidate','previous',
        'owner','runtime','admin','connection_limit'}
IDENT=re.compile(r'[a-z][a-z0-9_]{0,62}')
HEX32=re.compile(r'[a-f0-9]{32}')
FIXTURE={'active':'cms_adapter_fixture','candidate':'cms_adapter_fixture_candidate',
         'previous':'cms_adapter_fixture_previous','owner':'cms_fixture_owner',
         'runtime':'cms_fixture_runtime','admin':'cms_fixture_admin','connection_limit':-1}
RESERVED={'postgres','template0','template1'}


def need(ok,message):
    if not ok: raise ValueError(message)


def cluster(value):
    need(type(value) is str and re.fullmatch(r'[1-9][0-9]{0,19}',value) and
         int(value)<2**64,'Invalid PostgreSQL cluster identity')
    return value


def scope(value):
    need(type(value) is dict and set(value)==FIELDS and value['format']==SCOPE,
         'Invalid independent PostgreSQL site scope')
    cluster(value['cluster_id'])
    need(type(value['site_id']) is str and HEX32.fullmatch(value['site_id']),
         'Invalid enrolled site identity')
    names=[value[k] for k in ('active','candidate','previous')]
    roles=[value[k] for k in ('owner','runtime','admin')]
    for name in names+roles:
        need(type(name) is str and IDENT.fullmatch(name) and not name.startswith('pg_'),
             'Invalid enrolled PostgreSQL identifier')
    need(len(set(names))==3 and not RESERVED.intersection(names) and
         len(set(roles))==3 and not RESERVED.intersection(roles[:2]),
         'Overlapping or reserved PostgreSQL identities')
    limit=value['connection_limit']
    need(type(limit) is int and (limit==-1 or 1<=limit<=2147483647),
         'Invalid enrolled canonical connection limit')
    return dict(value)


def plan_scope(plan):
    """Validate identities before interpolation into either SQL generator."""
    need(type(plan) is dict and plan.get('backend')=='postgresql' and
         plan.get('format') in (LEGACY,GENERATION),'Invalid PostgreSQL generation format')
    cluster(plan.get('cluster_id'))
    need(all(type(plan.get(k)) is int and 0<plan[k]<2**32 for k in
             ('source_oid','candidate_oid')) and plan['source_oid']!=plan['candidate_oid'],
         'Invalid PostgreSQL generation OIDs')
    if plan['format']==LEGACY:
        need('scope' not in plan and plan.get('owner')==FIXTURE['owner'],
             'Legacy generation cannot select an enrolled namespace')
        return dict(FIXTURE)
    value=scope(plan.get('scope'))
    need(plan.get('owner')==value['owner'] and plan['cluster_id']==value['cluster_id'] and
         plan.get('site_id')==value['site_id'],'Generation differs from site scope')
    return value


def sql_name(plan,name):
    # All callers first validate plan_scope; quote new namespace identifiers,
    # including valid identifiers which happen to be SQL keywords.
    need(type(name) is str and IDENT.fullmatch(name),'Invalid SQL identifier')
    return name if plan['format']==LEGACY else '"'+name+'"'


def endpoint_scope(plan,enrolled,admin,cluster_id):
    """Never let the plan choose a different site than the pinned endpoint."""
    value=plan_scope(plan)
    need(cluster_id==plan['cluster_id'] and admin==value['admin'],
         'Generation differs from enrolled maintenance endpoint')
    if enrolled is None:
        need(plan['format']==LEGACY,'Site scope not enrolled')
    else:
        need(plan['format']==GENERATION and value==scope(enrolled),
             'Generation namespace differs from independently enrolled scope')
    return value
