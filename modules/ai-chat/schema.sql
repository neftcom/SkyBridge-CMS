-- A conversation has one identity, one message stream and one job lifecycle.
-- Guest credentials and authenticated membership remain different relations.
CREATE TABLE mod_ai_chat__conversations (
 chat_id TEXT PRIMARY KEY CHECK(length(chat_id)=32 AND chat_id NOT GLOB '*[^0-9a-f]*'),
 domain TEXT NOT NULL DEFAULT 'member' CHECK(domain IN ('member','guest')),
 kind TEXT NOT NULL CHECK(kind IN ('ai','direct','group','mixed','guest')),
 title TEXT NOT NULL,
 private_account INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 pair_key TEXT UNIQUE,
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 block_id INTEGER REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 block_revision INTEGER CHECK(block_revision>0),
 origin TEXT,
 mode TEXT CHECK(mode IN ('ai','duty')),
 duty_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 expires_at INTEGER CHECK(expires_at>created_at),
 read_through INTEGER NOT NULL DEFAULT 0 CHECK(read_through>=0),
 UNIQUE(chat_id,domain),
 CHECK((domain='member' AND kind<>'guest' AND (kind='ai')=(private_account IS NOT NULL)
  AND (kind='direct')=(pair_key IS NOT NULL) AND block_id IS NULL AND block_revision IS NULL
  AND origin IS NULL AND mode IS NULL AND duty_id IS NULL AND expires_at IS NULL AND read_through=0)
 OR (domain='guest' AND kind='guest' AND private_account IS NULL AND pair_key IS NULL
  AND block_id IS NOT NULL AND block_revision IS NOT NULL AND origin IS NOT NULL AND mode IS NOT NULL
  AND expires_at IS NOT NULL AND (mode='duty')=(duty_id IS NOT NULL)))
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_ai_chat__guest_duty ON mod_ai_chat__conversations(duty_id,origin,expires_at) WHERE domain='guest';
CREATE INDEX mod_ai_chat__guest_expiry ON mod_ai_chat__conversations(expires_at) WHERE domain='guest';
CREATE TABLE mod_ai_chat__members (
 chat_id TEXT NOT NULL,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 invited_by INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 role TEXT NOT NULL CHECK(role IN ('owner','member')),
 state TEXT NOT NULL CHECK(state IN ('invited','active','left')),
 visible_after INTEGER NOT NULL DEFAULT 0 CHECK(visible_after>=0),
 read_through INTEGER NOT NULL DEFAULT 0 CHECK(read_through>=visible_after),
 domain TEXT NOT NULL DEFAULT 'member' CHECK(domain='member'),
 PRIMARY KEY(chat_id,account_id),
 FOREIGN KEY(chat_id,domain) REFERENCES mod_ai_chat__conversations(chat_id,domain) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_ai_chat__member_inbox ON mod_ai_chat__members(account_id,state,chat_id);
CREATE UNIQUE INDEX mod_ai_chat__active_owner ON mod_ai_chat__members(chat_id) WHERE role='owner' AND state='active';
CREATE TABLE mod_ai_chat__guest_sessions (
 token_hash TEXT PRIMARY KEY CHECK(length(token_hash)=64 AND token_hash NOT GLOB '*[^0-9a-f]*'),
 chat_id TEXT NOT NULL UNIQUE,
 domain TEXT NOT NULL DEFAULT 'guest' CHECK(domain='guest'),
 FOREIGN KEY(chat_id,domain) REFERENCES mod_ai_chat__conversations(chat_id,domain) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE TABLE mod_ai_chat__messages (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 chat_id TEXT NOT NULL,
 domain TEXT NOT NULL DEFAULT 'member' CHECK(domain IN ('member','guest')),
 sender_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 kind TEXT NOT NULL CHECK(kind IN ('user','guest','assistant','duty')),
 body TEXT NOT NULL CHECK(length(body)>0),
 locale TEXT NOT NULL CHECK(instr(locale,char(0))=0 AND locale NOT GLOB '*[^a-z0-9-]*' AND (locale GLOB '[a-z][a-z]' OR locale GLOB '[a-z][a-z][a-z]' OR locale GLOB '[a-z][a-z]-*' OR locale GLOB '[a-z][a-z][a-z]-*') AND substr(locale,-1)<>'-' AND locale NOT GLOB '*--*' AND locale NOT GLOB '*-?-*' AND locale NOT GLOB '*-?' AND locale NOT GLOB '*-[a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9]*'),
 reply_to INTEGER,
 request_key TEXT,
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 CHECK((domain='member' AND kind IN ('user','assistant')) OR (domain='guest' AND kind IN ('guest','assistant','duty') AND sender_id IS NULL)),
 CHECK(kind<>'assistant' OR (sender_id IS NULL AND request_key IS NULL)),
 CHECK(domain<>'guest' OR (kind='assistant')=(request_key IS NULL)),
 CHECK(request_key IS NULL OR (length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*')),
 CHECK(reply_to IS NULL OR reply_to<id),
 UNIQUE(chat_id,id),
 UNIQUE(chat_id,id,domain,kind),
 UNIQUE(chat_id,id,reply_to,domain,kind),
 UNIQUE(id,sender_id),
 FOREIGN KEY(chat_id,domain) REFERENCES mod_ai_chat__conversations(chat_id,domain) ON DELETE CASCADE,
 FOREIGN KEY(chat_id,reply_to) REFERENCES mod_ai_chat__messages(chat_id,id)
) STRICT;
CREATE INDEX mod_ai_chat__message_history ON mod_ai_chat__messages(chat_id,id DESC);
CREATE UNIQUE INDEX mod_ai_chat__member_request ON mod_ai_chat__messages(chat_id,sender_id,request_key) WHERE domain='member';
CREATE UNIQUE INDEX mod_ai_chat__guest_request ON mod_ai_chat__messages(chat_id,kind,request_key) WHERE domain='guest';
CREATE TABLE mod_ai_chat__jobs (
 message_id INTEGER PRIMARY KEY,
 chat_id TEXT NOT NULL,
 domain TEXT NOT NULL DEFAULT 'member' CHECK(domain IN ('member','guest')),
 actor_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 message_kind TEXT NOT NULL DEFAULT 'user',
 reply_kind TEXT NOT NULL DEFAULT 'assistant' CHECK(reply_kind='assistant'),
 status TEXT NOT NULL CHECK(status IN ('pending','complete','error')),
 prompt_revision TEXT NOT NULL CHECK(length(prompt_revision)>0),
 permission_stamp TEXT NOT NULL CHECK(length(permission_stamp)>0),
 reply_id INTEGER UNIQUE,
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 finished_at INTEGER NOT NULL DEFAULT 0 CHECK(finished_at>=0),
 CHECK((domain='member' AND actor_id IS NOT NULL AND message_kind='user') OR (domain='guest' AND actor_id IS NULL AND message_kind='guest')),
 CHECK((status='complete')=(reply_id IS NOT NULL)),
 FOREIGN KEY(chat_id,domain) REFERENCES mod_ai_chat__conversations(chat_id,domain) ON DELETE CASCADE,
 FOREIGN KEY(chat_id,message_id,domain,message_kind) REFERENCES mod_ai_chat__messages(chat_id,id,domain,kind) ON DELETE CASCADE,
 FOREIGN KEY(message_id,actor_id) REFERENCES mod_ai_chat__messages(id,sender_id) DEFERRABLE INITIALLY DEFERRED,
 FOREIGN KEY(chat_id,reply_id,message_id,domain,reply_kind) REFERENCES mod_ai_chat__messages(chat_id,id,reply_to,domain,kind)
) STRICT;
CREATE INDEX mod_ai_chat__job_status ON mod_ai_chat__jobs(chat_id,status,created_at);
CREATE UNIQUE INDEX mod_ai_chat__member_pending ON mod_ai_chat__jobs(chat_id,actor_id) WHERE domain='member' AND status='pending';
CREATE UNIQUE INDEX mod_ai_chat__guest_pending ON mod_ai_chat__jobs(chat_id) WHERE domain='guest' AND status='pending';
CREATE TABLE mod_ai_chat__blocks (
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 blocked_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 created_at INTEGER NOT NULL,
 CHECK(account_id<>blocked_id),
 PRIMARY KEY(account_id,blocked_id)
) STRICT, WITHOUT ROWID;
