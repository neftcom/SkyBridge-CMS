-- SPDX-License-Identifier: MIT
-- The same logical record model as system/core/module-store.sql. The core
-- module lifecycle supplies the validated module prefix/row namespace.
CREATE TABLE core_records (
 space TEXT COLLATE "C" NOT NULL CHECK(space<>'history'),
 record_key TEXT COLLATE "C" NOT NULL,
 format TEXT COLLATE "C" NOT NULL CHECK(format IN ('json','text','rows','digest')),
 payload TEXT COLLATE "C" NOT NULL,
 revision BIGINT NOT NULL DEFAULT 1 CHECK(revision>0),
 updated_at BIGINT NOT NULL,
 PRIMARY KEY(space,record_key)
);
CREATE TABLE core_record_rows (
 space TEXT COLLATE "C" NOT NULL,
 record_key TEXT COLLATE "C" NOT NULL,
 item_id TEXT COLLATE "C" NOT NULL,
 position BIGINT NOT NULL CHECK(position>=0),
 fields_json TEXT COLLATE "C" NOT NULL,
 PRIMARY KEY(space,record_key,item_id),
 UNIQUE(space,record_key,position),
 FOREIGN KEY(space,record_key) REFERENCES core_records(space,record_key) ON DELETE CASCADE
);
