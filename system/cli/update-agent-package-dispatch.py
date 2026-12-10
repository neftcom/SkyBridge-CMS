#!/usr/bin/env python3
"""UPDATE-WEB-07: common preparation entry for verified package families.

Only a protected host may supply the independently enrolled core, backend,
complete component receipts/inventory and the selected signed offer digest.
No web route, registration, native execution or live apply is enabled here.
"""
from pathlib import Path
import runpy
import shutil

HERE=Path(__file__).resolve().parent
K=runpy.run_path(str(HERE/'update-agent-package-core.py'))
S,M,P,need=K['S'],K['M'],K['P'],K['need']
FORMAT='skybridge.cms.package-preparation/1'
HANDLERS={
    'core-full':('native','prepare_native_core','NATIVE_INPUTS_PREPARED_NOT_REHEARSED'),
    'core-cumulative':('native','prepare_native_core','NATIVE_INPUTS_PREPARED_NOT_REHEARSED'),
    'module':('module','prepare_module','MODULE_NATIVE_INPUTS_PREPARED_NOT_REVIEWED'),
    'vendor':('vendor','prepare_vendor','VENDOR_NATIVE_INPUTS_PREPARED_NOT_REVIEWED'),
    'block':('composition','prepare_composition','COMPOSITION_NATIVE_INPUTS_PREPARED_NOT_REVIEWED'),
    'template':('composition','prepare_composition','COMPOSITION_NATIVE_INPUTS_PREPARED_NOT_REVIEWED'),
}


def prepare(root,stage_id,site,role,core,backend,components,component_rows,
            der,openssl,*,expected_offer_sha256,limits=None):
    """Dispatch one exact catalogue-selected offer to existing native preparation.

    Reopen the private stage, including its signature, archive, receipt and
    extracted bytes. Bind dispatch to the digest from the verified catalogue;
    never select a handler from a request family or from stage.json alone.
    The handler independently revalidates the stage and installed source.
    The common envelope is descriptive only; retain native receipts intact.
    """
    need(P['digest'](expected_offer_sha256),'Missing selected catalogue offer digest')
    need(backend in P['BACKENDS'] and type(components) is dict,'Invalid enrolled site context')
    P['receipt']('core-full',core)
    limits=S['budget'](S['DEFAULT_BUDGET'] if limits is None else limits)
    site=K['protected_site'](site,role);root=S['private_root'](root,site)
    _,_,offer,_,staged,signed=K['reopen_stage'](
        root,stage_id,site,der,openssl,limits,families=tuple(HANDLERS))
    family,ident=offer['family'],offer['id']
    need(staged['offer_sha256']==expected_offer_sha256,'Stage differs from selected catalogue offer')
    installed=core if P['logical_family'](family)=='core' else components.get((family,ident))
    need(P['select_offer']([(offer,signed[0],signed[1])],family,ident,installed,
                           core,backend,components) is not None,'No exact compatible selected transition')
    # The common contract covers both backends. Native core and module
    # paths are SQLite-only until independently qualified on PostgreSQL.
    if family in ('core-full','core-cumulative','module'):
        need(backend=='sqlite','Native PostgreSQL preparation not qualified')
    suffix,name,state=HANDLERS[family]
    handler=runpy.run_path(str(HERE/('update-agent-package-'+suffix+'.py')))[name]
    if family.startswith('core-'):
        work,native=handler(root,stage_id,site,role,installed,backend,der,openssl,limits)
    elif family in ('module','vendor'):
        work,native=handler(root,stage_id,site,role,installed,core,backend,
                            components,der,openssl,limits)
    else:
        work,native=handler(root,stage_id,site,role,installed,core,backend,
                            components,component_rows,der,openssl,limits)
    # Treat a mismatching native result as failure, not a second selection.
    # Only remove the fresh operation created by our trusted handler.
    try:
        need(type(work) is type(root) and work.parent==root and work!=root/stage_id and
             work.name==native.get('operation',native.get('core_operation')),
             'Invalid native preparation operation')
        result=describe(work,native,offer,installed,backend,stage_id,expected_offer_sha256)
    except BaseException:
        if (isinstance(work,Path) and work.parent==root and work!=root/stage_id and
                work.name.startswith(('core-review-','module-review-','vendor-review-','composition-review-'))):
            shutil.rmtree(work);S['fsync_dir'](root)
        raise
    return work,result


def describe(work,native,offer,installed,backend,stage_id,expected_offer_sha256):
    """Reconstruct the non-authorizing envelope from protected native evidence."""
    family,ident=offer['family'],offer['id']
    need(type(native) is dict and work.name==native.get('operation',native.get('core_operation')),
         'Native preparation operation differs')
    need(native['state']==HANDLERS[family][2] and native['apply_authorized'] is False and
         native['package_operation']==stage_id and native['offer_sha256']==expected_offer_sha256 and
         native['manifest_sha256']==offer['artifact']['manifest_sha256'] and
         native['source']==installed and native['target']==offer['target'] and
         native['backend']==backend and native['effect']==offer['database']['effect'] and
         native.get('family',family)==family and native.get('id',ident)==ident,
         'Native preparation differs from selected transition')
    return {'format':FORMAT,'state':'PREPARED_NOT_AUTHORIZED',
                 'operation':work.name,'package_operation':stage_id,
                 'family':family,'id':ident,'source':installed,'target':offer['target'],
                 'backend':backend,'database_effect':offer['database']['effect'],
                 'offer_sha256':expected_offer_sha256,
                 'manifest_sha256':offer['artifact']['manifest_sha256'],
                 'native_review_required':True,'catalogue_revalidation_required':True,
                 'apply_authorized':False,'native':native}
