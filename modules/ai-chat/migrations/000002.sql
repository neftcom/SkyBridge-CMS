CREATE TABLE mod_ai_chat__guest_threads (
 chat_id TEXT PRIMARY KEY CHECK(length(chat_id)=32 AND chat_id NOT GLOB '*[^0-9a-f]*'),
 block_id INTEGER NOT NULL REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 block_revision INTEGER NOT NULL CHECK(block_revision>0),
 origin TEXT NOT NULL,
 mode TEXT NOT NULL CHECK(mode IN ('ai','duty')),
 duty_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 title TEXT NOT NULL,
 created_at INTEGER NOT NULL,
 expires_at INTEGER NOT NULL CHECK(expires_at>created_at),
 read_through INTEGER NOT NULL DEFAULT 0 CHECK(read_through>=0),
 CHECK((mode='duty')=(duty_id IS NOT NULL))
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_ai_chat__guest_duty ON mod_ai_chat__guest_threads(duty_id,origin,expires_at);
CREATE INDEX mod_ai_chat__guest_expiry ON mod_ai_chat__guest_threads(expires_at);
CREATE TABLE mod_ai_chat__guest_sessions (
 token_hash TEXT PRIMARY KEY CHECK(length(token_hash)=64 AND token_hash NOT GLOB '*[^0-9a-f]*'),
 chat_id TEXT NOT NULL UNIQUE REFERENCES mod_ai_chat__guest_threads(chat_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE TABLE mod_ai_chat__guest_messages (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 chat_id TEXT NOT NULL REFERENCES mod_ai_chat__guest_threads(chat_id) ON DELETE CASCADE,
 kind TEXT NOT NULL CHECK(kind IN ('guest','assistant','duty')),
 body TEXT NOT NULL CHECK(length(body)>0),
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 request_key TEXT,
 reply_to INTEGER,
 status TEXT NOT NULL CHECK(status IN ('pending','complete','error')),
 created_at INTEGER NOT NULL,
 CHECK(request_key IS NULL OR (length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*')),
 CHECK((kind='assistant')=(request_key IS NULL)),
 CHECK(kind='guest' OR status='complete'),
 CHECK(reply_to IS NULL OR reply_to<id),
 UNIQUE(chat_id,id),
 UNIQUE(chat_id,kind,request_key),
 FOREIGN KEY(chat_id,reply_to) REFERENCES mod_ai_chat__guest_messages(chat_id,id)
) STRICT;
CREATE INDEX mod_ai_chat__guest_history ON mod_ai_chat__guest_messages(chat_id,id DESC);
CREATE UNIQUE INDEX mod_ai_chat__guest_pending ON mod_ai_chat__guest_messages(chat_id) WHERE status='pending';
