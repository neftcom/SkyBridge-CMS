CREATE TABLE mod_ai_chat__conversations (
 chat_id TEXT PRIMARY KEY CHECK(length(chat_id)=32 AND chat_id NOT GLOB '*[^0-9a-f]*'),
 kind TEXT NOT NULL CHECK(kind IN ('ai','direct','group','mixed')),
 title TEXT NOT NULL,
 private_account INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 pair_key TEXT UNIQUE,
 created_at INTEGER NOT NULL,
 CHECK((kind='ai')=(private_account IS NOT NULL)),
 CHECK((kind='direct')=(pair_key IS NOT NULL))
) STRICT, WITHOUT ROWID;
CREATE TABLE mod_ai_chat__members (
 chat_id TEXT NOT NULL REFERENCES mod_ai_chat__conversations(chat_id) ON DELETE CASCADE,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 invited_by INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 role TEXT NOT NULL CHECK(role IN ('owner','member')),
 state TEXT NOT NULL CHECK(state IN ('invited','active','left')),
 visible_after INTEGER NOT NULL DEFAULT 0 CHECK(visible_after>=0),
 read_through INTEGER NOT NULL DEFAULT 0 CHECK(read_through>=visible_after),
 PRIMARY KEY(chat_id,account_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_ai_chat__member_inbox ON mod_ai_chat__members(account_id,state,chat_id);
CREATE UNIQUE INDEX mod_ai_chat__active_owner ON mod_ai_chat__members(chat_id) WHERE role='owner' AND state='active';
CREATE TABLE mod_ai_chat__messages (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 chat_id TEXT NOT NULL REFERENCES mod_ai_chat__conversations(chat_id) ON DELETE CASCADE,
 sender_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 kind TEXT NOT NULL CHECK(kind IN ('user','assistant')),
 body TEXT NOT NULL CHECK(length(body)>0),
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 reply_to INTEGER,
 request_key TEXT,
 created_at INTEGER NOT NULL,
 CHECK(kind='user' OR (sender_id IS NULL AND request_key IS NULL)),
 CHECK(request_key IS NULL OR (length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*')),
 CHECK(reply_to IS NULL OR reply_to<id),
 UNIQUE(chat_id,id),
 UNIQUE(chat_id,sender_id,request_key),
 FOREIGN KEY(chat_id,reply_to) REFERENCES mod_ai_chat__messages(chat_id,id)
) STRICT;
CREATE INDEX mod_ai_chat__message_history ON mod_ai_chat__messages(chat_id,id DESC);
CREATE TABLE mod_ai_chat__jobs (
 message_id INTEGER PRIMARY KEY,
 chat_id TEXT NOT NULL REFERENCES mod_ai_chat__conversations(chat_id) ON DELETE CASCADE,
 actor_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 status TEXT NOT NULL CHECK(status IN ('pending','complete','error')),
 prompt_revision TEXT NOT NULL,
 permission_stamp TEXT NOT NULL,
 reply_id INTEGER UNIQUE,
 created_at INTEGER NOT NULL,
 finished_at INTEGER NOT NULL DEFAULT 0,
 CHECK((status='complete')=(reply_id IS NOT NULL)),
 FOREIGN KEY(chat_id,message_id) REFERENCES mod_ai_chat__messages(chat_id,id) ON DELETE CASCADE,
 FOREIGN KEY(chat_id,reply_id) REFERENCES mod_ai_chat__messages(chat_id,id)
) STRICT;
CREATE INDEX mod_ai_chat__job_status ON mod_ai_chat__jobs(chat_id,status,created_at);
CREATE TABLE mod_ai_chat__blocks (
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 blocked_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 created_at INTEGER NOT NULL,
 CHECK(account_id<>blocked_id),
 PRIMARY KEY(account_id,blocked_id)
) STRICT, WITHOUT ROWID;
