-- SPDX-License-Identifier: MIT
-- PostgreSQL physical candidate only; not an installation permit.
CREATE TABLE mod_astro_calculations__charts (
 id TEXT COLLATE "C" PRIMARY KEY CHECK(length(id)=32 AND id !~ '[^0-9a-f]'),
 account_id BIGINT NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 label TEXT COLLATE "C" NOT NULL CHECK(length(label)<=256),
 chart_sha256 TEXT COLLATE "C" NOT NULL CHECK(length(chart_sha256)=64 AND chart_sha256 !~ '[^0-9a-f]'),
 snapshot_json TEXT COLLATE "C" NOT NULL CHECK(snapshot_json IS JSON),
 facts_version BIGINT NOT NULL CHECK(facts_version=1),
 created_at BIGINT NOT NULL CHECK(created_at>=0),
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0),
 UNIQUE(account_id,chart_sha256)
);
CREATE INDEX mod_astro_calculations__mine ON mod_astro_calculations__charts(account_id,created_at DESC,id);
