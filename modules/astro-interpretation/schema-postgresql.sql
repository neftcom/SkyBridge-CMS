-- SPDX-License-Identifier: MIT
-- PostgreSQL physical candidate only; not an installation permit.
CREATE TABLE mod_astro_interpretation__rule_sets (
 set_key TEXT COLLATE "C" NOT NULL CHECK(length(set_key) BETWEEN 1 AND 64 AND set_key !~ '[^a-z0-9-]'),
 version BIGINT NOT NULL CHECK(version>0),
 profile TEXT COLLATE "C" NOT NULL CHECK(profile IN ('jyotish-natal','prashna','western-horary')),
 title TEXT COLLATE "C" NOT NULL CHECK(length(title)>0),
 payload_json TEXT COLLATE "C" NOT NULL CHECK(payload_json IS JSON),
 payload_sha256 TEXT COLLATE "C" NOT NULL CHECK(length(payload_sha256)=64 AND payload_sha256 !~ '[^a-f0-9]'),
 state TEXT COLLATE "C" NOT NULL DEFAULT 'draft' CHECK(state IN ('draft','approved','withdrawn')),
 review_revision BIGINT NOT NULL DEFAULT 1 CHECK(review_revision>0),
 created_at BIGINT NOT NULL CHECK(created_at>=0),
 reviewed_at BIGINT CHECK(reviewed_at>=created_at),
 PRIMARY KEY(set_key,version),
 CHECK((state='draft' AND reviewed_at IS NULL) OR (state<>'draft' AND reviewed_at IS NOT NULL))
);
CREATE INDEX mod_astro_interpretation__approved ON mod_astro_interpretation__rule_sets(state,profile,set_key,version DESC);
