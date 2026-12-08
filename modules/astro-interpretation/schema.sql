CREATE TABLE mod_astro_interpretation__rule_sets (
 set_key TEXT NOT NULL CHECK(length(set_key) BETWEEN 1 AND 64 AND set_key NOT GLOB '*[^a-z0-9-]*'),
 version INTEGER NOT NULL CHECK(version>0),
 profile TEXT NOT NULL CHECK(profile IN ('jyotish-natal','prashna','western-horary')),
 title TEXT NOT NULL CHECK(length(title)>0),
 payload_json TEXT NOT NULL CHECK(json_valid(payload_json)),
 payload_sha256 TEXT NOT NULL CHECK(length(payload_sha256)=64 AND payload_sha256 NOT GLOB '*[^a-f0-9]*'),
 state TEXT NOT NULL DEFAULT 'draft' CHECK(state IN ('draft','approved','withdrawn')),
 review_revision INTEGER NOT NULL DEFAULT 1 CHECK(review_revision>0),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 reviewed_at INTEGER CHECK(reviewed_at>=created_at),
 PRIMARY KEY(set_key,version),
 CHECK((state='draft' AND reviewed_at IS NULL) OR (state<>'draft' AND reviewed_at IS NOT NULL))
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_astro_interpretation__approved ON mod_astro_interpretation__rule_sets(state,profile,set_key,version DESC);
