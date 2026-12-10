#!/usr/bin/env python3
"""UPDATE-WEB-01: candidate unified signed offer contract.

Pure validation and selection using the existing release trust primitive.
This is not a network client, archive extractor, executor or new agent
slot. The deployed legacy channel, socket protocol and trust stay intact.
"""
import hashlib
from pathlib import Path
import re
import runpy

C = runpy.run_path(str(Path(__file__).with_name('update-agent-contract.py')))
need = C['require']
OFFER_FORMAT = 'skybridge.cms.package-offer/1'
CATALOG_FORMAT = 'skybridge.cms.package-catalog/1'
OFFER_LIMIT = 8192
CATALOG_LIMIT = 1048576
FAMILIES = {'core-full': 'core', 'core-cumulative': 'patches', 'module': 'modules',
            'vendor': 'vendor', 'block': 'blocks', 'template': 'templates'}
COMPONENTS = {'module', 'vendor', 'block', 'template'}
ID = re.compile(r'[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*', re.ASCII)
VERSION = re.compile(r'(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?', re.ASCII)
DIGEST = C['HEX']
BACKENDS = ('sqlite', 'postgresql')
ARTIFACT_ORIGIN = 'https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/'


def shape(value, fields, message):
    need(type(value) is dict and set(value) == set(fields), message)


def number(n, minimum=1, maximum=2**31-1):
    return type(n) is int and minimum <= n <= maximum


def digest(value):
    return type(value) is str and DIGEST.fullmatch(value) is not None


def build(value):
    need(C['integer'](value), 'Invalid package build')
    return C['build_key'](value)


def component_id(family, value):
    need(family in FAMILIES, 'Unknown package family')
    need(type(value) is str and len(value) <= 128 and ID.fullmatch(value), 'Invalid package identity')
    need(value == 'core' if family.startswith('core-') else value != 'core', 'Wrong package identity')
    return value


def logical_family(family):
    return 'core' if family.startswith('core-') else family


def version_key(family, version):
    need(type(version) is str and 0 < len(version) <= 128, 'Invalid package version')
    if family in ('core-full', 'core-cumulative', 'core'):
        return C['version_key'](version)
    m = VERSION.fullmatch(version)
    need(m is not None, 'Invalid component version')
    # Component versions use SemVer prerelease precedence, with a strict
    # lexical alphabet. Numeric prerelease identifiers cannot have leading 0.
    major, minor, patch, pre = m.groups()
    parts = []
    if pre is not None:
        for item in pre.split('.'):
            if item.isascii() and item.isdigit():
                need(item == '0' or not item.startswith('0'), 'Ambiguous numeric prerelease')
                parts.append((0, int(item)))
            else:
                parts.append((1, item))
    return int(major), int(minor), int(patch), pre is None, tuple(parts)


def receipt(family, value):
    shape(value, ('version','build','api','schema','inventory_sha256'), 'Invalid package receipt')
    version_key(family, value['version'])
    build(value['build'])
    need(number(value['api']) and digest(value['inventory_sha256']), 'Invalid API or inventory receipt')
    schema = value['schema']
    if family.startswith('core-') or family == 'core':
        need(number(schema), 'Core schema receipt required')
    elif family == 'template':
        need(schema is None, 'Templates do not own a database schema')
    else:
        need(schema is None or number(schema), 'Invalid component schema')
    return value


def receipt_key(value):
    if value is None:
        return None
    return (value['version'], build(value['build']), value['api'],
            value['schema'], value['inventory_sha256'])


def compatible_core(value):
    shape(value, ('api_min','api_max','build_min','build_max','schema_min','schema_max'),
          'Invalid core compatibility range')
    need(number(value['api_min']) and number(value['api_max']) and value['api_min'] <= value['api_max'],
         'Invalid compatible core API')
    need(number(value['schema_min']) and number(value['schema_max']) and value['schema_min'] <= value['schema_max'],
         'Invalid compatible core schema')
    need(build(value['build_min']) <= build(value['build_max']), 'Invalid compatible core build range')
    return value


def core_matches(bounds, core):
    return (bounds['api_min'] <= core['api'] <= bounds['api_max'] and
            bounds['schema_min'] <= core['schema'] <= bounds['schema_max'] and
            build(bounds['build_min']) <= build(core['build']) <= build(bounds['build_max']))


def artifact_path(offer):
    """Fixed relative distribution path, not a path or URL supplied by a caller."""
    family, name, target = offer['family'], offer['id'], offer['target']
    base = f"{name}-{target['version']}.{target['build']}"
    if family == 'core-cumulative':
        base += f"-from-{offer['sources'][0]['build']}"
    if offer['database']['effect'] != 'files-only':
        base += '-' + offer['database']['backend']
    return FAMILIES[family] + '/' + base + '.zip'


def artifact_url(offer):
    # Only use a fully parsed/verified offer in a caller. No configurable
    # remote origin, arbitrary URL, branch, credential or redirect here.
    return ARTIFACT_ORIGIN + offer['artifact']['revision'] + '/downloads/' + artifact_path(offer)


def parse_offer(raw):
    need(type(raw) is bytes and 0 < len(raw) <= OFFER_LIMIT, 'Invalid package offer size')
    offer = C['decode'](raw)
    shape(offer, ('format','family','id','target','sources','compatible_core','requires',
                  'database','artifact'), 'Invalid package offer fields')
    need(offer['format'] == OFFER_FORMAT and type(offer['family']) is str, 'Invalid package offer format')
    family = offer['family']; name = component_id(family, offer['id'])
    target = receipt(family, offer['target']); bounds = compatible_core(offer['compatible_core'])
    sources = offer['sources']
    need(type(sources) is list and bool(sources), 'Missing exact supported source receipts')
    need(family != 'core-cumulative' or len(sources) == 1, 'A cumulative archive has one exact source')
    seen = set()
    for source in sources:
        if source is None:
            need(family in COMPONENTS, 'Core update requires an installed baseline')
            key = None
        else:
            receipt(family, source); key = build(source['build'])
            need(key < build(target['build']) and version_key(family, source['version']) <= version_key(family, target['version']),
                 'Package downgrade or replay')
            need(source['schema'] is None or (target['schema'] is not None and target['schema'] >= source['schema']),
                 'Schema downgrade or removal')
            if family.startswith('core-'):
                need(core_matches(bounds, source), 'Core source outside declared compatibility')
        need(key not in seen, 'Duplicate or ambiguous package source')
        seen.add(key)
    db = offer['database']
    shape(db, ('effect','backend','plan_sha256'), 'Invalid database effect declaration')
    effect = db['effect']
    need(effect in ('files-only','configuration','migration'), 'Unknown database effect')
    if family in ('core-cumulative','template'):
        need(effect == 'files-only', 'This package family is always files-only')
    if effect == 'files-only':
        need(db['backend'] == 'any' and db['plan_sha256'] is None, 'Files-only package has a database plan')
    else:
        need(db['backend'] in BACKENDS and digest(db['plan_sha256']), 'Missing reviewed backend-specific database plan')
    # Configuration may change settings, but never a schema version. For a
    # fresh SQL-owning component, absence -> positive schema is a migration.
    for source in sources:
        before = None if source is None else source['schema']
        if effect != 'migration':
            need(before == target['schema'], 'Database schema change requires migration')
    # Dependency requirements cover installation compatibility, not the
    # setup recipe inside a template. Never implicitly apply that recipe.
    deps = offer['requires']
    need(type(deps) is list and (family != 'template' or not deps), 'Invalid package dependencies')
    seen = set()
    for dep in deps:
        shape(dep, ('family','id','api','min_version','min_build'), 'Invalid dependency fields')
        kind = dep['family']
        need(type(kind) is str and kind in COMPONENTS, 'Unknown dependency family')
        ident = component_id(kind, dep['id']); key = (kind, ident)
        need(key != (logical_family(family),name) and key not in seen, 'Self or duplicate dependency')
        seen.add(key)
        need(number(dep['api']), 'Invalid dependency API')
        version_key(kind, dep['min_version']); build(dep['min_build'])
    a = offer['artifact']
    shape(a, ('file','bytes','sha256','manifest_sha256','revision'), 'Invalid artifact fields')
    need(a['file'] == artifact_path(offer) and C['integer'](a['bytes']) and
         digest(a['sha256']) and digest(a['manifest_sha256']) and type(a['revision']) is str and
         re.fullmatch(r'[a-f0-9]{40}',a['revision']), 'Invalid immutable artifact receipt')
    return offer


def verify_offer(raw, signature, der, openssl):
    need(type(raw) is bytes and 0 < len(raw) <= OFFER_LIMIT, 'Invalid package offer size')
    C['verify_ed25519'](raw, signature, der, openssl)
    return parse_offer(raw)


def parse_catalog(raw):
    need(type(raw) is bytes and 0 < len(raw) <= CATALOG_LIMIT, 'Invalid package catalogue size')
    doc = C['decode'](raw)
    shape(doc, ('format','generation','offers'), 'Invalid package catalogue fields')
    need(doc['format'] == CATALOG_FORMAT and C['integer'](doc['generation']) and
         type(doc['offers']) is list and bool(doc['offers']), 'Invalid package catalogue')
    targets = {}; routes = {}; sources = {}; entries = []
    for row in doc['offers']:
        shape(row, ('record','signature'), 'Invalid signed offer entry')
        record, signature = row['record'], row['signature']
        need(type(record) is str and 0 < len(record) <= 2*OFFER_LIMIT and
             re.fullmatch(r'(?:[a-f0-9]{2})+',record) and type(signature) is str and
             re.fullmatch(r'[a-f0-9]{128}',signature), 'Invalid signed offer evidence')
        message, sig = bytes.fromhex(record), bytes.fromhex(signature)
        offer = parse_offer(message); family = offer['family']; target = offer['target']
        target_id = (logical_family(family),offer['id'],build(target['build']))
        # Full and cumulative packages for the same core build must describe
        # the same resulting core receipt, even with different archive bytes.
        need(target_id not in targets or targets[target_id] == target, 'Conflicting target receipts')
        targets[target_id] = target
        a = offer['artifact']; route = (a['revision'],a['file'])
        need(route not in routes or routes[route] == a, 'Conflicting immutable artifact')
        routes[route] = a
        for source in offer['sources']:
            # Reject ambiguous competing offers for one exact source and
            # target within a family. 'any' overlaps either native backend.
            source_id = (family,target_id,receipt_key(source))
            backend = offer['database']['backend']
            modes = sources.setdefault(source_id,set())
            need(backend not in modes and 'any' not in modes and (backend != 'any' or not modes),
                 'Ambiguous package transition')
            modes.add(backend)
        entries.append((offer,message,sig))
    return doc['generation'], entries


def verify_catalog(raw, signature, der, openssl, previous=None):
    need(type(raw) is bytes and 0 < len(raw) <= CATALOG_LIMIT, 'Invalid package catalogue size')
    C['verify_ed25519'](raw,signature,der,openssl)
    generation, entries = parse_catalog(raw)
    actual = hashlib.sha256(raw).hexdigest()
    if previous is not None:
        shape(previous, ('generation','sha256'), 'Invalid trusted catalogue receipt')
        need(C['integer'](previous['generation']) and digest(previous['sha256']) and
             (generation > previous['generation'] or
              (generation == previous['generation'] and actual == previous['sha256'])),
             'Catalogue replay or conflicting generation')
    for _, message, sig in entries:
        C['verify_ed25519'](message,sig,der,openssl)
    return {'generation':generation,'sha256':actual}, entries


def select_offer(entries, family, name, installed, core, backend, components):
    """Review-only selection from already verified entries and trusted state.

    Does not authorize installation or resolve missing dependencies. The
    caller must later pin/revalidate the exact on-disk receipts and plan.
    """
    component_id(family,name)
    need(backend in BACKENDS and type(components) is dict, 'Invalid installed context')
    receipt('core-full',core)
    if installed is not None:
        receipt(family,installed)
    if family.startswith('core-'):
        need(installed == core, 'Missing trusted core baseline')
    eligible = []
    for entry in entries:
        offer = entry[0]
        if (offer['family'],offer['id']) != (family,name):
            continue
        if not core_matches(offer['compatible_core'],core) or installed not in offer['sources']:
            continue
        if offer['database']['backend'] not in ('any',backend):
            continue
        good = True
        for dep in offer['requires']:
            row = components.get((dep['family'],dep['id']))
            if row is None:
                good = False; break
            receipt(dep['family'],row)
            if (row['api'] != dep['api'] or build(row['build']) < build(dep['min_build']) or
                    version_key(dep['family'],row['version']) < version_key(dep['family'],dep['min_version'])):
                good = False; break
        if good:
            eligible.append(entry)
    if not eligible:
        return None
    return max(eligible,key=lambda item: build(item[0]['target']['build']))
