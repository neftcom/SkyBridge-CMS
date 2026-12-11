CREATE TABLE mod_astro_jyotish__inputs (
 account_id BIGINT PRIMARY KEY REFERENCES core_accounts(id) ON DELETE CASCADE,
 data_json TEXT COLLATE "C" NOT NULL CHECK(data_json IS JSON),
 revision BIGINT NOT NULL CHECK(revision>0)
);
CREATE TABLE mod_astro_jyotish__history (
 id TEXT COLLATE "C" PRIMARY KEY CHECK(length(id)=32),
 account_id BIGINT NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 digest TEXT COLLATE "C" NOT NULL CHECK(length(digest)=64),
 created_at BIGINT NOT NULL,
 moment TEXT COLLATE "C" NOT NULL,
 snapshot_json TEXT COLLATE "C" NOT NULL CHECK(snapshot_json IS JSON),
 UNIQUE(account_id,digest)
);
CREATE INDEX mod_astro_jyotish__mine ON mod_astro_jyotish__history(account_id,created_at DESC,id);
