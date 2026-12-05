CREATE TABLE mod_sitemap__connections (
 scope TEXT PRIMARY KEY CHECK(length(scope)=64 AND scope NOT GLOB '*[^0-9a-f]*'),
 origin TEXT NOT NULL,
 provider TEXT NOT NULL CHECK(provider IN ('google','yandex','bing','indexnow')),
 property TEXT NOT NULL,
 revision INTEGER NOT NULL CHECK(revision>0),
 enabled INTEGER NOT NULL CHECK(enabled IN (0,1)),
 monitor_seconds INTEGER NOT NULL DEFAULT 0 CHECK(monitor_seconds=0 OR monitor_seconds>=60),
 submit_seconds INTEGER NOT NULL DEFAULT 0 CHECK(submit_seconds=0 OR submit_seconds>=60),
 blocked_until INTEGER NOT NULL DEFAULT 0 CHECK(blocked_until>=0),
 monitor_due INTEGER NOT NULL DEFAULT 0 CHECK(monitor_due>=0),
 submit_due INTEGER NOT NULL DEFAULT 0 CHECK(submit_due>=0),
 attempted_hash TEXT NOT NULL DEFAULT '' CHECK(attempted_hash='' OR (length(attempted_hash)=64 AND attempted_hash NOT GLOB '*[^0-9a-f]*')),
 catalog_seen INTEGER NOT NULL DEFAULT 0 CHECK(catalog_seen>=0),
 updated_at INTEGER NOT NULL CHECK(updated_at>=0),
 UNIQUE(origin,provider),
 CHECK(provider<>'indexnow' OR monitor_seconds=0)
) STRICT, WITHOUT ROWID;
CREATE TABLE mod_sitemap__attempts (
 sequence INTEGER PRIMARY KEY AUTOINCREMENT,
 attempt_id TEXT NOT NULL UNIQUE CHECK(length(attempt_id)=32 AND attempt_id NOT GLOB '*[^0-9a-f]*'),
 scope TEXT NOT NULL REFERENCES mod_sitemap__connections(scope),
 connection_revision INTEGER NOT NULL CHECK(connection_revision>0),
 action TEXT NOT NULL CHECK(action IN ('submit','monitor','inspect','notify')),
 target_url TEXT NOT NULL DEFAULT '' CHECK(length(target_url)<=2048),
 source TEXT NOT NULL CHECK(source IN ('manual','automatic')),
 request_key TEXT NOT NULL CHECK(length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*'),
 state TEXT NOT NULL DEFAULT 'queued' CHECK(state IN ('queued','running','done')),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 started_at INTEGER,
 completed_at INTEGER,
 generation INTEGER CHECK(generation>=0),
 fingerprint TEXT CHECK(fingerprint IS NULL OR (length(fingerprint)=64 AND fingerprint NOT GLOB '*[^0-9a-f]*')),
 result_json TEXT CHECK(result_json IS NULL OR json_valid(result_json)),
 history_hidden INTEGER NOT NULL DEFAULT 0 CHECK(history_hidden IN (0,1) AND (history_hidden=0 OR (action='notify' AND state='done'))),
 UNIQUE(scope,action,request_key),
 CHECK((action='inspect' AND target_url<>'' AND source='manual') OR (action='notify' AND target_url<>'') OR (action IN ('submit','monitor') AND target_url='')),
 CHECK((state='queued' AND started_at IS NULL AND completed_at IS NULL AND result_json IS NULL)
 OR (state='running' AND started_at IS NOT NULL AND completed_at IS NULL AND result_json IS NULL)
 OR (state='done' AND completed_at IS NOT NULL AND result_json IS NOT NULL))
) STRICT;
CREATE UNIQUE INDEX mod_sitemap__one_pending ON mod_sitemap__attempts(scope,action,target_url) WHERE state IN ('queued','running');
CREATE INDEX mod_sitemap__queue ON mod_sitemap__attempts(state,created_at,sequence);
CREATE INDEX mod_sitemap__history ON mod_sitemap__attempts(scope,created_at DESC,sequence DESC);
CREATE INDEX mod_sitemap__inspection ON mod_sitemap__attempts(scope,connection_revision,target_url,completed_at DESC,sequence DESC) WHERE action='inspect' AND state='done';
CREATE INDEX mod_sitemap__latest ON mod_sitemap__attempts(scope,connection_revision,action,completed_at DESC,sequence DESC) WHERE state='done';
CREATE INDEX mod_sitemap__monitor_due ON mod_sitemap__connections(monitor_due,scope) WHERE enabled=1 AND monitor_seconds>0;
CREATE INDEX mod_sitemap__submit_due ON mod_sitemap__connections(submit_due,scope) WHERE enabled=1 AND submit_seconds>0;
-- Previous public URL fingerprints are delivery checkpoints only. The core
-- remains the sole source of current public addresses and visibility.
CREATE TABLE mod_sitemap__indexnow_catalog (
 scope TEXT NOT NULL REFERENCES mod_sitemap__connections(scope) ON DELETE CASCADE,
 url TEXT NOT NULL CHECK(length(url)<=2048),
 fingerprint TEXT NOT NULL CHECK(length(fingerprint)=64 AND fingerprint NOT GLOB '*[^0-9a-f]*'),
 PRIMARY KEY(scope,url)
) STRICT, WITHOUT ROWID;
