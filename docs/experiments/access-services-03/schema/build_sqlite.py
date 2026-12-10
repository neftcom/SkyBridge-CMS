#!/usr/bin/env python3
"""Build the reviewed SQLite candidate and forward migration from exact v69 fixture."""
from pathlib import Path
import re
root=Path(__file__).resolve().parents[1]
old=(root/'tests/schema69-fixture.sql').read_text()
terms='entitlement_id,receipt_sha256,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total'
columns='entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,units_left,revoked_at,revoke_reason,revoke_receipt_sha256'
base=old.replace('-- Independent purchased rights. An unpaid order is not an entitlement.','-- Common service entitlements: verified settlement or explicit owner-issued trial.')
base=base.replace('receipt_sha256 TEXT NOT NULL UNIQUE CHECK(length(receipt_sha256)', 'receipt_sha256 TEXT UNIQUE CHECK(length(receipt_sha256)',1).replace('tariff_revision INTEGER NOT NULL CHECK','tariff_revision INTEGER CHECK',1).replace('quote_sha256 TEXT NOT NULL CHECK','quote_sha256 TEXT CHECK',1)
base=base.replace(' CHECK((access_mode=', ''' grant_source TEXT NOT NULL DEFAULT 'payment' CHECK(grant_source IN ('payment','trial')),
 trial_issuer_id INTEGER CHECK(trial_issuer_id>0),
 trial_receipt_sha256 TEXT UNIQUE CHECK(length(trial_receipt_sha256)=64 AND trial_receipt_sha256 NOT GLOB '*[^0-9a-f]*'),
 CHECK((grant_source='payment' AND receipt_sha256 IS NOT NULL AND tariff_revision IS NOT NULL AND quote_sha256 IS NOT NULL
        AND trial_issuer_id IS NULL AND trial_receipt_sha256 IS NULL) OR
       (grant_source='trial' AND receipt_sha256 IS NULL AND tariff_revision IS NULL AND quote_sha256 IS NULL
        AND trial_issuer_id IS NOT NULL AND trial_receipt_sha256 IS NOT NULL
        AND access_mode IN ('timed','metered') AND (expires_at IS NOT NULL OR units_total>0) AND (expires_at IS NULL OR expires_at>issued_at)
        AND (revoke_reason IS NULL OR revoke_reason='administrative'))),
 CHECK((access_mode=''',1)
base=base.replace('UPDATE OF '+terms+' ON','UPDATE OF '+terms+',grant_source,trial_issuer_id,trial_receipt_sha256 ON',1)
# Preserve all historic balances, including exhausted and revoked grants: create triggers only after copying.
head,triggers=base.split('CREATE TRIGGER ',1)
triggers='CREATE TRIGGER '+triggers
index_names=re.findall(r'^CREATE INDEX (\w+) ',old,re.M)
trigger_names=re.findall(r'^CREATE TRIGGER (\w+) ',old,re.M)
migration='''-- Offline schema 69 -> 70 draft. Run inside the existing verified migration transaction.
-- Foreign keys stay enabled. No request or archive supplies SQL.
ALTER TABLE core_paid_uses RENAME TO core_paid_uses_v69;
ALTER TABLE core_paid_entitlements RENAME TO core_paid_entitlements_v69;
'''+''.join(f'DROP TRIGGER {name};\n' for name in trigger_names)+''.join(f'DROP INDEX {name};\n' for name in index_names)+head+f'''INSERT INTO core_paid_entitlements({columns})
 SELECT {columns} FROM core_paid_entitlements_v69;
INSERT INTO core_paid_uses(request_key,entitlement_id,used_at)
 SELECT request_key,entitlement_id,used_at FROM core_paid_uses_v69;
DROP TABLE core_paid_uses_v69;
DROP TABLE core_paid_entitlements_v69;
'''+triggers
(root/'schema/paid-entitlements-sqlite.sql').write_text(base)
(root/'schema/000070-sqlite.sql').write_text(migration)
